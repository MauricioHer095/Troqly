<?php
/**
 * Troqly - API JSON del chat (RF09, RF14, RF15, RF16, RF17).
 * Todas las acciones que cambian datos van por POST con la cabecera X-CSRF-Token.
 */
define('TROQLY_API', true);
require __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$u = requerir_login();
$yo = $u['id'];
$accion = is_string($_GET['action'] ?? null) ? $_GET['action'] : (is_string($_POST['action'] ?? null) ? $_POST['action'] : '');

const MAX_MENSAJE = 500;
const MENSAJES_POR_PAGINA = 50;
const SEGUNDOS_ESCRIBIENDO = 3;

$acciones_post = ['enviar_mensaje', 'escribiendo'];
if (in_array($accion, $acciones_post, true)) {
    if (!es_post()) {
        json_respuesta(['error' => 'Método no permitido.'], 405);
    }
    csrf_verificar();
}

/** Devuelve el usuario activo con ese id (solo id y nombre) o null. */
function contacto_valido(PDO $pdo, int $id, int $yo): ?array
{
    if ($id <= 0 || $id === $yo) {
        return null;
    }
    $s = $pdo->prepare('SELECT id, nombre FROM usuarios WHERE id = ? AND activo = 1');
    $s->execute([$id]);
    $f = $s->fetch();
    return $f ? ['id' => (int)$f['id'], 'nombre' => $f['nombre']] : null;
}

function formatear_mensaje(array $m, int $yo): array
{
    $t = strtotime($m['fecha_envio']);
    return [
        'id'             => (int)$m['id'],
        'mio'            => (int)$m['usuario_id_remitente'] === $yo,
        'tipo'           => $m['tipo'],
        'contenido'      => $m['contenido'],
        'imagen_url'     => $m['imagen_url'],
        'intercambio_id' => $m['intercambio_id'] !== null ? (int)$m['intercambio_id'] : null,
        'hora'           => date('H:i', $t),
        'fecha'          => date('d/m/Y', $t),
        'hoy'            => date('Y-m-d', $t) === date('Y-m-d'),
        'leido'          => (int)$m['leido'] === 1,
    ];
}

function vista_previa(array $m): string
{
    if ($m['tipo'] === 'imagen') {
        return '📷 Foto';
    }
    // El contenido está escapado: se decodifica para recortar sin partir una entidad y se vuelve a escapar.
    return escapar_mensaje(recortar(preg_replace('/\s+/', ' ', desescapar_mensaje($m['contenido'])), 40));
}

switch ($accion) {
    // ------------------------------------------------------------ Lista de conversaciones
    case 'obtener_contactos':
        $s = $pdo->prepare(
            'SELECT otro_id, MAX(id) AS ultimo_id FROM (
                SELECT CASE WHEN usuario_id_remitente = ? THEN usuario_id_destinatario ELSE usuario_id_remitente END AS otro_id, id
                FROM mensajes_chat WHERE usuario_id_remitente = ? OR usuario_id_destinatario = ?
             ) t GROUP BY otro_id ORDER BY ultimo_id DESC LIMIT 100'
        );
        $s->execute([$yo, $yo, $yo]);
        $filas = $s->fetchAll();
        if (!$filas) {
            json_respuesta(['success' => true, 'contactos' => []]);
        }
        $ids = array_map(fn($f) => (int)$f['otro_id'], $filas);
        $ultimos = array_map(fn($f) => (int)$f['ultimo_id'], $filas);
        $marcas = implode(',', array_fill(0, count($ids), '?'));

        $s = $pdo->prepare("SELECT id, nombre, activo FROM usuarios WHERE id IN ($marcas)");
        $s->execute($ids);
        $usuarios = [];
        foreach ($s->fetchAll() as $f) {
            $usuarios[(int)$f['id']] = $f;
        }
        $s = $pdo->prepare('SELECT id, tipo, contenido, fecha_envio FROM mensajes_chat WHERE id IN (' . implode(',', array_fill(0, count($ultimos), '?')) . ')');
        $s->execute($ultimos);
        $mensajes = [];
        foreach ($s->fetchAll() as $f) {
            $mensajes[(int)$f['id']] = $f;
        }
        $s = $pdo->prepare("SELECT usuario_id_remitente AS id, COUNT(*) AS n FROM mensajes_chat WHERE usuario_id_destinatario = ? AND leido = 0 AND usuario_id_remitente IN ($marcas) GROUP BY usuario_id_remitente");
        $s->execute(array_merge([$yo], $ids));
        $sinLeer = [];
        foreach ($s->fetchAll() as $f) {
            $sinLeer[(int)$f['id']] = (int)$f['n'];
        }

        $contactos = [];
        foreach ($filas as $f) {
            $id = (int)$f['otro_id'];
            if (!isset($usuarios[$id])) {
                continue;
            }
            $m = $mensajes[(int)$f['ultimo_id']] ?? null;
            $contactos[] = [
                'id'                => $id,
                'nombre'            => $usuarios[$id]['nombre'],
                'activo'            => (int)$usuarios[$id]['activo'] === 1,
                'ultimo_mensaje'    => $m ? vista_previa($m) : '',
                'ultima_hora'       => $m ? (date('Y-m-d', strtotime($m['fecha_envio'])) === date('Y-m-d') ? date('H:i', strtotime($m['fecha_envio'])) : date('d/m', strtotime($m['fecha_envio']))) : '',
                'mensajes_sin_leer' => $sinLeer[$id] ?? 0,
            ];
        }
        json_respuesta(['success' => true, 'contactos' => $contactos]);

    // ------------------------------------------------------------ Datos básicos de un contacto
    case 'usuario':
        $c = contacto_valido($pdo, entero($_GET['id'] ?? 0), $yo);
        if (!$c) {
            json_respuesta(['error' => 'Usuario no encontrado.'], 404);
        }
        json_respuesta(['success' => true, 'usuario' => $c]);

    // ------------------------------------------------------------ Mensajes de una conversación
    case 'obtener_mensajes':
        $con = entero($_GET['usuario_id_destinatario'] ?? 0);
        $c = contacto_valido($pdo, $con, $yo);
        if (!$c) {
            // También se permite leer el historial de un usuario suspendido.
            $s = $pdo->prepare('SELECT id, nombre FROM usuarios WHERE id = ? AND id <> ?');
            $s->execute([$con, $yo]);
            if (!$s->fetch()) {
                json_respuesta(['error' => 'Conversación no válida.'], 404);
            }
        }
        $desde = entero($_GET['desde_id'] ?? 0);
        $antes = entero($_GET['antes_id'] ?? 0);
        $base = 'SELECT * FROM mensajes_chat WHERE ((usuario_id_remitente = ? AND usuario_id_destinatario = ?) OR (usuario_id_remitente = ? AND usuario_id_destinatario = ?))';
        $params = [$yo, $con, $con, $yo];
        $hayMas = false;
        if ($desde > 0) {
            // Polling: solo lo nuevo, en orden.
            $s = $pdo->prepare("$base AND id > ? ORDER BY id ASC LIMIT 200");
            $s->execute(array_merge($params, [$desde]));
            $lista = $s->fetchAll();
        } else {
            // Carga inicial (los 50 más recientes) o mensajes anteriores a antes_id.
            $extra = $antes > 0 ? ' AND id < ?' : '';
            $s = $pdo->prepare("$base$extra ORDER BY id DESC LIMIT ?");
            $valores = array_merge($params, $antes > 0 ? [$antes] : [], [MENSAJES_POR_PAGINA + 1]);
            foreach ($valores as $n => $valor) {
                $s->bindValue($n + 1, (int)$valor, PDO::PARAM_INT);
            }
            $s->execute();
            $lista = $s->fetchAll();
            $hayMas = count($lista) > MENSAJES_POR_PAGINA;
            $lista = array_reverse(array_slice($lista, 0, MENSAJES_POR_PAGINA));
        }
        $pdo->prepare('UPDATE mensajes_chat SET leido = 1 WHERE usuario_id_destinatario = ? AND usuario_id_remitente = ? AND leido = 0')->execute([$yo, $con]);

        $e = $pdo->prepare('SELECT COUNT(*) FROM escribiendo WHERE usuario_id = ? AND destinatario_id = ? AND ultima_tecla >= ?');
        $e->execute([$con, $yo, ahora(-SEGUNDOS_ESCRIBIENDO)]);

        json_respuesta([
            'success'     => true,
            'mensajes'    => array_map(fn($m) => formatear_mensaje($m, $yo), $lista),
            'hay_mas'     => $hayMas,
            'escribiendo' => (int)$e->fetchColumn() > 0,
            'contacto'    => $c,
            'en_revision' => array_map(fn($a) => ['id' => (int)$a['id'], 'titulo' => $a['titulo']], articulos_en_revision_entre($yo, $con)),
        ]);

    // ------------------------------------------------------------ Enviar mensaje (texto o foto)
    case 'enviar_mensaje':
        $c = contacto_valido($pdo, entero($_POST['usuario_id_destinatario'] ?? 0), $yo);
        if (!$c) {
            json_respuesta(['error' => 'No puedes enviar mensajes a este usuario.'], 400);
        }
        $tipo = ($_POST['tipo'] ?? 'texto') === 'imagen' ? 'imagen' : 'texto';
        $contenido = texto_post('contenido');
        $imagen = null;
        if ($tipo === 'texto') {
            if ($contenido === '') {
                json_respuesta(['error' => 'El mensaje no puede estar vacío.'], 400);
            }
            if (longitud($contenido) > MAX_MENSAJE) {
                json_respuesta(['error' => 'El mensaje no puede pasar de ' . MAX_MENSAJE . ' caracteres.'], 400);
            }
            // El límite se mide sobre el texto original; después se escapa ANTES de guardarlo.
            $contenido = escapar_mensaje($contenido);
        } else {
            $imagen = texto_post('imagen_url');
            if (!url_cloudinary_valida($imagen)) {
                registrar_evento('entrada_rechazada', ['campo' => 'imagen_chat'], $yo);
                json_respuesta(['error' => 'Solo se pueden enviar fotos JPG o PNG subidas con el botón de foto.'], 400);
            }
            $contenido = escapar_mensaje(recortar($contenido, MAX_MENSAJE));
        }
        $clave = 'chat:' . $yo;
        if (limite_alcanzado($clave, 20, 60)) {
            json_respuesta(['error' => 'Estás enviando mensajes muy rápido. Espera unos segundos.'], 429);
        }
        limite_registrar($clave);
        $pdo->prepare(
            'INSERT INTO mensajes_chat (usuario_id_remitente, usuario_id_destinatario, tipo, contenido, imagen_url, fecha_envio, leido) VALUES (?, ?, ?, ?, ?, ?, 0)'
        )->execute([$yo, $c['id'], $tipo, $contenido, $imagen, ahora()]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare('DELETE FROM escribiendo WHERE usuario_id = ? AND destinatario_id = ?')->execute([$yo, $c['id']]);
        $s = $pdo->prepare('SELECT * FROM mensajes_chat WHERE id = ?');
        $s->execute([$id]);
        json_respuesta(['success' => true, 'mensaje' => formatear_mensaje($s->fetch(), $yo)]);

    // ------------------------------------------------------------ Indicador "escribiendo…"
    case 'escribiendo':
        $c = contacto_valido($pdo, entero($_POST['usuario_id_destinatario'] ?? 0), $yo);
        if (!$c) {
            json_respuesta(['error' => 'Usuario no válido.'], 400);
        }
        $pdo->prepare('DELETE FROM escribiendo WHERE usuario_id = ? AND destinatario_id = ?')->execute([$yo, $c['id']]);
        if (($_POST['estado'] ?? '1') === '1') {
            $pdo->prepare('INSERT INTO escribiendo (usuario_id, destinatario_id, ultima_tecla) VALUES (?, ?, ?)')->execute([$yo, $c['id'], ahora()]);
        }
        json_respuesta(['success' => true]);

    // ------------------------------------------------------------ Buscar usuarios (solo por nombre)
    case 'buscar_usuarios':
        $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
        if (longitud($q) < 2) {
            json_respuesta(['success' => true, 'usuarios' => []]);
        }
        $patron = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], recortar($q, 60)) . '%';
        $s = $pdo->prepare("SELECT id, nombre FROM usuarios WHERE id <> ? AND activo = 1 AND nombre LIKE ? ESCAPE '!' ORDER BY nombre LIMIT 20");
        $s->execute([$yo, $patron]);
        $lista = array_map(fn($f) => ['id' => (int)$f['id'], 'nombre' => $f['nombre']], $s->fetchAll());
        json_respuesta(['success' => true, 'usuarios' => $lista]);

    // ------------------------------------------------------------ Estado global (contadores y avisos del navegador)
    case 'estado':
        $c = contadores_nav($yo);
        $s = $pdo->prepare('SELECT MAX(id) FROM mensajes_chat WHERE usuario_id_destinatario = ?');
        $s->execute([$yo]);
        $ultimo = (int)$s->fetchColumn();
        $desde = entero($_GET['desde'] ?? 0);
        $conBase = ($_GET['base'] ?? '') === '1';
        $nuevos = [];
        if ($conBase && $ultimo > $desde) {
            $s = $pdo->prepare(
                'SELECT m.id, m.tipo, m.contenido, m.usuario_id_remitente, u.nombre FROM mensajes_chat m JOIN usuarios u ON u.id = m.usuario_id_remitente
                 WHERE m.usuario_id_destinatario = ? AND m.id > ? ORDER BY m.id ASC LIMIT 5'
            );
            $s->execute([$yo, $desde]);
            foreach ($s->fetchAll() as $m) {
                $nuevos[] = ['id' => (int)$m['id'], 'remitente_id' => (int)$m['usuario_id_remitente'], 'remitente' => $m['nombre'], 'texto' => vista_previa($m)];
            }
        }
        json_respuesta([
            'success'    => true,
            'sin_leer'   => $c['mensajes'],
            'propuestas' => $c['propuestas'],
            'aprobaciones' => $c['aprobaciones'],
            'avisos'     => (int)$u['notificaciones'] === 1,
            'ultimo_id'  => $ultimo,
            'nuevos'     => $nuevos,
        ]);

    default:
        json_respuesta(['error' => 'Acción no válida.'], 400);
}
