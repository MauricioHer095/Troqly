<?php
/**
 * Troqly - envío de correo por SMTP sin dependencias externas.
 * Se usa para la recuperación de contraseña (RF20) y para avisar de un bloqueo de cuenta (RF19).
 * Si SMTP_HOST está vacío en config/.env (modo demostración), el correo se
 * guarda en logs/correo_salida.log en lugar de enviarse.
 */

/**
 * RF19 - Aviso automático por correo cuando la cuenta se bloquea 15 minutos
 * por 5 intentos fallidos (contraseña o código 2FA).
 */
function avisar_bloqueo_por_correo(int $usuarioId, string $hasta, string $motivo): bool
{
    $s = conexion_bd()->prepare('SELECT nombre, email FROM usuarios WHERE id = ?');
    $s->execute([$usuarioId]);
    $u = $s->fetch();
    if (!$u) {
        return false;
    }
    $base = rtrim(cfg('APP_URL', 'http://localhost/troqly'), '/');
    $texto = "Hola {$u['nombre']}:

"
        . "Detectamos 5 intentos fallidos seguidos de $motivo en tu cuenta de Troqly.
"
        . 'Por seguridad la bloqueamos durante 15 minutos, hasta las ' . date('H:i', strtotime($hasta)) . ' del ' . date('d/m/Y', strtotime($hasta)) . ".

"
        . "Si fuiste tú, espera a que termine el bloqueo e intenta de nuevo.
"
        . "Si NO fuiste tú, alguien podría estar intentando entrar: cambia tu contraseña aquí:
$base/recuperar.php

"
        . "Fecha del bloqueo: " . date('d/m/Y H:i:s') . "
IP desde donde se intentó: " . ip_cliente() . "

Equipo Troqly";
    $ok = enviar_correo($u['email'], 'Tu cuenta de Troqly se bloqueó temporalmente', $texto);
    registrar_evento('correo_bloqueo', ['enviado' => $ok], $usuarioId);
    return $ok;
}

function enviar_correo(string $para, string $asunto, string $texto): bool
{
    if (!email_valido($para)) {
        return false;
    }
    if (cfg('SMTP_HOST', '') === '') {
        // Modo demostración: el correo no sale; se guarda completo (con el enlace) para copiarlo.
        return correo_guardar_en_log($para, $asunto, $texto, 'DEMOSTRACIÓN (no enviado)');
    }
    try {
        smtp_enviar($para, $asunto, $texto);
        $GLOBALS['correo_ultimo_error'] = '';
        correo_guardar_en_log($para, $asunto, correo_ocultar_tokens($texto), 'ENVIADO');
        return true;
    } catch (Throwable $ex) {
        $GLOBALS['correo_ultimo_error'] = $ex->getMessage();
        registrar_error($ex);
        correo_guardar_en_log($para, $asunto, correo_ocultar_tokens($texto), 'FALLÓ: ' . $ex->getMessage());
        return false;
    }
}

/** Copia de cada correo en logs/correo_salida.log (bloqueado al navegador por logs/.htaccess). */
function correo_guardar_en_log(string $para, string $asunto, string $texto, string $estado): bool
{
    @mkdir(TROQLY_LOGS, 0750, true);
    $registro = sprintf("===== %s · %s\nPara: %s\nAsunto: %s\n\n%s\n\n", date('Y-m-d H:i:s'), $estado, $para, $asunto, $texto);
    return (bool)@file_put_contents(TROQLY_LOGS . '/correo_salida.log', $registro, FILE_APPEND | LOCK_EX);
}

/**
 * Con correo real, el enlace de recuperación solo debe tenerlo el dueño del correo:
 * en la copia del log el token se reemplaza para que quien lea el archivo no pueda usarlo.
 */
function correo_ocultar_tokens(string $texto): string
{
    return preg_replace('/(token=)[A-Fa-f0-9]{16,}/', '$1[oculto en el registro]', $texto);
}

/** Último error de envío (solo para el correo de prueba del administrador; nunca incluye la contraseña). */
function correo_ultimo_error(): string
{
    return (string)($GLOBALS['correo_ultimo_error'] ?? '');
}

/**
 * Certificados raíz para verificar al servidor SMTP (TLS). En Windows/XAMPP PHP no trae
 * un almacén de certificados configurado y la verificación falla ("certificate verify failed");
 * se usa el que ya incluye XAMPP. Orden: SMTP_CAFILE del .env, openssl.cafile de php.ini y
 * los archivos que trae XAMPP. Si no encuentra ninguno, usa el almacén del sistema.
 */
function smtp_cafile(): string
{
    $candidatos = [
        cfg('SMTP_CAFILE', ''),
        (string)ini_get('openssl.cafile'),
        dirname(PHP_BINARY) . '/extras/ssl/cacert.pem',
        dirname(PHP_BINARY, 2) . '/apache/bin/curl-ca-bundle.crt',
        'C:/xampp/apache/bin/curl-ca-bundle.crt',
        'C:/xampp/php/extras/ssl/cacert.pem',
    ];
    foreach ($candidatos as $ruta) {
        if ($ruta !== '' && is_file($ruta) && is_readable($ruta)) {
            return $ruta;
        }
    }
    return '';
}

function smtp_enviar(string $para, string $asunto, string $texto): void
{
    $host = cfg('SMTP_HOST');
    $puerto = (int)cfg('SMTP_PUERTO', '587');
    $seguridad = cfg('SMTP_SEGURIDAD', 'tls'); // tls (STARTTLS), ssl o ninguna
    $remitente = cfg('SMTP_REMITENTE', cfg('SMTP_USUARIO', ''));
    if (!email_valido($remitente)) {
        throw new RuntimeException('SMTP_REMITENTE no es un correo válido.');
    }

    $destino = ($seguridad === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $puerto;
    $ssl = ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host];
    if (($ca = smtp_cafile()) !== '') {
        $ssl['cafile'] = $ca;
    }
    $contexto = stream_context_create(['ssl' => $ssl]);
    $s = @stream_socket_client($destino, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $contexto);
    if (!$s) {
        throw new RuntimeException("SMTP: no se pudo conectar a $host:$puerto ($errstr). Revisa SMTP_HOST, SMTP_PUERTO, que tengas internet y que el antivirus o el firewall no bloqueen el puerto.");
    }
    stream_set_timeout($s, 15);

    $leer = function () use ($s): string {
        $respuesta = '';
        while (($linea = fgets($s, 515)) !== false) {
            $respuesta .= $linea;
            if (strlen($linea) < 4 || $linea[3] === ' ') {
                break;
            }
        }
        return $respuesta;
    };
    $comando = function (?string $linea, array $esperados) use ($s, $leer): string {
        if ($linea !== null) {
            fwrite($s, $linea . "\r\n");
        }
        $respuesta = $leer();
        if (!in_array((int)substr($respuesta, 0, 3), $esperados, true)) {
            throw new RuntimeException('SMTP: respuesta inesperada: ' . trim($respuesta));
        }
        return $respuesta;
    };

    $comando(null, [220]);
    $comando('EHLO troqly.local', [250]);
    if ($seguridad === 'tls') {
        $comando('STARTTLS', [220]);
        if (!@stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
            $error = error_get_last();
            $detalle = $error ? ' ' . preg_replace('/^.*OpenSSL Error messages:\s*/s', '', $error['message']) : '';
            throw new RuntimeException('SMTP: no se pudo activar TLS (verificación del certificado).' . $detalle
                . '. En Windows define SMTP_CAFILE con la ruta de un archivo de certificados, por ejemplo C:/xampp/apache/bin/curl-ca-bundle.crt.');
        }
        $comando('EHLO troqly.local', [250]);
    }
    if (cfg('SMTP_USUARIO', '') !== '') {
        $comando('AUTH LOGIN', [334]);
        $comando(base64_encode(cfg('SMTP_USUARIO')), [334]);
        $comando(base64_encode(cfg('SMTP_PASS', '')), [235]);
    }
    $comando('MAIL FROM:<' . $remitente . '>', [250]);
    $comando('RCPT TO:<' . $para . '>', [250, 251]);
    $comando('DATA', [354]);

    $nombre = '=?UTF-8?B?' . base64_encode(cfg('SMTP_NOMBRE', 'Troqly')) . '?=';
    $cabeceras = [
        'From: ' . $nombre . ' <' . $remitente . '>',
        'To: <' . $para . '>',
        'Subject: =?UTF-8?B?' . base64_encode($asunto) . '?=',
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@troqly.local>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    fwrite($s, implode("\r\n", $cabeceras) . "\r\n\r\n" . chunk_split(base64_encode($texto), 76, "\r\n") . ".\r\n");
    $comando(null, [250]);
    fwrite($s, "QUIT\r\n");
    fclose($s);
}
