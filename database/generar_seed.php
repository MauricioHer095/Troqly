<?php
/**
 * Genera database/seed.sql con datos de prueba FICTICIOS (dominio .test reservado).
 * Uso: php database/generar_seed.php > database/seed.sql
 * Contraseña de todas las cuentas: Troqly2026
 */
$hash = password_hash('Troqly2026', PASSWORD_BCRYPT);
$usuarios = [
    ['Administración Troqly', 'admin@troqly.test', '4420000000', 'admin'],
    ['Ana López', 'ana@troqly.test', '4420000001', 'usuario'],
    ['Beto Ramírez', 'beto@troqly.test', '4420000002', 'usuario'],
    ['Carla Méndez', 'carla@troqly.test', '4420000003', 'usuario'],
    ['Diego Torres', 'diego@troqly.test', '4420000004', 'usuario'],
    ['Elena Ruiz', 'elena@troqly.test', '4420000005', 'usuario'],
    ['Fernando Gil', 'fernando@troqly.test', '4420000006', 'usuario'],
    ['Gaby Sánchez', 'gaby@troqly.test', '4420000007', 'usuario'],
    ['Hugo Castro', 'hugo@troqly.test', '4420000008', 'usuario'],
    ['Iris Navarro', 'iris@troqly.test', '4420000009', 'usuario'],
    ['Jorge Vega', 'jorge@troqly.test', '4420000010', 'usuario'],
];
$productos = [
    [2, 'Libro de Cálculo de Stewart', 'Séptima edición, con algunas notas a lápiz.', 'libro', 'Libros'],
    [2, 'Taza de cerámica artesanal', 'Hecha en Dolores Hidalgo, sin despostilladuras.', 'taza', 'Hogar'],
    [3, 'Audífonos inalámbricos', 'Funcionan bien, batería de unas 6 horas.', 'audifonos', 'Electrónica'],
    [3, 'Balón de fútbol número 5', 'Poco uso.', 'balon', 'Otros'],
    [4, 'Taladro percutor 600 W', 'Incluye estuche y brocas.', 'taladro', 'Herramientas'],
    [4, 'Lámpara de escritorio', 'Luz cálida, foco LED incluido.', 'lampara', 'Hogar'],
    [5, 'Teclado mecánico', 'Switches azules, le falta una tecla de función.', 'teclado', 'Electrónica'],
    [5, 'Planta suculenta en maceta', 'Echeveria de 15 cm.', 'planta', 'Hogar'],
    [6, 'Novela "Cien años de soledad"', 'Edición de bolsillo.', 'libro', 'Libros'],
    [7, 'Juego de desarmadores', '12 piezas, punta imantada.', 'taladro', 'Herramientas'],
    [8, 'Bocina portátil', 'Bluetooth, resistente a salpicaduras.', 'audifonos', 'Electrónica'],
    [9, 'Lámpara de pie', 'Altura 1.5 m.', 'lampara', 'Hogar'],
    [10, 'Libro de Física Universitaria', 'Sears-Zemansky, volumen 1.', 'libro', 'Libros'],
    [11, 'Teclado y mouse inalámbricos', 'Combo, usa pilas AA.', 'teclado', 'Electrónica'],
    [11, 'Balón de básquetbol', 'Tamaño oficial.', 'balon', 'Otros'],
];
$q = fn($s) => "'" . str_replace(["\\", "'"], ["\\\\", "''"], $s) . "'";

echo "-- Troqly v3 · Datos de prueba ficticios (generado por database/generar_seed.php)\n";
echo "-- Contraseña de todas las cuentas: Troqly2026 · Administrador: admin@troqly.test\n";
echo "SET NAMES utf8mb4;\nUSE troqly_db;\n\n";
foreach ($usuarios as $i => [$n, $e, $t, $r]) {
    $fecha = date('Y-m-d H:i:s', strtotime('2026-11-01 09:00:00') + $i * 3600);
    printf("INSERT INTO usuarios (id, nombre, email, telefono, password, rol, activo, fecha_registro, terminos_aceptados, notificaciones) VALUES (%d, %s, %s, %s, %s, %s, 1, %s, %s, 1);\n",
        $i + 1, $q($n), $q($e), $q($t), $q($hash), $q($r), $q($fecha), $q($fecha));
}
echo "\n";
foreach ($productos as $i => [$uid, $titulo, $desc, $img, $cat]) {
    $fecha = date('Y-m-d H:i:s', strtotime('2026-11-02 10:00:00') + $i * 1800);
    $aprobacion = date('Y-m-d H:i:s', strtotime($fecha) + 600);
    printf("INSERT INTO productos (id, usuario_id, titulo, descripcion, imagen_url, categoria, disponible, oculto, estado_publicacion, aprobado_por_id, aprobado_por_nombre, fecha_aprobacion, fecha_publicacion) VALUES (%d, %d, %s, %s, %s, %s, 1, 0, 'aprobado', 1, %s, %s, %s);\n",
        $i + 1, $uid, $q($titulo), $q($desc), $q("assets/img/demo/$img.svg"), $q($cat), $q('Administración Troqly'), $q($aprobacion), $q($fecha));
}
