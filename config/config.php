<?php
/**
 * Troqly - lectura de configuración.
 * Los valores reales viven en config/.env (fuera de Git). Ver config/.env.example.
 */

function cfg_cargar(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $config = [
        'APP_URL'                => 'http://localhost/troqly',
        'APP_ZONA'               => 'America/Mexico_City',
        'APP_DEBUG'              => '0',
        'APP_CLAVE'              => '',
        'DB_DRIVER'              => 'mysql',
        'DB_HOST'                => 'localhost',
        'DB_PUERTO'              => '3306',
        'DB_NOMBRE'              => 'troqly_db',
        'DB_USUARIO'             => '',
        'DB_PASS'                => '',
        'DB_SQLITE_RUTA'         => '',
        'CLOUDINARY_CLOUD'       => 'dqwj2o5wx',
        'CLOUDINARY_PRESET'      => 'troqly_preset',
        'CLOUDINARY_PRESET_CHAT' => 'troqly_preset',
        'SMTP_HOST'              => '',
        'SMTP_PUERTO'            => '587',
        'SMTP_SEGURIDAD'         => 'tls',
        'SMTP_USUARIO'           => '',
        'SMTP_PASS'              => '',
        'SMTP_REMITENTE'         => '',
        'SMTP_NOMBRE'            => 'Troqly',
        'SMTP_CAFILE'            => '',
    ];

    $archivo = __DIR__ . '/.env';
    if (is_file($archivo)) {
        foreach (file($archivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
            $linea = trim($linea);
            if ($linea === '' || $linea[0] === '#' || strpos($linea, '=') === false) {
                continue;
            }
            [$clave, $valor] = explode('=', $linea, 2);
            $valor = trim($valor);
            if (strlen($valor) >= 2 && $valor[0] === '"' && substr($valor, -1) === '"') {
                $valor = substr($valor, 1, -1);
            }
            $config[trim($clave)] = $valor;
        }
    }

    // Las variables de entorno del servidor tienen prioridad (útil para pruebas).
    foreach (array_keys($config) as $clave) {
        $env = getenv('TROQLY_' . $clave);
        if ($env !== false) {
            $config[$clave] = $env;
        }
    }

    return $config;
}

function cfg(string $clave, $porDefecto = null)
{
    $config = cfg_cargar();
    return (isset($config[$clave]) && $config[$clave] !== '') ? $config[$clave] : $porDefecto;
}

date_default_timezone_set(cfg('APP_ZONA', 'America/Mexico_City'));
