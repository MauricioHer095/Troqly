<?php
/**
 * Pruebas: convierte database/schema.sql (MariaDB) a SQLite, crea la BD y carga seed.sql.
 * Uso: php preparar_bd.php <ruta_v2> <ruta_db>
 */
[$_, $raiz, $rutaDb] = $argv;
@unlink($rutaDb);
$pdo = new PDO('sqlite:' . $rutaDb, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');

$sql = file_get_contents("$raiz/database/schema.sql");
preg_match_all('/CREATE TABLE (\w+) \((.*?)\n\) ENGINE[^;]*;/s', $sql, $tablas, PREG_SET_ORDER);
$conteo = 0;
foreach ($tablas as [$completo, $nombre, $cuerpo]) {
    $columnas = [];
    $indices = [];
    foreach (preg_split('/,\s*\n/', trim($cuerpo)) as $linea) {
        $l = trim(preg_replace("/COMMENT '[^']*'/", '', $linea));
        if (preg_match('/^PRIMARY KEY \((.+)\)$/', $l, $m)) {
            if (strpos($m[1], ',') !== false) {
                $columnas[] = "PRIMARY KEY ({$m[1]})";
            }
            continue;
        }
        if (preg_match('/^UNIQUE KEY (\w+) \((.+)\)$/', $l, $m)) {
            $columnas[] = "UNIQUE ({$m[2]})";
            continue;
        }
        if (preg_match('/^KEY (\w+) \((.+)\)$/', $l, $m)) {
            $indices[] = "CREATE INDEX {$m[1]} ON $nombre ({$m[2]})";
            continue;
        }
        if (preg_match('/^CONSTRAINT (\w+) FOREIGN KEY/', $l)) {
            $columnas[] = $l;
            continue;
        }
        // Columna
        $l = preg_replace("/ENUM\([^)]*\)/", 'TEXT', $l);
        if (preg_match('/^(\w+)\s+(INT|BIGINT)\s+NOT NULL AUTO_INCREMENT$/', $l, $m)) {
            $columnas[] = "{$m[1]} INTEGER PRIMARY KEY AUTOINCREMENT";
            continue;
        }
        $l = preg_replace('/\bTINYINT\(1\)|\bINT\b|\bBIGINT\b/', 'INTEGER', $l);
        $l = preg_replace('/VARCHAR\(\d+\)|CHAR\(\d+\)|TEXT|DATETIME/', 'TEXT', $l);
        $columnas[] = $l;
    }
    $pdo->exec("CREATE TABLE $nombre (\n  " . implode(",\n  ", $columnas) . "\n)");
    foreach ($indices as $i) {
        $pdo->exec($i);
    }
    $conteo++;
}
$seed = file_get_contents("$raiz/database/seed.sql");
foreach (explode(";\n", $seed) as $sentencia) {
    $s = trim(preg_replace('/^--.*$/m', '', $sentencia));
    if ($s === '' || stripos($s, 'SET NAMES') === 0 || stripos($s, 'USE ') === 0) {
        continue;
    }
    $pdo->exec($s);
}
echo "$conteo tablas; usuarios: " . $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn()
    . '; productos: ' . $pdo->query('SELECT COUNT(*) FROM productos')->fetchColumn() . "\n";
