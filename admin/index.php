<?php
/** RF13 - Moderación básica · RF15 - Aprobación de artículos: aprobaciones, reportes, publicaciones, cuentas y registros de seguridad. */
$RAIZ = '../';
require __DIR__ . '/../includes/bootstrap.php';

$admin = requerir_admin();
$vistas = ['aprobaciones' => 'Aprobaciones', 'reportes' => 'Reportes', 'publicaciones' => 'Publicaciones', 'usuarios' => 'Usuarios', 'seguridad' => 'Registros de seguridad'];
$vista = $_GET['vista'] ?? 'aprobaciones';
$vista = is_string($vista) && isset($vistas[$vista]) ? $vista : 'aprobaciones';

if (es_post()) {
    csrf_verificar();
    $accion = texto_post('accion');
    $id = entero($_POST['id'] ?? 0);
    $destino = 'index.php?vista=' . urlencode(texto_post('vista') ?: $vista);

    switch ($accion) {
        case 'aprobar':
        case 'rechazar':
            // Solo un administrador llega aquí (requerir_admin relee el rol desde la base en cada petición).
            $prod = $pdo->prepare('SELECT id, usuario_id, titulo, estado_publicacion FROM productos WHERE id = ?');
            $prod->execute([$id]);
            $prod = $prod->fetch();
            if (!$prod) {
                flash('error', 'La publicación ya no existe.');
                break;
            }
            if ($accion === 'aprobar') {
                $pdo->prepare(
                    "UPDATE productos SET estado_publicacion = 'aprobado', aprobado_por_id = ?, aprobado_por_nombre = ?, fecha_aprobacion = ?,
                            rechazado_por_id = NULL, fecha_rechazo = NULL, motivo_rechazo = NULL
                     WHERE id = ?"
                )->execute([$admin['id'], $admin['nombre'], ahora(), $id]);
                mensaje_sistema($admin['id'], (int)$prod['usuario_id'], 'sistema',
                    'Tu artículo «' . $prod['titulo'] . '» fue aprobado y ya aparece en los artículos disponibles.');
                registrar_evento('publicacion_aprobada', ['producto' => $id], $admin['id']);
                flash('exito', 'Publicación aprobada: ya es visible para todos.');
            } else {
                $motivo = recortar(texto_post('motivo'), 300);
                if (longitud($motivo) < 5) {
                    flash('error', 'Escribe el motivo del rechazo (mínimo 5 caracteres) para que el dueño sepa qué corregir.');
                    break;
                }
                $pdo->prepare(
                    "UPDATE productos SET estado_publicacion = 'rechazado', rechazado_por_id = ?, fecha_rechazo = ?, motivo_rechazo = ?,
                            aprobado_por_id = NULL, aprobado_por_nombre = NULL, fecha_aprobacion = NULL
                     WHERE id = ?"
                )->execute([$admin['id'], ahora(), $motivo, $id]);
                $pdo->prepare("UPDATE intercambios SET estado = 'cancelado', fecha_respuesta = ? WHERE estado = 'pendiente' AND (producto_solicitado_id = ? OR producto_ofrecido_id = ?)")
                    ->execute([ahora(), $id, $id]);
                mensaje_sistema($admin['id'], (int)$prod['usuario_id'], 'sistema',
                    'Tu artículo «' . $prod['titulo'] . '» no fue aprobado. Motivo: ' . $motivo . '. Puedes editarlo y se enviará de nuevo a revisión.');
                registrar_evento('publicacion_rechazada', ['producto' => $id], $admin['id']);
                flash('info', 'Publicación rechazada. Se avisó al dueño por el chat.');
            }
            break;
        case 'probar_correo':
            // Envía un correo de prueba al propio administrador para comprobar la configuración SMTP.
            require_once TROQLY_RAIZ . '/includes/correo.php';
            if (cfg('SMTP_HOST', '') === '') {
                enviar_correo($admin['email'], 'Prueba de correo de Troqly', "Correo de prueba.\n\nEquipo Troqly");
                flash('info', 'SMTP_HOST está vacío (modo demostración): el correo de prueba se guardó en logs/correo_salida.log y no salió a internet.');
            } elseif (enviar_correo($admin['email'], 'Prueba de correo de Troqly',
                "Hola {$admin['nombre']}:\n\nSi lees esto, Troqly ya envía correos reales (recuperación de contraseña y avisos de bloqueo).\n\nEquipo Troqly")) {
                registrar_evento('correo_prueba', ['enviado' => true], $admin['id']);
                flash('exito', 'Correo de prueba enviado a ' . $admin['email'] . '. Revisa tu bandeja (y spam).');
            } else {
                registrar_evento('correo_prueba', ['enviado' => false], $admin['id']);
                flash('error', 'No se pudo enviar el correo de prueba: ' . correo_ultimo_error());
            }
            break;
        case 'ocultar':
        case 'mostrar':
            $pdo->prepare('UPDATE productos SET oculto = ? WHERE id = ?')->execute([$accion === 'ocultar' ? 1 : 0, $id]);
            if ($accion === 'ocultar') {
                $pdo->prepare("UPDATE intercambios SET estado = 'cancelado', fecha_respuesta = ? WHERE estado = 'pendiente' AND (producto_solicitado_id = ? OR producto_ofrecido_id = ?)")
                    ->execute([ahora(), $id, $id]);
                $pdo->prepare("UPDATE reportes SET estado = 'resuelto' WHERE producto_id = ? AND estado = 'pendiente'")->execute([$id]);
            }
            registrar_evento('moderacion_' . $accion, ['producto' => $id], $admin['id']);
            flash('exito', $accion === 'ocultar' ? 'Publicación oculta.' : 'Publicación visible de nuevo.');
            break;
        case 'eliminar':
            $usos = $pdo->prepare('SELECT COUNT(*) FROM intercambios WHERE producto_solicitado_id = ? OR producto_ofrecido_id = ?');
            $usos->execute([$id, $id]);
            if ((int)$usos->fetchColumn() > 0) {
                flash('error', 'No se puede eliminar porque forma parte de propuestas de trueque; ocúltala en su lugar.');
            } else {
                $pdo->prepare('DELETE FROM productos WHERE id = ?')->execute([$id]);
                registrar_evento('moderacion_eliminar', ['producto' => $id], $admin['id']);
                flash('exito', 'Publicación eliminada.');
            }
            break;
        case 'descartar':
            $pdo->prepare("UPDATE reportes SET estado = 'descartado' WHERE id = ?")->execute([$id]);
            registrar_evento('moderacion_descartar_reporte', ['reporte' => $id], $admin['id']);
            flash('info', 'Reporte descartado.');
            break;
        case 'suspender':
        case 'reactivar':
            if ($id === $admin['id']) {
                flash('error', 'No puedes suspender tu propia cuenta.');
                break;
            }
            $pdo->prepare('UPDATE usuarios SET activo = ? WHERE id = ?')->execute([$accion === 'suspender' ? 0 : 1, $id]);
            if ($accion === 'suspender') {
                $pdo->prepare("UPDATE intercambios SET estado = 'cancelado', fecha_respuesta = ? WHERE estado = 'pendiente' AND (proponente_id = ? OR receptor_id = ?)")
                    ->execute([ahora(), $id, $id]);
            }
            registrar_evento('moderacion_' . $accion, ['usuario_afectado' => $id], $admin['id']);
            flash('exito', $accion === 'suspender' ? 'Cuenta suspendida: ya no puede iniciar sesión y sus publicaciones no se muestran.' : 'Cuenta reactivada.');
            break;
    }
    redirigir($destino);
}

$datos = [];
$consulta = function (string $sql, array $params = []) use ($pdo): array {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
};
if ($vista === 'aprobaciones') {
    $datos = $consulta(
        "SELECT p.id, p.titulo, p.descripcion, p.imagen_url, p.categoria, p.fecha_publicacion, p.estado_publicacion,
                p.aprobado_por_id, p.aprobado_por_nombre, p.fecha_aprobacion, p.fecha_rechazo, p.motivo_rechazo,
                u.nombre AS dueno, r.nombre AS rechazado_por_nombre
         FROM productos p JOIN usuarios u ON u.id = p.usuario_id LEFT JOIN usuarios r ON r.id = p.rechazado_por_id
         WHERE p.oculto = 0
         ORDER BY CASE p.estado_publicacion WHEN 'pendiente' THEN 0 ELSE 1 END,
                  CASE WHEN p.estado_publicacion = 'pendiente' THEN p.fecha_publicacion END ASC,
                  COALESCE(p.fecha_aprobacion, p.fecha_rechazo) DESC, p.id DESC
         LIMIT ?",
        [300]
    );
} elseif ($vista === 'reportes') {
    $datos = $consulta(
        "SELECT r.*, p.titulo, p.imagen_url, p.oculto, p.usuario_id AS dueno_id, d.nombre AS dueno, d.activo AS dueno_activo, rep.nombre AS reportante
         FROM reportes r JOIN productos p ON p.id = r.producto_id JOIN usuarios d ON d.id = p.usuario_id JOIN usuarios rep ON rep.id = r.reportante_id
         ORDER BY CASE WHEN r.estado = 'pendiente' THEN 0 ELSE 1 END, r.fecha DESC LIMIT ?",
        [200]
    );
} elseif ($vista === 'publicaciones') {
    $datos = $consulta(
        "SELECT p.id, p.titulo, p.imagen_url, p.categoria, p.disponible, p.oculto, p.fecha_publicacion, p.estado_publicacion,
                p.aprobado_por_nombre, p.fecha_aprobacion, u.nombre AS dueno,
                (SELECT COUNT(*) FROM reportes r WHERE r.producto_id = p.id AND r.estado = 'pendiente') AS reportes
         FROM productos p JOIN usuarios u ON u.id = p.usuario_id ORDER BY p.fecha_publicacion DESC, p.id DESC LIMIT ?",
        [300]
    );
} elseif ($vista === 'usuarios') {
    $datos = $consulta('SELECT id, nombre, email, rol, activo, fecha_registro, usa_2fa, bloqueado_hasta FROM usuarios ORDER BY fecha_registro DESC, id DESC LIMIT ?', [300]);
} else {
    $archivo = TROQLY_LOGS . '/seguridad.log';
    if (is_file($archivo)) {
        $lineas = array_slice(file($archivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), -300);
        foreach (array_reverse($lineas) as $l) {
            $j = json_decode($l, true);
            if (is_array($j)) {
                $datos[] = $j;
            }
        }
    }
    // Intentos maliciosos (XSS / inyección SQL) del archivo dedicado logs/security.log.
    $ataques = [];
    $archivoAtaques = TROQLY_LOGS . '/security.log';
    if (is_file($archivoAtaques)) {
        $ataques = array_reverse(array_slice(file($archivoAtaques, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), -100));
    }
}

$boton = function (string $accion, int $id, string $texto, string $clase = 'btn-secundario', string $confirmar = '') use ($vista) {
    return '<form method="post" class="inline"' . ($confirmar ? ' data-confirmar="' . e($confirmar) . '"' : '') . '>' . csrf_campo()
        . '<input type="hidden" name="vista" value="' . e($vista) . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<button type="submit" name="accion" value="' . e($accion) . '" class="btn ' . e($clase) . ' btn-chico">' . e($texto) . '</button></form>';
};

$cuenta = $pdo->prepare('SELECT COUNT(*) FROM productos WHERE estado_publicacion = ? AND oculto = 0');
$cuenta->execute(['pendiente']);
$pendientesAprobar = (int)$cuenta->fetchColumn();
$img = fn(string $u) => strpos($u, 'https://') === 0 ? $u : url($u);
$fecha = fn(?string $f) => $f ? date('d/m/Y H:i', strtotime($f)) : '';

$titulo = 'Administración';
$activa = 'admin';
require __DIR__ . '/../includes/header.php';
?>
<div class="max-w-7xl mx-auto py-10 px-4">
    <h1 class="text-2xl font-bold text-gray-900 mb-6">Administración</h1>
    <div class="pestanas mb-6">
        <?php foreach ($vistas as $clave => $nombre): ?>
            <a href="index.php?vista=<?= e($clave) ?>" class="pestana <?= $vista === $clave ? 'activa' : '' ?>"><?= e($nombre) ?><?php if ($clave === 'aprobaciones' && $pendientesAprobar > 0): ?> <span class="badge" data-pendientes-aprobar><?= $pendientesAprobar ?></span><?php endif; ?></a>
        <?php endforeach; ?>
    </div>

    <div class="tarjeta overflow-x-auto">
    <?php if ($vista === 'aprobaciones'): ?>
        <p class="p-4 text-sm text-gray-600">Los artículos nuevos o editados quedan <strong>pendientes</strong> y no aparecen en los artículos disponibles hasta que un administrador los apruebe. Se guarda quién aprobó y cuándo.</p>
        <table class="tabla">
            <thead><tr><th>Publicación</th><th>Dueño</th><th>Enviado</th><th>Estado</th><th>Revisó</th><th>Acciones</th></tr></thead>
            <tbody>
            <?php if (!$datos): ?><tr><td colspan="6" class="text-center text-gray-500">No hay publicaciones.</td></tr><?php endif; ?>
            <?php foreach ($datos as $p): ?>
                <tr data-aprobacion="<?= (int)$p['id'] ?>" data-estado="<?= e($p['estado_publicacion']) ?>">
                    <td><div class="flex items-center gap-2"><img src="<?= e($img($p['imagen_url'])) ?>" alt="" class="w-12 h-12 object-cover rounded">
                        <span><span class="font-medium"><?= e($p['titulo']) ?></span><br><span class="text-xs text-gray-500"><?= e($p['categoria']) ?> · <?= e(recortar((string)$p['descripcion'], 80)) ?></span></span></div></td>
                    <td><?= e($p['dueno']) ?></td>
                    <td class="whitespace-nowrap"><?= e($fecha($p['fecha_publicacion'])) ?></td>
                    <td><span class="estado estado-<?= e($p['estado_publicacion']) ?>"><?= e(ucfirst($p['estado_publicacion'])) ?></span></td>
                    <td class="text-sm" data-revision>
                        <?php if ($p['estado_publicacion'] === 'aprobado'): ?>
                            <span data-aprobado-por>Aprobó: <strong><?= e((string)$p['aprobado_por_nombre']) ?></strong> (ID <?= (int)$p['aprobado_por_id'] ?>)</span><br><span class="text-xs text-gray-500"><?= e($fecha($p['fecha_aprobacion'])) ?></span>
                        <?php elseif ($p['estado_publicacion'] === 'rechazado'): ?>
                            Rechazó: <strong><?= e((string)$p['rechazado_por_nombre']) ?></strong><br><span class="text-xs text-gray-500"><?= e($fecha($p['fecha_rechazo'])) ?> · <?= e((string)$p['motivo_rechazo']) ?></span>
                        <?php else: ?><span class="text-gray-400">—</span><?php endif; ?>
                    </td>
                    <td class="whitespace-nowrap">
                        <?php if ($p['estado_publicacion'] !== 'aprobado'): ?><?= $boton('aprobar', (int)$p['id'], 'Aprobar', 'btn-primario') ?><?php endif; ?>
                        <?php if ($p['estado_publicacion'] !== 'rechazado'): ?>
                        <form method="post" class="flex gap-1 mt-1" data-rechazo>
                            <?= csrf_campo() ?><input type="hidden" name="vista" value="aprobaciones"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <label class="sr-only" for="motivo<?= (int)$p['id'] ?>">Motivo del rechazo</label>
                            <input id="motivo<?= (int)$p['id'] ?>" name="motivo" required minlength="5" maxlength="300" placeholder="Motivo del rechazo" class="campo campo-chico">
                            <button type="submit" name="accion" value="rechazar" class="btn btn-peligro btn-chico">Rechazar</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php elseif ($vista === 'reportes'): ?>
        <table class="tabla">
            <thead><tr><th>Publicación</th><th>Motivo</th><th>Reportó</th><th>Fecha</th><th>Estado</th><th>Acciones</th></tr></thead>
            <tbody>
            <?php if (!$datos): ?><tr><td colspan="6" class="text-center text-gray-500">No hay reportes.</td></tr><?php endif; ?>
            <?php foreach ($datos as $r): ?>
                <tr data-reporte="<?= (int)$r['id'] ?>">
                    <td><div class="flex items-center gap-2"><img src="<?= e(strpos($r['imagen_url'], 'https://') === 0 ? $r['imagen_url'] : url($r['imagen_url'])) ?>" alt="" class="w-10 h-10 object-cover rounded"><span><?= e($r['titulo']) ?><br><span class="text-xs text-gray-500">de <?= e($r['dueno']) ?></span></span></div></td>
                    <td><?= e($r['motivo']) ?><?php if ($r['detalle']): ?><br><span class="text-xs text-gray-500"><?= e($r['detalle']) ?></span><?php endif; ?></td>
                    <td><?= e($r['reportante']) ?></td>
                    <td><?= e(date('d/m/Y H:i', strtotime($r['fecha']))) ?></td>
                    <td><span class="estado estado-<?= e($r['estado']) ?>"><?= e(ucfirst($r['estado'])) ?></span><?php if ((int)$r['oculto'] === 1): ?> <span class="estado estado-rechazado">Oculta</span><?php endif; ?></td>
                    <td class="space-x-1 whitespace-nowrap">
                        <?php if ((int)$r['oculto'] === 0): ?><?= $boton('ocultar', (int)$r['producto_id'], 'Ocultar publicación', 'btn-peligro') ?><?php endif; ?>
                        <?php if ($r['estado'] === 'pendiente'): ?><?= $boton('descartar', (int)$r['id'], 'Descartar') ?><?php endif; ?>
                        <?php if ((int)$r['dueno_activo'] === 1 && (int)$r['dueno_id'] !== $admin['id']): ?><?= $boton('suspender', (int)$r['dueno_id'], 'Suspender dueño', 'btn-peligro', '¿Suspender la cuenta de este usuario?') ?><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php elseif ($vista === 'publicaciones'): ?>
        <table class="tabla">
            <thead><tr><th>Publicación</th><th>Dueño</th><th>Categoría</th><th>Estado</th><th>Aprobación</th><th>Reportes</th><th>Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($datos as $p): ?>
                <tr data-admin-producto="<?= (int)$p['id'] ?>">
                    <td><?= e($p['titulo']) ?><br><span class="text-xs text-gray-500"><?= e(date('d/m/Y', strtotime($p['fecha_publicacion']))) ?></span></td>
                    <td><?= e($p['dueno']) ?></td>
                    <td><?= e($p['categoria']) ?></td>
                    <td><?= (int)$p['oculto'] === 1 ? '<span class="estado estado-rechazado">Oculta</span>' : ((int)$p['disponible'] === 1 ? '<span class="estado estado-disponible">Visible</span>' : '<span class="estado estado-cancelado">No disponible</span>') ?></td>
                    <td class="text-sm"><span class="estado estado-<?= e($p['estado_publicacion']) ?>"><?= e(ucfirst($p['estado_publicacion'])) ?></span>
                        <?php if ($p['estado_publicacion'] === 'aprobado' && $p['aprobado_por_nombre']): ?><br><span class="text-xs text-gray-500">por <?= e($p['aprobado_por_nombre']) ?> · <?= e($fecha($p['fecha_aprobacion'])) ?></span><?php endif; ?></td>
                    <td><?= (int)$p['reportes'] ?></td>
                    <td class="space-x-1 whitespace-nowrap">
                        <?= (int)$p['oculto'] === 1 ? $boton('mostrar', (int)$p['id'], 'Mostrar') : $boton('ocultar', (int)$p['id'], 'Ocultar', 'btn-peligro') ?>
                        <?= $boton('eliminar', (int)$p['id'], 'Eliminar', 'btn-peligro', '¿Eliminar definitivamente esta publicación?') ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php elseif ($vista === 'usuarios'): ?>
        <table class="tabla">
            <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Registro</th><th>2FA</th><th>Estado</th><th>Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($datos as $x): ?>
                <tr data-admin-usuario="<?= (int)$x['id'] ?>">
                    <td><?= e($x['nombre']) ?></td>
                    <td><?= e($x['email']) ?></td>
                    <td><?= e($x['rol']) ?></td>
                    <td><?= e(date('d/m/Y', strtotime($x['fecha_registro']))) ?></td>
                    <td><?= (int)$x['usa_2fa'] === 1 ? 'Sí' : 'No' ?></td>
                    <td><?= (int)$x['activo'] === 1 ? '<span class="estado estado-disponible">Activa</span>' : '<span class="estado estado-rechazado">Suspendida</span>' ?>
                        <?php if ($x['bloqueado_hasta'] && $x['bloqueado_hasta'] > ahora()): ?><span class="estado estado-pendiente">Bloqueo temporal</span><?php endif; ?></td>
                    <td><?php if ((int)$x['id'] !== $admin['id']): ?><?= (int)$x['activo'] === 1 ? $boton('suspender', (int)$x['id'], 'Suspender', 'btn-peligro', '¿Suspender esta cuenta?') : $boton('reactivar', (int)$x['id'], 'Reactivar') ?><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <div class="p-4 flex flex-col md:flex-row md:items-center gap-3 border-b border-gray-100" data-prueba-correo>
            <p class="text-sm text-gray-600 flex-1">Correo: <?= cfg('SMTP_HOST', '') === '' ? '<strong>modo demostración</strong> (los correos se guardan en logs/correo_salida.log)' : 'envío real por <strong>' . e(cfg('SMTP_HOST')) . ':' . e(cfg('SMTP_PUERTO', '587')) . '</strong> como ' . e(cfg('SMTP_REMITENTE', cfg('SMTP_USUARIO', ''))) ?></p>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="vista" value="seguridad">
                <button type="submit" name="accion" value="probar_correo" class="btn btn-secundario">Enviarme un correo de prueba</button></form>
        </div>
        <table class="tabla">
            <thead><tr><th>Fecha</th><th>Evento</th><th>Usuario</th><th>IP</th><th>Detalle</th></tr></thead>
            <tbody>
            <?php if (!$datos): ?><tr><td colspan="5" class="text-center text-gray-500">Sin eventos registrados.</td></tr><?php endif; ?>
            <?php foreach ($datos as $ev): ?>
                <tr>
                    <td class="whitespace-nowrap"><?= e($ev['fecha'] ?? '') ?></td>
                    <td><?= e($ev['evento'] ?? '') ?></td>
                    <td><?= e((string)($ev['usuario'] ?? '—')) ?></td>
                    <td><?= e($ev['ip'] ?? '') ?></td>
                    <td class="text-xs"><?= e(json_encode($ev['detalle'] ?? [], JSON_UNESCAPED_UNICODE)) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <h2 class="text-lg font-semibold text-gray-900 p-4 pb-2">Intentos maliciosos bloqueados <span class="text-sm font-normal text-gray-500">(logs/security.log)</span></h2>
        <div class="px-4 pb-4" data-security-log>
            <?php if (!$ataques): ?><p class="text-sm text-gray-500">Sin intentos registrados.</p><?php endif; ?>
            <?php foreach ($ataques as $linea): ?><pre class="text-xs whitespace-pre-wrap border-b border-gray-100 py-1"><?= e($linea) ?></pre><?php endforeach; ?>
        </div>
    <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
