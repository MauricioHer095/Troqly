<?php
/** RF03 - Publicar artículo · RF04 - Editar publicación propia. */
require __DIR__ . '/includes/bootstrap.php';

$u = requerir_login();
$producto = null;
$errores = [];

$idEditar = entero($_GET['id'] ?? $_POST['product_id'] ?? 0);
if ($idEditar > 0) {
    $stmt = $pdo->prepare('SELECT * FROM productos WHERE id = ?');
    $stmt->execute([$idEditar]);
    $producto = $stmt->fetch();
    if (!$producto || (int)$producto['usuario_id'] !== $u['id']) {
        if ($producto) {
            registrar_evento('edicion_ajena_denegada', ['producto' => $idEditar], $u['id']);
        }
        flash('error', 'Solo puedes editar tus propias publicaciones.');
        redirigir('index.php');
    }
}
$esEdicion = $producto !== null;
$valores = [
    'titulo'      => $producto['titulo'] ?? '',
    'descripcion' => $producto['descripcion'] ?? '',
    'categoria'   => $producto['categoria'] ?? '',
    'imagen_url'  => $producto['imagen_url'] ?? '',
];

if (es_post()) {
    csrf_verificar();
    $valores = [
        'titulo'      => texto_post('titulo'),
        'descripcion' => texto_post('descripcion'),
        'categoria'   => texto_post('categoria'),
        'imagen_url'  => texto_post('imagen_url'),
    ];
    if (longitud($valores['titulo']) < 3 || longitud($valores['titulo']) > 150) {
        $errores['titulo'] = 'El título debe tener entre 3 y 150 caracteres.';
    }
    if (longitud($valores['descripcion']) > 1000) {
        $errores['descripcion'] = 'La descripción no puede pasar de 1000 caracteres.';
    }
    if (!in_array($valores['categoria'], CATEGORIAS, true)) {
        $errores['categoria'] = 'Elige una categoría de la lista.';
    }
    $fotoSinCambio = $esEdicion && $valores['imagen_url'] === $producto['imagen_url'];
    if ($valores['imagen_url'] === '') {
        $errores['imagen_url'] = 'La foto es obligatoria.';
    } elseif (!$fotoSinCambio && !url_cloudinary_valida($valores['imagen_url'])) {
        $errores['imagen_url'] = 'La foto debe subirse con el botón "Subir foto" (JPG o PNG).';
        registrar_evento('entrada_rechazada', ['campo' => 'imagen_url'], $u['id']);
    }

    if (!$errores) {
        if ($esEdicion) {
            $cambio = $valores['titulo'] !== $producto['titulo'] || $valores['descripcion'] !== (string)$producto['descripcion']
                || $valores['imagen_url'] !== $producto['imagen_url'] || $valores['categoria'] !== $producto['categoria'];
            if (!$cambio) {
                flash('info', 'No hiciste cambios en tu publicación.');
                redirigir('perfil.php');
            }
            // Toda edición vuelve a revisión: deja de mostrarse hasta que un administrador la apruebe otra vez.
            $pdo->prepare(
                "UPDATE productos SET titulo = ?, descripcion = ?, imagen_url = ?, categoria = ?, estado_publicacion = 'pendiente',
                        aprobado_por_id = NULL, aprobado_por_nombre = NULL, fecha_aprobacion = NULL,
                        rechazado_por_id = NULL, fecha_rechazo = NULL, motivo_rechazo = NULL
                 WHERE id = ? AND usuario_id = ?"
            )->execute([$valores['titulo'], $valores['descripcion'], $valores['imagen_url'], $valores['categoria'], $producto['id'], $u['id']]);
            registrar_evento('publicacion_editada', ['producto' => (int)$producto['id']], $u['id']);
            flash('exito', 'Guardamos los cambios. Tu publicación volvió a revisión y se mostrará cuando un administrador la apruebe.');
        } else {
            $pdo->prepare("INSERT INTO productos (usuario_id, titulo, descripcion, imagen_url, categoria, disponible, oculto, estado_publicacion, fecha_publicacion) VALUES (?, ?, ?, ?, ?, 1, 0, 'pendiente', ?)")
                ->execute([$u['id'], $valores['titulo'], $valores['descripcion'], $valores['imagen_url'], $valores['categoria'], ahora()]);
            flash('exito', 'Recibimos tu artículo. Está en revisión y aparecerá en los artículos disponibles cuando un administrador lo apruebe.');
        }
        redirigir('perfil.php');
    }
}

$titulo = $esEdicion ? 'Editar publicación' : 'Publicar artículo';
$activa = 'publicar';
$js_extra = ['https://upload-widget.cloudinary.com/global/all.js', 'assets/js/publicar.js'];
require __DIR__ . '/includes/header.php';
$error = fn(string $c) => isset($errores[$c]) ? '<p class="error-campo">' . e($errores[$c]) . '</p>' : '';
?>
<div class="max-w-2xl mx-auto py-10 px-4">
    <div class="tarjeta p-8">
        <h1 class="text-2xl font-bold text-gray-900 mb-2"><?= $esEdicion ? 'Editar publicación' : '¿Qué quieres intercambiar hoy?' ?></h1>
        <p class="text-sm text-gray-500 mb-6">Los campos marcados con * son obligatorios. Cada publicación nueva o editada pasa por revisión de un administrador antes de mostrarse. No publiques artículos ilícitos, peligrosos o restringidos por la ley.</p>

        <form id="formPublicar" method="post" class="space-y-6" novalidate>
            <?= csrf_campo() ?>
            <?php if ($esEdicion): ?><input type="hidden" name="product_id" value="<?= (int)$producto['id'] ?>"><?php endif; ?>
            <div>
                <label for="titulo" class="etiqueta">Título del artículo *</label>
                <input id="titulo" type="text" name="titulo" required minlength="3" maxlength="150" class="campo" value="<?= e($valores['titulo']) ?>">
                <?= $error('titulo') ?>
            </div>
            <div>
                <label for="categoria" class="etiqueta">Categoría *</label>
                <select id="categoria" name="categoria" required class="campo">
                    <option value="">Elige una categoría</option>
                    <?php foreach (CATEGORIAS as $c): ?>
                        <option value="<?= e($c) ?>" <?= $valores['categoria'] === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                    <?php endforeach; ?>
                </select>
                <?= $error('categoria') ?>
            </div>
            <div>
                <label for="descripcion" class="etiqueta">Descripción</label>
                <textarea id="descripcion" name="descripcion" rows="4" maxlength="1000" class="campo"><?= e($valores['descripcion']) ?></textarea>
                <?= $error('descripcion') ?>
            </div>

            <input type="hidden" name="imagen_url" id="imagen_url" value="<?= e($valores['imagen_url']) ?>">
            <div class="border-2 border-dashed border-gray-300 rounded-lg p-6 text-center" id="upload_area">
                <button type="button" id="upload_widget" class="btn btn-secundario"
                        data-cloud="<?= e(cfg('CLOUDINARY_CLOUD')) ?>" data-preset="<?= e(cfg('CLOUDINARY_PRESET')) ?>">
                    <?= $valores['imagen_url'] ? 'Cambiar foto' : 'Subir foto' ?> *
                </button>
                <p class="ayuda mt-2">Una foto JPG o PNG de máximo 5 MB.</p>
                <p class="error-campo hidden" id="error_foto">La foto es obligatoria.</p>
                <?= $error('imagen_url') ?>
                <div id="preview" class="mt-4 <?= $valores['imagen_url'] ? '' : 'hidden' ?>">
                    <img id="img_preview" class="h-32 mx-auto rounded-lg shadow-sm" alt="Vista previa de la foto" src="<?= e($valores['imagen_url']) ?>">
                </div>
            </div>

            <button type="submit" class="btn btn-primario w-full"><?= $esEdicion ? 'Guardar cambios' : 'Publicar artículo' ?></button>
        </form>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
