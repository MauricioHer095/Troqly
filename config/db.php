<?php
/**
 * Troqly - conexión a la base de datos (PDO).
 * Las credenciales se leen de config/.env; nunca se escriben aquí.
 */
require_once __DIR__ . '/config.php';

function conexion_bd(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $opciones = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if (cfg('DB_DRIVER', 'mysql') === 'sqlite') {
        // Solo para pruebas automáticas.
        $pdo = new PDO('sqlite:' . cfg('DB_SQLITE_RUTA'), null, null, $opciones);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 3000');
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        cfg('DB_HOST', 'localhost'),
        cfg('DB_PUERTO', '3306'),
        cfg('DB_NOMBRE', 'troqly_db')
    );
    $pdo = new PDO($dsn, cfg('DB_USUARIO', 'root'), cfg('DB_PASS', ''), $opciones);
    $pdo->prepare('SET time_zone = ?')->execute([date('P')]);
    return $pdo;
}
