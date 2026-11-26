<?php
/**
 * Encabezado común. Variables opcionales antes de incluirlo:
 *   $titulo (string), $activa (string), $css_extra (array), $sin_nav (bool), $clase_body (string)
 */
$u = usuario_actual();
$contadores = $u ? contadores_nav($u['id']) : ['mensajes' => 0, 'propuestas' => 0, 'aprobaciones' => 0];
$activa = $activa ?? '';
$enlace = function (string $clave, string $ruta, string $texto, string $badge = '') use ($activa, $contadores) {
    $clase = $activa === $clave ? 'text-emerald-700 font-semibold' : 'text-gray-600 hover:text-emerald-600';
    $html = '<a href="' . e(url($ruta)) . '" class="nav-enlace ' . $clase . '">' . e($texto);
    if ($badge !== '') {
        $n = $contadores[$badge];
        $html .= ' <span class="badge' . ($n > 0 ? '' : ' hidden') . '" data-badge="' . e($badge) . '">' . (int)$n . '</span>';
    }
    return $html . '</a>';
};
?><!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e(($titulo ?? 'Inicio') . ' - Troqly') ?></title>
    <link rel="icon" href="<?= e(url('assets/img/favicon.ico')) ?>" sizes="any">
    <link rel="icon" href="<?= e(url('assets/img/favicon-32.png')) ?>" type="image/png" sizes="32x32">
    <link rel="icon" href="<?= e(url('assets/img/favicon-16.png')) ?>" type="image/png" sizes="16x16">
    <link rel="apple-touch-icon" href="<?= e(url('assets/img/apple-touch-icon.png')) ?>">
    <link rel="manifest" href="<?= e(url('site.webmanifest')) ?>">
    <meta name="theme-color" content="#0b5e3c">
    <!-- Componentes primero y utilidades después, para que las utilidades (md:w-56, hidden…) puedan ajustarlos. -->
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
    <?php foreach (($css_extra ?? []) as $hoja): ?>
    <link rel="stylesheet" href="<?= e(url($hoja)) ?>">
    <?php endforeach; ?>
</head>
<body class="<?= e($clase_body ?? 'bg-gray-50') ?> min-h-screen flex flex-col"
      data-raiz="<?= e(url('')) ?>"
      data-sesion="<?= $u ? '1' : '0' ?>"
      data-usuario="<?= $u ? (int)$u['id'] : 0 ?>"
      data-avisos="<?= ($u && (int)$u['notificaciones'] === 1) ? '1' : '0' ?>">
<?php if (empty($sin_nav)): ?>
<header class="bg-white border-b border-gray-100 sticky top-0 z-50">
    <nav class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8" aria-label="Principal">
        <div class="flex justify-between items-center h-16">
            <a href="<?= e(url('index.php')) ?>" class="flex items-center gap-2" aria-label="Troqly, ir al inicio">
                <img src="<?= e(url('assets/img/logo-icono.png')) ?>" alt="" width="40" height="40" class="logo-barra">
                <span class="marca-texto">Troqly</span>
            </a>

            <div class="hidden md:flex items-center gap-6">
                <?= $enlace('inicio', 'index.php', 'Explorar') ?>
                <?php if ($u): ?>
                    <?= $enlace('publicar', 'publicar.php', 'Publicar') ?>
                    <?= $enlace('propuestas', 'propuestas.php', 'Propuestas', 'propuestas') ?>
                    <?= $enlace('chat', 'chat.php', 'Chat', 'mensajes') ?>
                    <?= $enlace('perfil', 'perfil.php', 'Mi perfil') ?>
                    <?php if ($u['rol'] === 'admin'): ?>
                        <?= $enlace('admin', 'admin/index.php', 'Administración', 'aprobaciones') ?>
                    <?php endif; ?>
                    <form method="post" action="<?= e(url('logout.php')) ?>" class="inline">
                        <?= csrf_campo() ?>
                        <button type="submit" class="text-sm text-gray-500 hover:text-red-600">Salir</button>
                    </form>
                <?php else: ?>
                    <a href="<?= e(url('login.php')) ?>" class="text-gray-700 hover:text-emerald-600">Iniciar sesión</a>
                    <a href="<?= e(url('registro.php')) ?>" class="btn btn-primario">Registrarse</a>
                <?php endif; ?>
            </div>

            <button type="button" id="menuToggle" class="md:hidden p-2 text-gray-700" aria-controls="menuMovil" aria-expanded="false" aria-label="Abrir menú">
                <svg class="icon-svg" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
        </div>

        <div id="menuMovil" class="hidden md:hidden py-4 border-t border-gray-100">
            <div class="flex flex-col gap-4">
                <?= $enlace('inicio', 'index.php', 'Explorar') ?>
                <?php if ($u): ?>
                    <?= $enlace('publicar', 'publicar.php', 'Publicar') ?>
                    <?= $enlace('propuestas', 'propuestas.php', 'Propuestas', 'propuestas') ?>
                    <?= $enlace('chat', 'chat.php', 'Chat', 'mensajes') ?>
                    <?= $enlace('perfil', 'perfil.php', 'Mi perfil') ?>
                    <?php if ($u['rol'] === 'admin'): ?>
                        <?= $enlace('admin', 'admin/index.php', 'Administración', 'aprobaciones') ?>
                    <?php endif; ?>
                    <form method="post" action="<?= e(url('logout.php')) ?>">
                        <?= csrf_campo() ?>
                        <button type="submit" class="btn btn-secundario w-full">Salir</button>
                    </form>
                <?php else: ?>
                    <a href="<?= e(url('login.php')) ?>" class="btn btn-secundario">Iniciar sesión</a>
                    <a href="<?= e(url('registro.php')) ?>" class="btn btn-primario">Registrarse</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>
</header>
<?php endif; ?>
<?php $flashes = flash_obtener(); if ($flashes): ?>
<div class="max-w-4xl w-full mx-auto px-4 mt-4 space-y-2" role="status">
    <?php foreach ($flashes as $f): ?>
        <div class="alerta alerta-<?= e($f['tipo']) ?>"><?= e($f['mensaje']) ?></div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<main class="flex-1">
