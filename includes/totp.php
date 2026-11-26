<?php
/**
 * Troqly - autenticación de dos factores con TOTP (RFC 6238), compatible con
 * Google Authenticator, Microsoft Authenticator y similares. Sin dependencias.
 */

const TOTP_PERIODO = 30;
const TOTP_DIGITOS = 6;

function base32_codificar(string $datos): string
{
    $alfabeto = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($datos) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $salida = '';
    foreach (str_split($bits, 5) as $grupo) {
        $salida .= $alfabeto[bindec(str_pad($grupo, 5, '0'))];
    }
    return $salida;
}

function base32_decodificar(string $texto): string
{
    $alfabeto = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $texto = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $texto));
    $bits = '';
    foreach (str_split($texto) as $c) {
        $bits .= str_pad(decbin(strpos($alfabeto, $c)), 5, '0', STR_PAD_LEFT);
    }
    $salida = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $salida .= chr(bindec($byte));
        }
    }
    return $salida;
}

function totp_nuevo_secreto(): string
{
    return base32_codificar(random_bytes(20)); // 160 bits, 32 caracteres
}

function totp_codigo(string $secretoBase32, int $paso, int $digitos = TOTP_DIGITOS): string
{
    $clave = base32_decodificar($secretoBase32);
    $contador = pack('N*', 0) . pack('N*', $paso);
    $hash = hash_hmac('sha1', $contador, $clave, true);
    $desplazamiento = ord($hash[19]) & 0x0F;
    $valor = ((ord($hash[$desplazamiento]) & 0x7F) << 24)
        | ((ord($hash[$desplazamiento + 1]) & 0xFF) << 16)
        | ((ord($hash[$desplazamiento + 2]) & 0xFF) << 8)
        | (ord($hash[$desplazamiento + 3]) & 0xFF);
    return str_pad((string)($valor % (10 ** $digitos)), $digitos, '0', STR_PAD_LEFT);
}

/**
 * Verifica un código aceptando un periodo de tolerancia antes y después.
 * Devuelve el paso usado (para impedir reutilizarlo) o null si no es válido.
 */
function totp_verificar(string $secretoBase32, string $codigo, ?int $ultimoPasoUsado = null, ?int $momento = null): ?int
{
    if (!preg_match('/^\d{6}$/', $codigo)) {
        return null;
    }
    $pasoActual = intdiv($momento ?? time(), TOTP_PERIODO);
    foreach ([0, -1, 1] as $delta) {
        $paso = $pasoActual + $delta;
        if ($ultimoPasoUsado !== null && $paso <= $ultimoPasoUsado) {
            continue;
        }
        if (hash_equals(totp_codigo($secretoBase32, $paso), $codigo)) {
            return $paso;
        }
    }
    return null;
}

function totp_uri(string $secreto, string $cuenta): string
{
    return 'otpauth://totp/' . rawurlencode('Troqly:' . $cuenta)
        . '?secret=' . $secreto . '&issuer=Troqly&algorithm=SHA1&digits=6&period=30';
}

// ------------------------------------------------ Cifrado del secreto en la BD (AES-256-GCM)
function clave_app(): string
{
    $clave = base64_decode((string)cfg('APP_CLAVE', ''), true);
    if ($clave === false || strlen($clave) !== 32) {
        throw new RuntimeException('APP_CLAVE no está configurada en config/.env (32 bytes en base64).');
    }
    return $clave;
}

function cifrar_secreto(string $texto): string
{
    $iv = random_bytes(12);
    $etiqueta = '';
    $cifrado = openssl_encrypt($texto, 'aes-256-gcm', clave_app(), OPENSSL_RAW_DATA, $iv, $etiqueta);
    return base64_encode($iv . $etiqueta . $cifrado);
}

function descifrar_secreto(string $guardado): ?string
{
    $datos = base64_decode($guardado, true);
    if ($datos === false || strlen($datos) < 29) {
        return null;
    }
    $texto = openssl_decrypt(substr($datos, 28), 'aes-256-gcm', clave_app(), OPENSSL_RAW_DATA, substr($datos, 0, 12), substr($datos, 12, 16));
    return $texto === false ? null : $texto;
}
