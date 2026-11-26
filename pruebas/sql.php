<?php
// Pruebas: ejecuta SQL sobre la BD de prueba y devuelve JSON.
$pdo = new PDO('sqlite:' . $argv[1], null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('PRAGMA busy_timeout = 3000');
$s = $pdo->prepare($argv[2]);
$s->execute(array_slice($argv, 3));
echo json_encode(stripos(ltrim($argv[2]), 'SELECT') === 0 ? $s->fetchAll() : ['filas' => $s->rowCount()]);
