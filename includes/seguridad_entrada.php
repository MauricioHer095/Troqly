<?php
/**
 * Troqly - filtro de seguridad de entrada (middleware).
 *
 * Revisa TODOS los datos que llegan por GET y POST antes de que cualquier página
 * los use. Si encuentra HTML peligroso (<script>, manejadores on*=, javascript:, …)
 * o un patrón típico de inyección SQL, detiene la ejecución, responde con un mensaje
 * genérico (sin detalles técnicos) y registra el intento en logs/security.log.
 *
 * Es una capa adicional: la protección de fondo sigue siendo que todas las consultas
 * usan sentencias preparadas y que toda salida se escapa.
 */

/** Campos que nunca se revisan: no se muestran ni se usan en SQL como texto (se comparan o se convierten en hash). */
const CAMPOS_EXCLUIDOS = ['password', 'confirmar', '_csrf', 'codigo', 'token'];

/** Reglas de HTML/JavaScript peligroso: [expresión regular, motivo]. */
function reglas_xss(): array
{
    $eventos = 'on(?:error|load|click|dblclick|mouse\w*|focus\w*|blur|change|submit|reset|select|key\w+|input|invalid|toggle|begin|end|'
        . 'animation\w+|transition\w+|pointer\w+|touch\w+|drag\w*|drop|wheel|scroll|resize|unload|beforeunload|message|hashchange|'
        . 'popstate|pageshow|pagehide|copy|paste|cut|play\w*|pause|ended|loadstart|progress|show|contextmenu|auxclick|search)';
    return [
        ['/<\s*\/?\s*(script|iframe|frame|frameset|object|embed|applet|style|link|meta|base|form|svg|math|template|noscript|xml|import)\b/i',
            'etiqueta HTML peligrosa'],
        ['/<[^>]*\b' . $eventos . '\s*=/i', 'atributo de evento JavaScript dentro de una etiqueta'],
        ['/["\'`]\s*' . $eventos . '\s*=/i', 'inyección de atributo de evento JavaScript'],
        ['/(?:java|vb|live)script\s*:/i', 'URL con esquema javascript:'],
        ['/data\s*:\s*text\/html/i', 'URL data:text/html'],
        ['/expression\s*\(/i', 'expresión CSS ejecutable'],
        ['/<\s*(img|image|video|audio|source|body|input|details|marquee|isindex)\b[^>]*\b(src|href|srcdoc|formaction)\s*=\s*["\']?\s*(?:java|vb)script:/i',
            'etiqueta con enlace javascript:'],
    ];
}

/** Reglas de inyección SQL: [expresión regular, motivo]. Se aplican sobre el texto sin comentarios /* … *\/. */
function reglas_sqli(): array
{
    return [
        ['/\bunion\b(?:\s+(?:all|distinct))?\s+select\b/i', 'UNION SELECT'],
        ["/'\\s*(?:or|and|xor|\\|\\||&&)\\s+['\"]?\\w+['\"]?\\s*(?:=|<>|!=|like|<|>)/i", 'condición siempre verdadera tras una comilla'],
        ['/\b(?:or|and)\s+(\d+)\s*=\s*\1\b/i', 'condición siempre verdadera (1=1)'],
        ["/'\\s*(?:--|#|\\/\\*)/", 'comilla seguida de comentario SQL'],
        ["/'\\s*;\\s*\\w+/", 'comilla seguida de otra sentencia'],
        ['/;\s*(?:drop|truncate|alter|create|rename|grant|revoke|shutdown)\s+\w+/i', 'sentencia SQL encadenada'],
        ['/;\s*(?:delete\s+from|insert\s+into|update\s+\w+\s+set)\b/i', 'sentencia SQL encadenada'],
        ['/\bdrop\s+(?:table|database|schema)\b/i', 'DROP TABLE/DATABASE'],
        ['/\b(?:sleep|benchmark|pg_sleep|extractvalue|updatexml)\s*\(/i', 'función SQL de tiempo o error'],
        ['/\bwaitfor\s+delay\b/i', 'WAITFOR DELAY'],
        ['/\binformation_schema\b|\bmysql\.user\b|\bsys\.(?:tables|columns|objects)\b/i', 'consulta al catálogo de la base de datos'],
        ['/\b(?:load_file|into\s+(?:out|dump)file)\b/i', 'lectura o escritura de archivos desde SQL'],
        ['/\bselect\b[\s\S]{1,80}\bfrom\b[\s\S]{1,80}\bwhere\b/i', 'consulta SELECT completa'],
        ['/\bexec(?:ute)?\s*\(\s*["\']?\s*(?:xp_|sp_)/i', 'procedimiento del sistema'],
    ];
}

/** Normaliza un valor para que las variantes codificadas no evadan las reglas. */
function normalizar_entrada(string $valor): string
{
    $v = str_replace("\0", '', $valor);
    for ($i = 0; $i < 3; $i++) {
        $anterior = $v;
        $v = rawurldecode($v);
        $v = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($v === $anterior) {
            break;
        }
    }
    // Caracteres de ancho completo (＜script＞) a su forma normal. Funciona aunque la
    // extensión intl no esté activa (en XAMPP viene desactivada por defecto).
    $v = preg_replace_callback('/[\x{FF01}-\x{FF5E}]/u', fn($m) => chr(mb_ord($m[0], 'UTF-8') - 0xFEE0), $v) ?? $v;
    if (class_exists('Normalizer')) {
        $n = Normalizer::normalize($v, Normalizer::FORM_KC);
        if ($n !== false) {
            $v = $n;
        }
    }
    return $v;
}

/** Devuelve [tipo, motivo] si el valor es malicioso, o null. */
function detectar_ataque(string $valor): ?array
{
    if ($valor === '' || (strpbrk($valor, "<>'\";:%&(") === false && stripos($valor, 'union') === false && stripos($valor, 'select') === false && stripos($valor, 'drop') === false)) {
        return null;
    }
    $v = normalizar_entrada($valor);
    foreach (reglas_xss() as [$regex, $motivo]) {
        if (preg_match($regex, $v)) {
            return ['XSS/HTML', $motivo];
        }
    }
    $sinComentarios = preg_replace('#/\*.*?\*/#s', ' ', $v);
    foreach (reglas_sqli() as [$regex, $motivo]) {
        if (preg_match($regex, $sinComentarios)) {
            return ['SQLi', $motivo];
        }
    }
    return null;
}

/** Recorre GET y POST (también arreglos anidados). Si hay un ataque, lo registra y detiene la petición. */
function inspeccionar_peticion(): void
{
    $origenes = ['GET' => $_GET, 'POST' => $_POST];
    foreach ($origenes as $metodo => $datos) {
        $pendientes = [];
        foreach ($datos as $k => $v) {
            $pendientes[] = [(string)$k, $v];
        }
        while ($pendientes) {
            [$campo, $valor] = array_pop($pendientes);
            $base = preg_replace('/\[.*$/', '', $campo);
            if (in_array($base, CAMPOS_EXCLUIDOS, true)) {
                continue;
            }
            if (is_array($valor)) {
                foreach ($valor as $k => $v) {
                    $pendientes[] = [$campo . '[' . $k . ']', $v];
                }
                continue;
            }
            foreach ([$campo, (string)$valor] as $texto) {
                $hallazgo = detectar_ataque($texto);
                if ($hallazgo !== null) {
                    registrar_intento_malicioso($hallazgo[0], $hallazgo[1], $campo, (string)$valor, $metodo);
                    rechazar_peticion();
                }
            }
        }
    }
}

/**
 * Escribe una línea en logs/security.log (archivo dedicado a intentos maliciosos):
 * fecha y hora exacta con milisegundos y zona, IP del cliente, método y ruta, motivo,
 * campo, usuario (si hay sesión) y un fragmento seguro del valor recibido.
 */
function registrar_intento_malicioso(string $tipo, string $motivo, string $campo, string $valor, string $metodo = ''): void
{
    $dir = dirname(__DIR__) . '/logs';
    @mkdir($dir, 0750, true);
    $ahora = DateTime::createFromFormat('U.u', sprintf('%.6F', microtime(true)));
    $ahora->setTimezone(new DateTimeZone(date_default_timezone_get()));
    $ruta = parse_url($_SERVER['REQUEST_URI'] ?? ($_SERVER['SCRIPT_NAME'] ?? ''), PHP_URL_PATH) ?: '';
    $fragmento = mb_substr(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $valor), 0, 120, 'UTF-8');
    $linea = sprintf(
        "[%s] IP=%s | %s %s | Motivo: %s - %s | Campo: %s | Usuario: %s | Fragmento: %s\n",
        $ahora->format('Y-m-d H:i:s.v P'),
        function_exists('ip_cliente') ? ip_cliente() : ($_SERVER['REMOTE_ADDR'] ?? 'desconocida'),
        $metodo ?: ($_SERVER['REQUEST_METHOD'] ?? '-'),
        preg_replace('/[^\w\/.\-~%]/u', '', $ruta),
        $tipo,
        $motivo,
        preg_replace('/[^\w\[\]\-]/u', '', $campo),
        !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : '-',
        json_encode($fragmento, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
    );
    @file_put_contents($dir . '/security.log', $linea, FILE_APPEND | LOCK_EX);
}

/** Respuesta genérica: no revela qué regla se activó ni nada de la base de datos. */
function rechazar_peticion(): void
{
    http_response_code(400);
    if (defined('TROQLY_API')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'No pudimos procesar tu solicitud. Revisa lo que escribiste e intenta de nuevo.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Solicitud rechazada - Troqly</title></head>'
        . '<body style="font-family:system-ui,sans-serif;padding:2rem;text-align:center;color:#1f2937">'
        . '<h1>No pudimos procesar tu solicitud</h1>'
        . '<p>La información enviada no es válida. Revisa lo que escribiste e intenta de nuevo.</p>'
        . '<p><a href="javascript:history.back()" style="color:#047857">Volver</a></p></body></html>';
    exit;
}
