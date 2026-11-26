<?php
/** RF12 - Reportar una publicación. */
require __DIR__ . '/includes/bootstrap.php';

$u = requerir_login();
$id = entero($_GET['producto'] ?? $_POST['producto'] ?? 0);
$stmt = $pdo->prepare('SELECT p.id, p.titulo, p.imagen_url, p.usuario_id, u.nombre AS propietario FROM productos p JOIN usuarios u ON u.id = p.usuario_id WHERE p.id = ? AND p.oculto = 0');
$stmt->execute([$id]);
$p = $stmt->fetch();
if (!$p) {
    flash('error', 'Esa publicación no existe o ya fue retirada.');
    redirigir('index.php');
}
if ((int)$p['usuario_id'] === $u['id']) {
    flash('error', 'No puedes reportar tu propia publicación.');
    redirigir('index.php');
}

$ya = $pdo->prepare('SELECT COUNT(*) FROM reportes WHERE producto_id = ? AND reportante_id = ?');
$ya->execute([$id, $u['id']]);
$yaReportado = (int)$ya->fetchColumn() > 0;

$errores = [];
if (es_post() && !$yaReportado) {
    csrf_verificar();
    $motivo = texto_post('motivo');
    $detalle = texto_post('detalle');
    if (!in_array($motivo, MOTIVOS_REPORTE, true)) {
        $errores['motivo'] = 'Elige un motivo.';
    }
    if (longitud($detalle) > 500) {
        $errores['detalle'] = 'El detalle no puede pasar de 500 caracteres.';
    }
    if (!$errores) {
        try {
            $pdo->prepare("INSERT INTO reportes (producto_id, reportante_id, motivo, detalle, estado, fecha) VALUES (?, ?, ?, ?, 'pendiente', ?)")
                ->execute([$id, $u['id'], $motivo, $detalle !== '' ? $detalle : null, ahora()]);
            registrar_evento('reporte_creado', ['producto' => $id], $u['id']);
            flash('exito', 'Gracias. Un administrador revisará la publicación.');
            redirigir('index.php');
        } catch (PDOException $ex) {
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            $yaReportado = true;
        }
    }
}

$titulo = 'Reportar publicación';
require __DIR__ . '/includes/header.php';
?>
<div class="max-w-xl mx-auto py-10 px-4">
    <a href="index.php" class="enlace text-sm">← Volver a explorar</a>
    <div class="tarjeta p-6 mt-4">
        <h1 class="text-2xl font-bold text-gray-900 mb-4">Reportar publicación</h1>
        <div class="flex items-center gap-4 mb-6">
            <img src="<?= e($p['imagen_url']) ?>" alt="" class="w-16 h-16 object-cover rounded-lg">
            <div><p class="font-semibold text-gray-900"><?= e($p['titulo']) ?></p><p class="text-sm text-gray-500">De <?= e($p['propietario']) ?></p></div>
        </div>
        <?php if ($yaReportado): ?>
            <div class="alerta alerta-info" data-ya-reportado>Ya reportaste esta publicación. Un administrador la revisará.</div>
        <?php else: ?>
        <form method="post" class="space-y-4">
            <?= csrf_campo() ?>
            <input type="hidden" name="producto" value="<?= (int)$p['id'] ?>">
            <div>
                <label for="motivo" class="etiqueta">Motivo *</label>
                <select id="motivo" name="motivo" required class="campo">
                    <option value="">Elige un motivo</option>
                    <?php foreach (MOTIVOS_REPORTE as $m): ?><option value="<?= e($m) ?>"><?= e($m) ?></option><?php endforeach; ?>
                </select>
                <?php if (isset($errores['motivo'])): ?><p class="error-campo"><?= e($errores['motivo']) ?></p><?php endif; ?>
            </div>
            <div>
                <label for="detalle" class="etiqueta">Detalle (opcional)</label>
                <textarea id="detalle" name="detalle" rows="3" maxlength="500" class="campo"></textarea>
                <?php if (isset($errores['detalle'])): ?><p class="error-campo"><?= e($errores['detalle']) ?></p><?php endif; ?>
            </div>
            <button type="submit" class="btn btn-peligro">Enviar reporte</button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
