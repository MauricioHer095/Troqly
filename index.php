<?php
/** RF06 - Listado de artículos · RF07 - Búsqueda y filtro por categoría. */
require __DIR__ . '/includes/bootstrap.php';

const POR_PAGINA = 12;
$u = usuario_actual();

$q = is_string($_GET['q'] ?? null) ? recortar(trim($_GET['q']), 100) : '';
$categoria = is_string($_GET['categoria'] ?? null) ? $_GET['categoria'] : '';
if (!in_array($categoria, CATEGORIAS, true)) {
    $categoria = '';
}
$pagina = max(1, entero($_GET['pagina'] ?? 1));

$where = ['p.estado_publicacion = ?', 'p.disponible = 1', 'p.oculto = 0', 'u.activo = 1'];
$params = ['aprobado'];
if ($q !== '') {
    $patron = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $where[] = "(p.titulo LIKE ? ESCAPE '!' OR p.descripcion LIKE ? ESCAPE '!')";
    $params[] = $patron;
    $params[] = $patron;
}
if ($categoria !== '') {
    $where[] = 'p.categoria = ?';
    $params[] = $categoria;
}
$sqlWhere = implode(' AND ', $where);

$stmt = $pdo->prepare("SELECT COUNT(*) FROM productos p JOIN usuarios u ON u.id = p.usuario_id WHERE $sqlWhere");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();
$paginas = max(1, (int)ceil($total / POR_PAGINA));
$pagina = min($pagina, $paginas);
$offset = ($pagina - 1) * POR_PAGINA;

$stmt = $pdo->prepare(
    "SELECT p.id, p.titulo, p.descripcion, p.imagen_url, p.categoria, p.fecha_publicacion, p.usuario_id, u.nombre AS propietario
     FROM productos p JOIN usuarios u ON u.id = p.usuario_id
     WHERE $sqlWhere
     ORDER BY p.fecha_publicacion DESC, p.id DESC
     LIMIT ? OFFSET ?"
);
$i = 1;
foreach ($params as $valor) {
    $stmt->bindValue($i++, $valor, PDO::PARAM_STR);
}
$stmt->bindValue($i++, POR_PAGINA, PDO::PARAM_INT);
$stmt->bindValue($i, $offset, PDO::PARAM_INT);
$stmt->execute();
$productos = $stmt->fetchAll();

$filtrando = $q !== '' || $categoria !== '';
$enlacePagina = function (int $n) use ($q, $categoria) {
    return 'index.php?' . http_build_query(array_filter(['q' => $q, 'categoria' => $categoria, 'pagina' => $n > 1 ? $n : null])) . '#articulos';
};

$titulo = 'Explorar artículos';
$activa = 'inicio';
$clase_body = 'bg-white';
require __DIR__ . '/includes/header.php';
?>
<?php if (!$filtrando && $pagina === 1): ?>
<section class="bg-gradient-to-b from-emerald-50 to-white py-12 md:py-16">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid md:grid-cols-2 gap-10 items-center">
        <div class="space-y-5">
            <img src="assets/img/logo-troqly.png" alt="Troqly · Intercambia, negocia y conecta" width="200" height="224" class="logo-portada">
            <span class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-100 rounded-full text-emerald-700 text-sm">Economía circular</span>
            <h1 class="text-4xl md:text-5xl font-bold text-gray-900 leading-tight">
                Intercambia sin dinero. <span class="text-emerald-600">Cambia lo que tienes</span> por lo que necesitas.
            </h1>
            <p class="text-lg text-gray-600 leading-relaxed">Publica lo que ya no usas, encuentra lo que te interesa, platica con el dueño por el chat y acuerden el trueque. Sin dinero de por medio.</p>
            <?php if (!$u): ?>
            <div class="flex flex-col sm:flex-row gap-4 pt-2">
                <a href="registro.php" class="btn btn-primario">Crear mi cuenta</a>
                <a href="#como-funciona" class="btn btn-secundario">Cómo funciona</a>
            </div>
            <?php else: ?>
            <div class="flex flex-col sm:flex-row gap-4 pt-2">
                <a href="publicar.php" class="btn btn-primario">Publicar un artículo</a>
                <a href="propuestas.php" class="btn btn-secundario">Ver mis propuestas</a>
            </div>
            <?php endif; ?>
        </div>
        <div id="como-funciona" class="grid grid-cols-2 gap-4">
            <?php foreach ([
                ['1', 'Publica', 'Sube una foto y describe tu artículo.'],
                ['2', 'Busca', 'Filtra por texto o categoría.'],
                ['3', 'Negocia', 'Platica con el dueño por el chat de Troqly.'],
                ['4', 'Acuerda', 'Propón el trueque; la entrega la acuerdan ustedes.'],
            ] as [$n, $t, $d]): ?>
            <div class="tarjeta p-5">
                <div class="text-emerald-600 font-bold text-sm mb-1">PASO <?= e($n) ?></div>
                <h2 class="text-lg font-semibold text-gray-900"><?= e($t) ?></h2>
                <p class="text-sm text-gray-600"><?= e($d) ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section id="articulos" class="py-10">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <form method="get" action="index.php#articulos" class="tarjeta p-4 mb-8 flex flex-col md:flex-row gap-3" role="search">
            <label for="q" class="sr-only">Buscar</label>
            <input id="q" type="search" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Buscar por título o descripción…" class="campo flex-1">
            <label for="categoria" class="sr-only">Categoría</label>
            <select id="categoria" name="categoria" class="campo md:w-56">
                <option value="">Todas las categorías</option>
                <?php foreach (CATEGORIAS as $c): ?>
                    <option value="<?= e($c) ?>" <?= $categoria === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primario">Buscar</button>
            <?php if ($filtrando): ?><a href="index.php#articulos" class="btn btn-secundario">Limpiar</a><?php endif; ?>
        </form>

        <div class="flex justify-between items-center mb-6">
            <h2 class="text-2xl font-bold text-gray-900"><?= $filtrando ? 'Resultados' : 'Artículos recientes' ?></h2>
            <p class="text-sm text-gray-500" data-total="<?= $total ?>"><?= $total ?> artículo(s)</p>
        </div>

        <?php if (!$productos): ?>
            <div class="text-center py-12 tarjeta" data-sin-resultados>
                <p class="text-gray-600"><?= $filtrando ? 'No encontramos artículos con esa búsqueda. Prueba con otras palabras o con otra categoría.' : 'Todavía no hay artículos disponibles. ¡Sé el primero en publicar!' ?></p>
            </div>
        <?php else: ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
            <?php foreach ($productos as $p): $esMio = $u && (int)$p['usuario_id'] === $u['id']; ?>
            <article class="tarjeta overflow-hidden flex flex-col" data-producto="<?= (int)$p['id'] ?>">
                <div class="relative h-48 bg-gray-100 overflow-hidden">
                    <img src="<?= e($p['imagen_url']) ?>" alt="<?= e($p['titulo']) ?>" loading="lazy" class="w-full h-full object-cover">
                    <span class="absolute top-3 right-3 bg-white px-3 py-1 rounded-full text-xs font-medium text-gray-700"><?= e($p['categoria']) ?></span>
                </div>
                <div class="p-4 flex flex-col flex-1">
                    <h3 class="text-base font-semibold text-gray-900 mb-1"><?= e($p['titulo']) ?></h3>
                    <?php if ($p['descripcion']): ?><p class="text-sm text-gray-600 mb-2"><?= e(recortar($p['descripcion'], 90)) ?></p><?php endif; ?>
                    <div class="flex items-center justify-between text-xs text-gray-500 mb-3 mt-auto">
                        <span>Por <span class="font-medium text-gray-900"><?= e($p['propietario']) ?></span></span>
                        <span><?= e(date('d/m/Y', strtotime($p['fecha_publicacion']))) ?></span>
                    </div>
                    <?php if ($esMio): ?>
                        <a href="publicar.php?id=<?= (int)$p['id'] ?>" class="btn btn-secundario w-full">Editar publicación</a>
                    <?php elseif ($u): ?>
                        <a href="proponer.php?producto=<?= (int)$p['id'] ?>" class="btn btn-primario w-full">Proponer trueque</a>
                        <div class="flex justify-between mt-2 text-sm">
                            <a href="chat.php?usuario_id_destinatario=<?= (int)$p['usuario_id'] ?>" class="enlace">Enviar mensaje</a>
                            <a href="reportar.php?producto=<?= (int)$p['id'] ?>" class="text-gray-500 hover:text-red-600">Reportar</a>
                        </div>
                    <?php else: ?>
                        <a href="login.php?volver=<?= e(urlencode('proponer.php?producto=' . (int)$p['id'])) ?>" class="btn btn-primario w-full">Inicia sesión para proponer</a>
                    <?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
        </div>

        <?php if ($paginas > 1): ?>
        <nav class="flex justify-center items-center gap-2 mt-8" aria-label="Paginación">
            <?php if ($pagina > 1): ?><a href="<?= e($enlacePagina($pagina - 1)) ?>" class="btn btn-secundario">Anterior</a><?php endif; ?>
            <span class="text-sm text-gray-600">Página <?= $pagina ?> de <?= $paginas ?></span>
            <?php if ($pagina < $paginas): ?><a href="<?= e($enlacePagina($pagina + 1)) ?>" class="btn btn-secundario">Siguiente</a><?php endif; ?>
        </nav>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
