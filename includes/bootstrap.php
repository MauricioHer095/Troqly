<?php
/**
 * Troqly - arranque común. Todas las páginas lo cargan primero.
 * Incluye: configuración, manejo de errores, sesión segura, conexión,
 * escape de salidas, CSRF, usuario actual, registro de seguridad y límites de frecuencia.
 */

require_once __DIR__ . '/../config/db.php';

define('TROQLY_RAIZ', dirname(__DIR__));
define('TROQLY_LOGS', TROQLY_RAIZ . '/logs');
const CATEGORIAS = ['Hogar', 'Electrónica', 'Libros', 'Herramientas', 'Otros'];
const MOTIVOS_REPORTE = ['Artículo prohibido o peligroso', 'Contenido ofensivo', 'Fraude o engaño', 'Spam o publicación repetida', 'Otro'];

// ---------------------------------------------------------------- Errores
ini_set('display_errors', cfg('APP_DEBUG') === '1' ? '1' : '0');
error_reporting(E_ALL);

function registrar_error(Throwable $ex): void
{
    @mkdir(TROQLY_LOGS, 0750, true);
    $linea = sprintf("[%s] %s: %s en %s:%d\n", date('Y-m-d H:i:s'), get_class($ex), $ex->getMessage(), $ex->getFile(), $ex->getLine());
    @file_put_contents(TROQLY_LOGS . '/errores.log', $linea, FILE_APPEND | LOCK_EX);
}

set_exception_handler(function (Throwable $ex) {
    registrar_error($ex);
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (defined('TROQLY_API')) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['error' => 'Ocurrió un error interno. Intenta de nuevo.']);
    } else {
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Error - Troqly</title></head>'
            . '<body style="font-family:system-ui,sans-serif;padding:2rem;text-align:center"><h1>Algo salió mal</h1>'
            . '<p>Ocurrió un error interno. Intenta de nuevo en unos minutos.</p><p><a href="index.php">Volver al inicio</a></p></body></html>';
    }
    exit;
});

// ---------------------------------------------------------------- Cabeceras de seguridad
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
}

// ---------------------------------------------------------------- Sesión segura
function es_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('troqly_sid');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => es_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && empty($_COOKIE[session_name()])) {
        // Un POST sin cookie de sesión (por ejemplo, un formulario enviado desde otro sitio)
        // no crea una sesión nueva: así no reemplaza la cookie del usuario y el CSRF lo rechaza.
        $_SESSION = [];
    } else {
        session_start();
    }
}

const SESION_INACTIVIDAD = 7200; // 2 horas
if (isset($_SESSION['ultima_actividad']) && time() - $_SESSION['ultima_actividad'] > SESION_INACTIVIDAD) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['ultima_actividad'] = time();

// Middleware de seguridad: revisa GET/POST antes de tocar la base de datos.
// Si detecta XSS o inyección SQL registra el intento en logs/security.log y detiene la petición.
require_once __DIR__ . '/seguridad_entrada.php';
inspeccionar_peticion();

$pdo = conexion_bd();

// ---------------------------------------------------------------- Utilidades
function e($texto): string
{
    return htmlspecialchars((string)$texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $ruta = ''): string
{
    return ($GLOBALS['RAIZ'] ?? '') . $ruta;
}

function ahora(int $desplazamientoSegundos = 0): string
{
    return date('Y-m-d H:i:s', time() + $desplazamientoSegundos);
}

function redirigir(string $destino): void
{
    header('Location: ' . $destino);
    exit;
}

function ip_cliente(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'desconocida';
    // Con Cloudflare Tunnel (demo pública desde XAMPP) todas las visitas llegan desde la propia
    // computadora (127.0.0.1); la IP real viene en CF-Connecting-IP. Solo se confía en ese
    // encabezado si la conexión es local, para que nadie de fuera pueda falsificar su IP.
    $real = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
    if (in_array($ip, ['127.0.0.1', '::1'], true) && $real !== '' && filter_var($real, FILTER_VALIDATE_IP)) {
        return $real;
    }
    return $ip;
}

function es_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function texto_post(string $campo): string
{
    $valor = $_POST[$campo] ?? '';
    return is_string($valor) ? trim($valor) : '';
}

function entero($valor): int
{
    return (is_scalar($valor) && preg_match('/^\d{1,10}$/', (string)$valor)) ? (int)$valor : 0;
}

function longitud(string $texto): int
{
    return mb_strlen($texto, 'UTF-8');
}

function recortar(string $texto, int $maximo): string
{
    return longitud($texto) > $maximo ? mb_substr($texto, 0, $maximo - 1, 'UTF-8') . '…' : $texto;
}

/** Destino interno seguro para redirigir después del login (evita redirecciones abiertas). */
function destino_seguro(?string $destino): string
{
    if ($destino && preg_match('#^[a-z0-9_]+\.php(\?[A-Za-z0-9_=&%-]*)?$#', $destino)) {
        return $destino;
    }
    return 'index.php';
}

// ---------------------------------------------------------------- Mensajes flash
function flash(string $tipo, string $mensaje): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

function flash_obtener(): array
{
    $mensajes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $mensajes;
}

// ---------------------------------------------------------------- CSRF
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valido(): bool
{
    $enviado = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($enviado) && $enviado !== '' && hash_equals(csrf_token(), $enviado);
}

/** Corta la petición si el token CSRF falta o no coincide. */
function csrf_verificar(): void
{
    if (csrf_valido()) {
        return;
    }
    registrar_evento('csrf_rechazado', ['ruta' => $_SERVER['SCRIPT_NAME'] ?? '']);
    http_response_code(400);
    if (defined('TROQLY_API')) {
        json_respuesta(['error' => 'La sesión expiró. Recarga la página e intenta de nuevo.'], 400);
    }
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Solicitud no válida</title></head>'
        . '<body style="font-family:system-ui,sans-serif;padding:2rem;text-align:center"><h1>Solicitud no válida</h1>'
        . '<p>La sesión expiró o el formulario no es válido. Vuelve a la página e intenta de nuevo.</p><p><a href="index.php">Volver al inicio</a></p></body></html>';
    exit;
}

// ---------------------------------------------------------------- Usuario actual
function usuario_actual(): ?array
{
    static $cargado = false, $usuario = null;
    if ($cargado) {
        return $usuario;
    }
    $cargado = true;
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = conexion_bd()->prepare('SELECT id, nombre, email, telefono, rol, activo, notificaciones, usa_2fa FROM usuarios WHERE id = ?');
    $stmt->execute([(int)$_SESSION['user_id']]);
    $fila = $stmt->fetch();
    if (!$fila || (int)$fila['activo'] !== 1) {
        // Cuenta borrada o suspendida: se cierra la sesión en la siguiente petición.
        cerrar_sesion();
        if ($fila) {
            session_start();
            flash('error', 'Tu cuenta está suspendida. Contacta al administrador.');
        }
        return null;
    }
    $fila['id'] = (int)$fila['id'];
    $usuario = $fila;
    return $usuario;
}

function es_admin(): bool
{
    $u = usuario_actual();
    return $u !== null && $u['rol'] === 'admin';
}

function requerir_login(): array
{
    $u = usuario_actual();
    if ($u === null) {
        if (defined('TROQLY_API')) {
            json_respuesta(['error' => 'Tu sesión terminó. Vuelve a iniciar sesión.'], 401);
        }
        $volver = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
        if (!empty($_SERVER['QUERY_STRING'])) {
            $volver .= '?' . $_SERVER['QUERY_STRING'];
        }
        redirigir(url('login.php?volver=' . urlencode($volver)));
    }
    return $u;
}

function requerir_admin(): array
{
    $u = requerir_login();
    if ($u['rol'] !== 'admin') {
        registrar_evento('acceso_admin_denegado', [], $u['id']);
        http_response_code(403);
        echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Acceso denegado</title></head>'
            . '<body style="font-family:system-ui,sans-serif;padding:2rem;text-align:center"><h1>Acceso denegado</h1><p>Esta sección es solo para administradores.</p>'
            . '<p><a href="' . e(url('index.php')) . '">Volver al inicio</a></p></body></html>';
        exit;
    }
    return $u;
}

function iniciar_sesion(array $usuario): void
{
    session_regenerate_id(true);
    unset($_SESSION['2fa_usuario'], $_SESSION['2fa_inicio'], $_SESSION['2fa_fallos']);
    $_SESSION['user_id'] = (int)$usuario['id'];
    $_SESSION['user_name'] = $usuario['nombre'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    registrar_evento('login_ok', [], (int)$usuario['id']);
}

function cerrar_sesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

// ---------------------------------------------------------------- Registro de seguridad (RNF10)
function registrar_evento(string $evento, array $detalle = [], ?int $usuarioId = null): void
{
    @mkdir(TROQLY_LOGS, 0750, true);
    if ($usuarioId === null && !empty($_SESSION['user_id'])) {
        $usuarioId = (int)$_SESSION['user_id'];
    }
    // Nunca se guardan contraseñas, tokens ni códigos.
    unset($detalle['password'], $detalle['token'], $detalle['codigo']);
    $linea = json_encode([
        'fecha'   => date('Y-m-d H:i:s'),
        'ip'      => ip_cliente(),
        'usuario' => $usuarioId,
        'evento'  => $evento,
        'detalle' => $detalle,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    @file_put_contents(TROQLY_LOGS . '/seguridad.log', $linea . "\n", FILE_APPEND | LOCK_EX);
}

// ---------------------------------------------------------------- Límite de frecuencia (RNF11)
/** Devuelve true si la clave ya alcanzó $maximo eventos en los últimos $segundos. */
function limite_alcanzado(string $clave, int $maximo, int $segundos): bool
{
    $pdo = conexion_bd();
    $pdo->prepare('DELETE FROM limites WHERE fecha < ?')->execute([ahora(-86400)]);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM limites WHERE clave = ? AND fecha >= ?');
    $stmt->execute([$clave, ahora(-$segundos)]);
    return (int)$stmt->fetchColumn() >= $maximo;
}

/** Segundos que faltan para que el límite $clave deje de estar alcanzado (0 si no lo está). */
function limite_segundos_restantes(string $clave, int $maximo, int $segundos): int
{
    $stmt = conexion_bd()->prepare('SELECT fecha FROM limites WHERE clave = ? AND fecha >= ? ORDER BY fecha DESC');
    $stmt->execute([$clave, ahora(-$segundos)]);
    $fechas = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (count($fechas) < $maximo) {
        return 0;
    }
    // Se libera cuando el intento número $maximo (contando desde el más reciente) sale de la ventana.
    return max(1, strtotime($fechas[$maximo - 1]) + $segundos - time());
}

function limite_registrar(string $clave): void
{
    conexion_bd()->prepare('INSERT INTO limites (clave, fecha) VALUES (?, ?)')->execute([$clave, ahora()]);
}

// ---------------------------------------------------------------- Validaciones
/** Devuelve el mensaje de error de la política de contraseña, o null si cumple. */
function error_password(string $password): ?string
{
    if (strlen($password) < 8 || !preg_match('/[A-ZÁÉÍÓÚÑ]/u', $password) || !preg_match('/\d/', $password)) {
        return 'La contraseña debe tener al menos 8 caracteres, una mayúscula y un número.';
    }
    if (strlen($password) > 72) {
        return 'La contraseña no puede tener más de 72 caracteres.';
    }
    return null;
}

function email_valido(string $email): bool
{
    return strlen($email) <= 100 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false && !preg_match('/[\r\n]/', $email);
}

function telefono_valido(string $telefono): bool
{
    return (bool)preg_match('/^\d{10}$/', $telefono);
}

/** Solo se aceptan imágenes JPG o PNG alojadas en la cuenta de Cloudinary del proyecto. */
function url_cloudinary_valida(string $url): bool
{
    $cloud = preg_quote(cfg('CLOUDINARY_CLOUD', ''), '#');
    return strlen($url) <= 500
        && (bool)preg_match('#^https://res\.cloudinary\.com/' . $cloud . '/image/upload/[A-Za-z0-9_\-./,]+\.(jpg|jpeg|png)$#i', $url);
}

// ---------------------------------------------------------------- Respuestas JSON
function json_respuesta(array $datos, int $codigo = 200): void
{
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------------------------------------------------------------- Contadores de navegación
function contadores_nav(int $usuarioId): array
{
    $pdo = conexion_bd();
    $s = $pdo->prepare('SELECT COUNT(*) FROM mensajes_chat WHERE usuario_id_destinatario = ? AND leido = 0');
    $s->execute([$usuarioId]);
    $mensajes = (int)$s->fetchColumn();
    $s = $pdo->prepare("SELECT COUNT(*) FROM intercambios WHERE receptor_id = ? AND estado = 'pendiente'");
    $s->execute([$usuarioId]);
    $propuestas = (int)$s->fetchColumn();
    $aprobaciones = 0;
    $s = $pdo->prepare("SELECT rol FROM usuarios WHERE id = ?");
    $s->execute([$usuarioId]);
    if ($s->fetchColumn() === 'admin') {
        $s = $pdo->prepare('SELECT COUNT(*) FROM productos WHERE estado_publicacion = ? AND oculto = 0');
        $s->execute(['pendiente']);
        $aprobaciones = (int)$s->fetchColumn();
    }
    return ['mensajes' => $mensajes, 'propuestas' => $propuestas, 'aprobaciones' => $aprobaciones];
}

// ---------------------------------------------------------------- Mensajes del sistema en el chat
function mensaje_sistema(int $de, int $para, string $tipo, string $texto, ?int $intercambioId = null): void
{
    conexion_bd()->prepare(
        'INSERT INTO mensajes_chat (usuario_id_remitente, usuario_id_destinatario, tipo, contenido, intercambio_id, fecha_envio, leido)
         VALUES (?, ?, ?, ?, ?, ?, 0)'
    )->execute([$de, $para, $tipo, escapar_mensaje(recortar($texto, 1000)), $intercambioId, ahora()]);
}

/**
 * Los mensajes del chat se guardan YA escapados (decisión del equipo, opción A):
 * < > & " ' se convierten en entidades HTML antes del INSERT. El navegador los
 * decodifica y los muestra con textContent, así que nunca se interpretan como HTML.
 */
function escapar_mensaje(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, 'UTF-8');
}

/** Inverso de escapar_mensaje(): solo para medir o recortar texto, nunca para imprimirlo sin e(). */
function desescapar_mensaje(string $texto): string
{
    return htmlspecialchars_decode($texto, ENT_QUOTES | ENT_HTML401);
}

/** Artículos de dos usuarios que siguen en revisión y que forman parte de propuestas entre ellos (leyenda del chat). */
function articulos_en_revision_entre(int $a, int $b): array
{
    $s = conexion_bd()->prepare(
        "SELECT DISTINCT p.id, p.titulo FROM intercambios i
         JOIN productos p ON p.id IN (i.producto_solicitado_id, i.producto_ofrecido_id)
         WHERE ((i.proponente_id = ? AND i.receptor_id = ?) OR (i.proponente_id = ? AND i.receptor_id = ?))
           AND i.estado IN ('pendiente', 'aceptado') AND p.estado_publicacion = ? AND p.oculto = 0
         ORDER BY p.id"
    );
    $s->execute([$a, $b, $b, $a, 'pendiente']);
    return $s->fetchAll();
}
