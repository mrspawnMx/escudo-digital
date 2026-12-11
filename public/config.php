<?php
// Configuración de Escudo Digital.
// Orden de lectura: variables de entorno del servidor, después el archivo .env
// de la raíz del proyecto (solo en el equipo de desarrollo), después
// config.local.php (lo genera el flujo de despliegue) y al final los valores de
// desarrollo local. Ni .env ni config.local.php se suben al repositorio.

function env_value(string $key, ?string $default = null): ?string
{
    static $local = null;

    if ($local === null) {
        $local = [];
        $file = __DIR__ . '/config.local.php';
        if (is_file($file)) {
            $local = (array) require $file;
        }
        $env = dirname(__DIR__) . '/.env';
        if (is_file($env)) {
            foreach (file($env, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                    continue;
                }
                [$name, $val] = array_map('trim', explode('=', $line, 2));
                $local[$name] = trim($val, "\"'");
            }
        }
    }

    $value = getenv($key);
    if ($value !== false && $value !== '') {
        return $value;
    }

    return array_key_exists($key, $local) ? (string) $local[$key] : $default;
}

define('APP_NAME', 'Escudo Digital');
define('APP_ENV', env_value('APP_ENV', 'local'));            // local | production

define('DB_HOST', env_value('DB_HOST', '127.0.0.1'));
define('DB_PORT', (int) env_value('DB_PORT', '3306'));
define('DB_USER', env_value('DB_USER', 'root'));
define('DB_PASS', env_value('DB_PASSWORD') ?? env_value('DB_PASS', '123')); // Acepta DB_PASSWORD o DB_PASS; '123' solo en local.
define('DB_NAME', env_value('DB_NAME', 'escudo_digital_db'));

// Clave privada para el hash de la IP del visitante. En producción debe ser larga y única.
define('APP_KEY', env_value('APP_KEY', 'escudo-digital-local-2026-cambia-esta-clave-en-produccion'));

// En local muestra el error real; en producción se oculta salvo que se active a propósito.
define('APP_DEBUG', env_value('APP_DEBUG', APP_ENV === 'production' ? '0' : '1') === '1');

// Token que pide setup.php en producción para preparar la base de datos.
define('SETUP_TOKEN', env_value('SETUP_TOKEN', ''));

// Actívalo solo si el hosting entrega la IP real del cliente en X-Forwarded-For.
define('TRUST_PROXY', env_value('TRUST_PROXY', '0') === '1');

date_default_timezone_set(env_value('APP_TIMEZONE', 'America/Mexico_City'));
