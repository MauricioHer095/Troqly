<?php
/** RF02 - Cierre de sesión (solo por POST con token CSRF). */
require __DIR__ . '/includes/bootstrap.php';

if (!es_post()) {
    redirigir('index.php');
}
csrf_verificar();
if (!empty($_SESSION['user_id'])) {
    registrar_evento('logout', [], (int)$_SESSION['user_id']);
}
cerrar_sesion();
session_start();
flash('info', 'Cerraste sesión.');
redirigir('index.php');
