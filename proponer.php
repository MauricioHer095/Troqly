<?php
/**
 * RF10 - Proponer trueque.
 * Regla 2 (precisada en SRS v1.3): un artículo OFRECIDO solo puede estar en una propuesta
 * pendiente a la vez; un artículo SOLICITADO puede recibir varias propuestas.
 */
require __DIR__ . '/includes/bootstrap.php';

$u = requerir_login();
$idSolicitado = entero($_GET['producto'] ?? $_POST['producto'] ?? 0);

$stmt = $pdo->prepare(
    'SELECT p.id, p.titulo, p.imagen_url, p.categoria, p.usuario_id, p.disponible, p.oculto, p.estado_publicacion, u.nombre AS propietario, u.activo
     FROM productos p JOIN usuarios u ON u.id = p.usuario_id WHERE p.id = ?'
);
$stmt->execute([$idSolicitado]);
$solicitado = $stmt->fetch();

if (!$solicitado || (int)$solicitado['disponible'] !== 1 || (int)$solicitado['oculto'] === 1 || (int)$solicitado['activo'] !== 1
    || $solicitado['estado_publicacion'] !== 'aprobado') {
    flash('error', 'Ese artículo ya no está disponible para trueque.');
    redirigir('index.php');
}
if ((int)$solicitado['usuario_id'] === $u['id']) {
    flash('error', 'No puedes proponer un trueque sobre tu propio artículo.');
    redirigir('index.php');
}

/** Artículos propios que se pueden ofrecer: aprobados, disponibles, visibles y sin otra propuesta pendiente como ofrecidos. */
function mis_ofrecibles(PDO $pdo, int $usuarioId): array
{
    $s = $pdo->prepare(
        "SELECT p.id, p.titulo, p.imagen_url, p.categoria FROM productos p
         WHERE p.usuario_id = ? AND p.estado_publicacion = 'aprobado' AND p.disponible = 1 AND p.oculto = 0
           AND NOT EXISTS (SELECT 1 FROM intercambios i WHERE i.producto_ofrecido_id = p.id AND i.estado = 'pendiente')
         ORDER BY p.fecha_publicacion DESC, p.id DESC"
    );
    $s->execute([$usuarioId]);
    return $s->fetchAll();
}

$repetida = $pdo->prepare("SELECT COUNT(*) FROM intercambios WHERE proponente_id = ? AND producto_solicitado_id = ? AND estado = 'pendiente'");
$repetida->execute([$u['id'], $idSolicitado]);
$yaPropuso = (int)$repetida->fetchColumn() > 0;

$error = '';
if (es_post() && !$yaPropuso) {
    csrf_verificar();
    $idOfrecido = entero($_POST['ofrecido'] ?? 0);
    $validos = array_column(mis_ofrecibles($pdo, $u['id']), 'id');
    $validos = array_map('intval', $validos);
    if (!in_array($idOfrecido, $validos, true)) {
        $error = 'Elige uno de tus artículos disponibles que no esté ya en otra propuesta pendiente.';
    } else {
        $pdo->beginTransaction();
        $pdo->prepare(
            "INSERT INTO intercambios (producto_solicitado_id, producto_ofrecido_id, proponente_id, receptor_id, estado, fecha)
             VALUES (?, ?, ?, ?, 'pendiente', ?)"
        )->execute([$idSolicitado, $idOfrecido, $u['id'], (int)$solicitado['usuario_id'], ahora()]);
        $idIntercambio = (int)$pdo->lastInsertId();
        $t = $pdo->prepare('SELECT titulo FROM productos WHERE id = ?');
        $t->execute([$idOfrecido]);
        $tituloOfrecido = (string)$t->fetchColumn();
        mensaje_sistema(
            $u['id'], (int)$solicitado['usuario_id'], 'propuesta',
            'Te propongo cambiar mi «' . $tituloOfrecido . '» por tu «' . $solicitado['titulo'] . '». Puedes aceptarla o rechazarla en Propuestas.',
            $idIntercambio
        );
        $pdo->commit();
        flash('exito', 'Enviamos tu propuesta. Te avisaremos por el chat cuando responda.');
        redirigir('propuestas.php?vista=enviadas');
    }
}

$mios = mis_ofrecibles($pdo, $u['id']);
$titulo = 'Proponer trueque';
require __DIR__ . '/includes/header.php';
?>
<div class="max-w-3xl mx-auto py-10 px-4">
    <a href="index.php" class="enlace text-sm">← Volver a explorar</a>
    <h1 class="text-2xl font-bold text-gray-900 mt-4 mb-6">Proponer trueque</h1>

    <div class="tarjeta p-4 flex items-center gap-4 mb-6">
        <img src="<?= e($solicitado['imagen_url']) ?>" alt="<?= e($solicitado['titulo']) ?>" class="w-20 h-20 object-cover rounded-lg">
        <div>
            <p class="text-sm text-gray-500">Quieres</p>
            <p class="font-semibold text-gray-900"><?= e($solicitado['titulo']) ?></p>
            <p class="text-sm text-gray-500">De <?= e($solicitado['propietario']) ?> · <?= e($solicitado['categoria']) ?></p>
        </div>
    </div>

    <?php if ($yaPropuso): ?>
        <div class="alerta alerta-info">Ya tienes una propuesta pendiente por este artículo. Puedes verla o cancelarla en <a href="propuestas.php?vista=enviadas" class="enlace">Propuestas enviadas</a>.</div>
    <?php elseif (!$mios): ?>
        <div class="alerta alerta-info">No tienes artículos disponibles para ofrecer (o están en revisión o ya en otras propuestas pendientes). <a href="publicar.php" class="enlace">Publica un artículo</a> para proponer el trueque.</div>
    <?php else: ?>
        <?php if ($error): ?><div class="alerta alerta-error mb-4" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="space-y-4">
            <?= csrf_campo() ?>
            <input type="hidden" name="producto" value="<?= (int)$solicitado['id'] ?>">
            <fieldset>
                <legend class="font-medium text-gray-900 mb-3">¿Qué ofreces a cambio?</legend>
                <div class="grid sm:grid-cols-2 gap-3">
                    <?php foreach ($mios as $i => $m): ?>
                    <label class="opcion-articulo tarjeta p-3 flex items-center gap-3">
                        <input type="radio" name="ofrecido" value="<?= (int)$m['id'] ?>" required <?= $i === 0 ? 'checked' : '' ?>>
                        <img src="<?= e($m['imagen_url']) ?>" alt="" class="w-14 h-14 object-cover rounded-lg">
                        <span><span class="font-medium text-gray-900 block"><?= e($m['titulo']) ?></span><span class="text-xs text-gray-500"><?= e($m['categoria']) ?></span></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <p class="ayuda">Si te la aceptan, ambos artículos dejan de estar disponibles y acuerdan la entrega por el chat. Troqly no garantiza la entrega física.</p>
            <button type="submit" class="btn btn-primario">Enviar propuesta</button>
        </form>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
