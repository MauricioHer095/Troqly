<?php
/** RF11 - Responder propuestas (aceptar / rechazar) y ver el estado de las enviadas. */
require __DIR__ . '/includes/bootstrap.php';

$u = requerir_login();
$vista = ($_GET['vista'] ?? '') === 'enviadas' ? 'enviadas' : 'recibidas';

if (es_post()) {
    csrf_verificar();
    $accion = texto_post('accion');
    $id = entero($_POST['intercambio_id'] ?? 0);

    $stmt = $pdo->prepare(
        "SELECT i.*, ps.titulo AS t_solicitado, po.titulo AS t_ofrecido
         FROM intercambios i
         JOIN productos ps ON ps.id = i.producto_solicitado_id
         JOIN productos po ON po.id = i.producto_ofrecido_id
         WHERE i.id = ? AND i.estado = 'pendiente'"
    );
    $stmt->execute([$id]);
    $i = $stmt->fetch();

    if (!$i) {
        flash('error', 'Esa propuesta ya no está pendiente.');
    } elseif (in_array($accion, ['aceptar', 'rechazar'], true) && (int)$i['receptor_id'] !== $u['id']) {
        registrar_evento('propuesta_ajena_denegada', ['intercambio' => $id], $u['id']);
        flash('error', 'Solo quien recibe la propuesta puede responderla.');
    } elseif ($accion === 'cancelar' && (int)$i['proponente_id'] !== $u['id']) {
        registrar_evento('propuesta_ajena_denegada', ['intercambio' => $id], $u['id']);
        flash('error', 'Solo quien envió la propuesta puede cancelarla.');
    } elseif ($accion === 'aceptar') {
        $pdo->beginTransaction();
        // Reserva atómica: solo continúa si los dos artículos siguen aprobados, disponibles y visibles.
        $reserva = $pdo->prepare("UPDATE productos SET disponible = 0 WHERE id IN (?, ?) AND disponible = 1 AND oculto = 0 AND estado_publicacion = 'aprobado'");
        $reserva->execute([$i['producto_solicitado_id'], $i['producto_ofrecido_id']]);
        $marca = $pdo->prepare("UPDATE intercambios SET estado = 'aceptado', fecha_respuesta = ? WHERE id = ? AND estado = 'pendiente'");
        if ($reserva->rowCount() !== 2) {
            $pdo->rollBack();
            flash('error', 'No se pudo aceptar: uno de los artículos ya no está disponible o está en revisión por un administrador.');
        } else {
            $marca->execute([ahora(), $id]);
            if ($marca->rowCount() !== 1) {
                $pdo->rollBack();
                flash('error', 'Esa propuesta ya no está pendiente.');
            } else {
                // Las demás propuestas pendientes con cualquiera de los dos artículos se cancelan.
                $otras = $pdo->prepare(
                    "SELECT id, proponente_id, receptor_id FROM intercambios
                     WHERE estado = 'pendiente' AND id <> ?
                       AND (producto_solicitado_id IN (?, ?) OR producto_ofrecido_id IN (?, ?))"
                );
                $a = $i['producto_solicitado_id'];
                $b = $i['producto_ofrecido_id'];
                $otras->execute([$id, $a, $b, $a, $b]);
                foreach ($otras->fetchAll() as $o) {
                    $pdo->prepare("UPDATE intercambios SET estado = 'cancelado', fecha_respuesta = ? WHERE id = ?")->execute([ahora(), $o['id']]);
                    $destino = (int)$o['proponente_id'] === $u['id'] ? (int)$o['receptor_id'] : (int)$o['proponente_id'];
                    mensaje_sistema($u['id'], $destino, 'sistema', 'Se canceló una propuesta porque uno de los artículos ya se intercambió.', (int)$o['id']);
                }
                mensaje_sistema($u['id'], (int)$i['proponente_id'], 'sistema',
                    '¡Acepté tu propuesta! Cambiamos tu «' . $i['t_ofrecido'] . '» por mi «' . $i['t_solicitado'] . '». Acordemos la entrega por aquí.', $id);
                $pdo->commit();
                registrar_evento('propuesta_aceptada', ['intercambio' => $id], $u['id']);
                flash('exito', 'Aceptaste el trueque. Acuerden la entrega por el chat.');
            }
        }
    } elseif ($accion === 'rechazar') {
        $pdo->prepare("UPDATE intercambios SET estado = 'rechazado', fecha_respuesta = ? WHERE id = ? AND estado = 'pendiente'")->execute([ahora(), $id]);
        mensaje_sistema($u['id'], (int)$i['proponente_id'], 'sistema', 'Rechacé tu propuesta por mi «' . $i['t_solicitado'] . '».', $id);
        flash('info', 'Rechazaste la propuesta.');
    } elseif ($accion === 'cancelar') {
        $pdo->prepare("UPDATE intercambios SET estado = 'cancelado', fecha_respuesta = ? WHERE id = ? AND estado = 'pendiente'")->execute([ahora(), $id]);
        mensaje_sistema($u['id'], (int)$i['receptor_id'], 'sistema', 'Cancelé mi propuesta por tu «' . $i['t_solicitado'] . '».', $id);
        flash('info', 'Cancelaste tu propuesta.');
    }
    redirigir('propuestas.php?vista=' . ($accion === 'cancelar' ? 'enviadas' : 'recibidas'));
}

$campo = $vista === 'enviadas' ? 'i.proponente_id' : 'i.receptor_id';
$otro = $vista === 'enviadas' ? 'i.receptor_id' : 'i.proponente_id';
$stmt = $pdo->prepare(
    "SELECT i.*, ps.titulo AS t_solicitado, ps.imagen_url AS img_solicitado, po.titulo AS t_ofrecido, po.imagen_url AS img_ofrecido,
            u.nombre AS otro_nombre, u.id AS otro_id
     FROM intercambios i
     JOIN productos ps ON ps.id = i.producto_solicitado_id
     JOIN productos po ON po.id = i.producto_ofrecido_id
     JOIN usuarios u ON u.id = $otro
     WHERE $campo = ?
     ORDER BY CASE WHEN i.estado = 'pendiente' THEN 0 ELSE 1 END, i.fecha DESC, i.id DESC
     LIMIT 100"
);
$stmt->execute([$u['id']]);
$lista = $stmt->fetchAll();

$nombresEstado = ['pendiente' => 'Pendiente', 'aceptado' => 'Aceptada', 'rechazado' => 'Rechazada', 'cancelado' => 'Cancelada'];
$titulo = 'Propuestas';
$activa = 'propuestas';
require __DIR__ . '/includes/header.php';
?>
<div class="max-w-4xl mx-auto py-10 px-4">
    <h1 class="text-2xl font-bold text-gray-900 mb-6">Propuestas de trueque</h1>
    <div class="pestanas mb-6" role="tablist">
        <a href="propuestas.php" class="pestana <?= $vista === 'recibidas' ? 'activa' : '' ?>" role="tab" aria-selected="<?= $vista === 'recibidas' ? 'true' : 'false' ?>">Recibidas</a>
        <a href="propuestas.php?vista=enviadas" class="pestana <?= $vista === 'enviadas' ? 'activa' : '' ?>" role="tab" aria-selected="<?= $vista === 'enviadas' ? 'true' : 'false' ?>">Enviadas</a>
    </div>

    <?php if (!$lista): ?>
        <div class="tarjeta p-6 text-center text-gray-600">
            <?= $vista === 'enviadas' ? 'Aún no envías propuestas. Busca un artículo que te guste y propón un trueque.' : 'Aún no recibes propuestas.' ?>
        </div>
    <?php endif; ?>

    <div class="space-y-4">
        <?php foreach ($lista as $i): ?>
        <div class="tarjeta p-4" data-intercambio="<?= (int)$i['id'] ?>" data-estado="<?= e($i['estado']) ?>">
            <div class="flex flex-col md:flex-row md:items-center gap-4">
                <div class="flex items-center gap-3 flex-1">
                    <img src="<?= e($i['img_ofrecido']) ?>" alt="" class="w-16 h-16 object-cover rounded-lg">
                    <div class="text-sm">
                        <p class="text-gray-500"><?= $vista === 'enviadas' ? 'Ofreces' : 'Te ofrecen' ?></p>
                        <p class="font-semibold text-gray-900"><?= e($i['t_ofrecido']) ?></p>
                    </div>
                    <span class="text-2xl text-gray-400" aria-hidden="true">⇄</span>
                    <img src="<?= e($i['img_solicitado']) ?>" alt="" class="w-16 h-16 object-cover rounded-lg">
                    <div class="text-sm">
                        <p class="text-gray-500"><?= $vista === 'enviadas' ? 'Por su' : 'Por tu' ?></p>
                        <p class="font-semibold text-gray-900"><?= e($i['t_solicitado']) ?></p>
                    </div>
                </div>
                <div class="text-sm text-gray-600 md:text-right">
                    <p><?= $vista === 'enviadas' ? 'Para' : 'De' ?> <span class="font-medium text-gray-900"><?= e($i['otro_nombre']) ?></span></p>
                    <p><?= e(date('d/m/Y H:i', strtotime($i['fecha']))) ?></p>
                    <p class="mt-1"><span class="estado estado-<?= e($i['estado']) ?>"><?= e($nombresEstado[$i['estado']] ?? $i['estado']) ?></span></p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2 mt-4">
                <a href="chat.php?usuario_id_destinatario=<?= (int)$i['otro_id'] ?>" class="btn btn-secundario">Abrir chat</a>
                <?php if ($i['estado'] === 'pendiente' && $vista === 'recibidas'): ?>
                    <form method="post" data-confirmar="¿Aceptar el trueque? Ambos artículos dejarán de estar disponibles.">
                        <?= csrf_campo() ?><input type="hidden" name="intercambio_id" value="<?= (int)$i['id'] ?>">
                        <button type="submit" name="accion" value="aceptar" class="btn btn-primario">Aceptar</button>
                    </form>
                    <form method="post">
                        <?= csrf_campo() ?><input type="hidden" name="intercambio_id" value="<?= (int)$i['id'] ?>">
                        <button type="submit" name="accion" value="rechazar" class="btn btn-peligro">Rechazar</button>
                    </form>
                <?php elseif ($i['estado'] === 'pendiente' && $vista === 'enviadas'): ?>
                    <form method="post" data-confirmar="¿Cancelar tu propuesta?">
                        <?= csrf_campo() ?><input type="hidden" name="intercambio_id" value="<?= (int)$i['id'] ?>">
                        <button type="submit" name="accion" value="cancelar" class="btn btn-peligro">Cancelar propuesta</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
