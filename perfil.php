<?php
/** RF08 - Perfil · RF05 - Disponibilidad · RF16/RF18 - Configuración de avisos y 2FA · RF22 - Eliminar la cuenta. */
require __DIR__ . '/includes/bootstrap.php';

$u = requerir_login();
$errores = [];

if (es_post()) {
    csrf_verificar();
    $accion = texto_post('accion');

    if ($accion === 'datos') {
        $nombre = texto_post('nombre');
        $telefono = preg_replace('/\D/', '', texto_post('telefono'));
        if (longitud($nombre) < 2 || longitud($nombre) > 100) {
            $errores['nombre'] = 'Escribe tu nombre (de 2 a 100 caracteres).';
        }
        if (!telefono_valido($telefono)) {
            $errores['telefono'] = 'El teléfono debe tener 10 dígitos.';
        }
        if (!$errores) {
            $pdo->prepare('UPDATE usuarios SET nombre = ?, telefono = ? WHERE id = ?')->execute([$nombre, $telefono, $u['id']]);
            $_SESSION['user_name'] = $nombre;
            flash('exito', 'Guardamos tus datos.');
            redirigir('perfil.php');
        }
    } elseif ($accion === 'avisos') {
        $valor = texto_post('notificaciones') === '1' ? 1 : 0;
        $pdo->prepare('UPDATE usuarios SET notificaciones = ? WHERE id = ?')->execute([$valor, $u['id']]);
        flash('exito', $valor ? 'Activaste los avisos de mensajes nuevos.' : 'Silenciaste los avisos de mensajes nuevos.');
        redirigir('perfil.php#preferencias');
    } elseif ($accion === 'disponibilidad') {
        $id = entero($_POST['producto_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id, titulo, disponible, oculto FROM productos WHERE id = ? AND usuario_id = ?');
        $stmt->execute([$id, $u['id']]);
        $p = $stmt->fetch();
        if (!$p) {
            registrar_evento('disponibilidad_ajena_denegada', ['producto' => $id], $u['id']);
            flash('error', 'Solo puedes cambiar tus propias publicaciones.');
        } elseif ((int)$p['disponible'] === 1) {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE productos SET disponible = 0 WHERE id = ?')->execute([$id]);
            // Las propuestas pendientes con este artículo ya no pueden aceptarse.
            $pend = $pdo->prepare("SELECT id, proponente_id, receptor_id FROM intercambios WHERE estado = 'pendiente' AND (producto_solicitado_id = ? OR producto_ofrecido_id = ?)");
            $pend->execute([$id, $id]);
            foreach ($pend->fetchAll() as $i) {
                $pdo->prepare("UPDATE intercambios SET estado = 'cancelado', fecha_respuesta = ? WHERE id = ?")->execute([ahora(), $i['id']]);
                $otro = (int)$i['proponente_id'] === $u['id'] ? (int)$i['receptor_id'] : (int)$i['proponente_id'];
                mensaje_sistema($u['id'], $otro, 'sistema', 'Se canceló una propuesta porque «' . $p['titulo'] . '» ya no está disponible.', (int)$i['id']);
            }
            $pdo->commit();
            flash('info', 'Marcaste «' . $p['titulo'] . '» como no disponible.');
        } else {
            $acep = $pdo->prepare("SELECT COUNT(*) FROM intercambios WHERE estado = 'aceptado' AND (producto_solicitado_id = ? OR producto_ofrecido_id = ?)");
            $acep->execute([$id, $id]);
            if ((int)$acep->fetchColumn() > 0) {
                flash('error', 'Este artículo ya se intercambió, así que no puede volver a estar disponible.');
            } else {
                $pdo->prepare('UPDATE productos SET disponible = 1 WHERE id = ?')->execute([$id]);
                flash('exito', 'Marcaste «' . $p['titulo'] . '» como disponible.');
            }
        }
        redirigir('perfil.php#publicaciones');
    } elseif ($accion === 'eliminar_cuenta') {
        $clave = 'eliminar_cuenta:' . $u['id'];
        $fila = $pdo->prepare('SELECT password, rol FROM usuarios WHERE id = ?');
        $fila->execute([$u['id']]);
        $fila = $fila->fetch();
        if ($fila['rol'] === 'admin') {
            $errores['eliminar'] = 'Las cuentas de administrador no se eliminan desde aquí. Escribe a troqlytroqly@gmail.com.';
        } elseif (limite_alcanzado($clave, 5, 900)) {
            $errores['eliminar'] = 'Hiciste demasiados intentos. Espera 15 minutos e intenta de nuevo.';
        } elseif (texto_post('confirmo') !== '1') {
            $errores['eliminar'] = 'Marca la casilla para confirmar que entiendes que no se puede deshacer.';
        } elseif (!password_verify((string)($_POST['password'] ?? ''), $fila['password'])) {
            limite_registrar($clave);
            registrar_evento('eliminar_cuenta_password_incorrecta', [], $u['id']);
            $errores['eliminar'] = 'La contraseña no es correcta.';
        } else {
            // Borra todo lo de la cuenta en una transacción. Se hace tabla por tabla (no solo con
            // ON DELETE CASCADE) para que el orden sea seguro: los trueques apuntan a los artículos.
            $id = $u['id'];
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM reportes WHERE reportante_id = ? OR producto_id IN (SELECT id FROM productos WHERE usuario_id = ?)')->execute([$id, $id]);
            $pdo->prepare('DELETE FROM mensajes_chat WHERE usuario_id_remitente = ? OR usuario_id_destinatario = ?')->execute([$id, $id]);
            $pdo->prepare('DELETE FROM intercambios WHERE proponente_id = ? OR receptor_id = ?')->execute([$id, $id]);
            $pdo->prepare('DELETE FROM escribiendo WHERE usuario_id = ? OR destinatario_id = ?')->execute([$id, $id]);
            $pdo->prepare('DELETE FROM tokens_recuperacion WHERE usuario_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM productos WHERE usuario_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$id]);
            $pdo->commit();
            registrar_evento('cuenta_eliminada', [], $id);
            cerrar_sesion();
            session_start();
            session_regenerate_id(true);
            flash('exito', 'Eliminamos tu cuenta y todos tus datos. Gracias por usar Troqly.');
            redirigir('index.php');
        }
    }
}

$stmt = $pdo->prepare('SELECT nombre, email, telefono, notificaciones, usa_2fa, fecha_registro FROM usuarios WHERE id = ?');
$stmt->execute([$u['id']]);
$datos = $stmt->fetch();
if (es_post() && isset($_POST['nombre'])) {
    $datos['nombre'] = texto_post('nombre');
    $datos['telefono'] = texto_post('telefono');
}

$stmt = $pdo->prepare(
    "SELECT p.*, (SELECT COUNT(*) FROM intercambios i WHERE i.estado = 'aceptado' AND (i.producto_solicitado_id = p.id OR i.producto_ofrecido_id = p.id)) AS intercambiado
     FROM productos p WHERE p.usuario_id = ? ORDER BY p.fecha_publicacion DESC, p.id DESC"
);
$stmt->execute([$u['id']]);
$mis = $stmt->fetchAll();

$titulo = 'Mi perfil';
$activa = 'perfil';
require __DIR__ . '/includes/header.php';
?>
<div class="max-w-4xl mx-auto py-10 px-4 space-y-8">
    <h1 class="text-2xl font-bold text-gray-900">Mi perfil</h1>

    <section class="tarjeta p-6" id="datos">
        <h2 class="text-lg font-semibold text-gray-900 mb-4">Mis datos</h2>
        <form method="post" class="grid md:grid-cols-2 gap-4" novalidate>
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="datos">
            <div>
                <label for="nombre" class="etiqueta">Nombre *</label>
                <input id="nombre" name="nombre" required maxlength="100" class="campo" value="<?= e($datos['nombre']) ?>">
                <?php if (isset($errores['nombre'])): ?><p class="error-campo"><?= e($errores['nombre']) ?></p><?php endif; ?>
            </div>
            <div>
                <label for="telefono" class="etiqueta">Teléfono (10 dígitos) *</label>
                <input id="telefono" name="telefono" required inputmode="numeric" maxlength="10" class="campo" data-validar="telefono" value="<?= e($datos['telefono']) ?>">
                <?php if (isset($errores['telefono'])): ?><p class="error-campo"><?= e($errores['telefono']) ?></p><?php endif; ?>
            </div>
            <div>
                <span class="etiqueta">Correo</span>
                <p class="text-gray-700"><?= e($datos['email']) ?></p>
            </div>
            <div class="flex items-end">
                <button type="submit" class="btn btn-primario">Guardar datos</button>
            </div>
        </form>
        <p class="ayuda mt-3">Tu correo y tu teléfono nunca se muestran a otros usuarios.</p>
    </section>

    <section class="tarjeta p-6" id="preferencias">
        <h2 class="text-lg font-semibold text-gray-900 mb-4">Configuración</h2>
        <div class="space-y-6">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <p class="font-medium text-gray-900">Avisos de mensajes nuevos</p>
                    <p class="text-sm text-gray-600">Te avisamos con una notificación del navegador cuando llega un mensaje y Troqly está abierto en otra pestaña o minimizado.</p>
                    <p class="text-sm text-gray-500" data-estado-permiso></p>
                </div>
                <div class="flex gap-2">
                    <form method="post">
                        <?= csrf_campo() ?>
                        <input type="hidden" name="accion" value="avisos">
                        <input type="hidden" name="notificaciones" value="<?= (int)$datos['notificaciones'] === 1 ? '0' : '1' ?>">
                        <button type="submit" class="interruptor <?= (int)$datos['notificaciones'] === 1 ? 'encendido' : '' ?>" role="switch" aria-checked="<?= (int)$datos['notificaciones'] === 1 ? 'true' : 'false' ?>" aria-label="Avisos de mensajes nuevos" data-interruptor="avisos">
                            <span></span>
                        </button>
                    </form>
                    <button type="button" class="btn btn-secundario" data-activar-avisos>Permitir en este navegador</button>
                </div>
            </div>
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <p class="font-medium text-gray-900">Verificación en dos pasos</p>
                    <p class="text-sm text-gray-600">Pide un código de tu aplicación de autenticación además de la contraseña.</p>
                </div>
                <a href="seguridad_2fa.php" class="btn btn-secundario">
                    <?= (int)$datos['usa_2fa'] === 1 ? 'Activada · Administrar' : 'Activar' ?>
                </a>
            </div>
        </div>
    </section>

    <section id="publicaciones">
        <div class="flex justify-between items-center mb-4">
            <h2 class="text-lg font-semibold text-gray-900">Mis publicaciones</h2>
            <a href="publicar.php" class="btn btn-primario">Publicar artículo</a>
        </div>
        <?php if (!$mis): ?>
            <div class="tarjeta p-6 text-center text-gray-600">Aún no publicas artículos.</div>
        <?php endif; ?>
        <div class="grid gap-4">
            <?php foreach ($mis as $p): $intercambiado = (int)$p['intercambiado'] > 0; ?>
            <div class="tarjeta p-4 flex flex-col sm:flex-row sm:items-center gap-4" data-mi-producto="<?= (int)$p['id'] ?>">
                <img src="<?= e($p['imagen_url']) ?>" alt="<?= e($p['titulo']) ?>" class="w-24 h-24 object-cover rounded-lg">
                <div class="flex-1">
                    <h3 class="font-bold text-gray-900"><?= e($p['titulo']) ?></h3>
                    <p class="text-sm text-gray-500"><?= e($p['categoria']) ?> · <?= e(date('d/m/Y', strtotime($p['fecha_publicacion']))) ?></p>
                    <p class="mt-1">
                        <?php if ($intercambiado): ?><span class="estado estado-aceptado">Intercambiado</span>
                        <?php elseif ((int)$p['disponible'] === 1): ?><span class="estado estado-disponible">Disponible</span>
                        <?php else: ?><span class="estado estado-cancelado">No disponible</span><?php endif; ?>
                        <?php if ((int)$p['oculto'] === 1): ?><span class="estado estado-rechazado">Oculto por moderación</span><?php endif; ?>
                        <?php if ($p['estado_publicacion'] === 'pendiente'): ?><span class="estado estado-pendiente" data-estado-publicacion="pendiente">En revisión</span>
                        <?php elseif ($p['estado_publicacion'] === 'rechazado'): ?><span class="estado estado-rechazado" data-estado-publicacion="rechazado">Rechazado</span>
                        <?php else: ?><span class="estado estado-aprobado" data-estado-publicacion="aprobado">Aprobado</span><?php endif; ?>
                    </p>
                    <?php if ($p['estado_publicacion'] === 'pendiente'): ?><p class="ayuda mt-1">Un administrador debe aprobarlo antes de que aparezca en los artículos disponibles.</p>
                    <?php elseif ($p['estado_publicacion'] === 'rechazado'): ?><p class="error-campo mt-1">Motivo: <?= e((string)$p['motivo_rechazo']) ?>. Edítalo para enviarlo de nuevo a revisión.</p><?php endif; ?>
                </div>
                <div class="flex flex-col sm:flex-row gap-2">
                    <a href="publicar.php?id=<?= (int)$p['id'] ?>" class="btn btn-secundario">Editar</a>
                    <?php if (!$intercambiado): ?>
                    <form method="post" <?= (int)$p['disponible'] === 1 ? 'data-confirmar="¿Marcar este artículo como no disponible? Se cancelarán sus propuestas pendientes."' : '' ?>>
                        <?= csrf_campo() ?>
                        <input type="hidden" name="accion" value="disponibilidad">
                        <input type="hidden" name="producto_id" value="<?= (int)$p['id'] ?>">
                        <button type="submit" class="btn <?= (int)$p['disponible'] === 1 ? 'btn-secundario' : 'btn-primario' ?> w-full">
                            <?= (int)$p['disponible'] === 1 ? 'Marcar como no disponible' : 'Marcar como disponible' ?>
                        </button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if ($u['rol'] === 'admin' && isset($errores['eliminar'])): ?>
    <div class="alerta alerta-error" role="alert"><?= e($errores['eliminar']) ?></div>
    <?php endif; ?>
    <?php if ($u['rol'] !== 'admin'): ?>
    <section class="tarjeta p-6 border border-red-200" id="eliminar">
        <h2 class="text-lg font-semibold text-red-700 mb-2">Eliminar mi cuenta</h2>
        <p class="text-sm text-gray-600 mb-4">Se borran para siempre tus datos, tus publicaciones, tus propuestas (también las aceptadas) y tus conversaciones del chat. No se puede deshacer.</p>
        <?php if (isset($errores['eliminar'])): ?><div class="alerta alerta-error mb-4" role="alert"><?= e($errores['eliminar']) ?></div><?php endif; ?>
        <form method="post" class="space-y-4" data-confirmar="¿Seguro que quieres eliminar tu cuenta? Esta acción no se puede deshacer.">
            <?= csrf_campo() ?>
            <input type="hidden" name="accion" value="eliminar_cuenta">
            <div>
                <label for="password_eliminar" class="etiqueta">Escribe tu contraseña para confirmar</label>
                <input id="password_eliminar" type="password" name="password" required autocomplete="current-password" class="campo">
            </div>
            <label class="flex items-start gap-2 text-sm text-gray-700">
                <input type="checkbox" name="confirmo" value="1" required class="mt-1">
                <span>Entiendo que mi cuenta y todos mis datos se borrarán y no se pueden recuperar.</span>
            </label>
            <button type="submit" class="btn btn-peligro">Eliminar mi cuenta</button>
        </form>
    </section>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
