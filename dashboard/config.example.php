<?php
/**
 * config.example.php
 * Plantilla de configuración. Copia este archivo como config.php
 * y completa las credenciales reales antes de desplegar.
 */

declare(strict_types=1);

if (defined('DOUBLEJ_CONFIG_LOADED')) {
    return;
}
define('DOUBLEJ_CONFIG_LOADED', true);

$serverName = strtolower((string) ($_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? ''));
$esLocal = (
    $serverName === 'localhost'
    || $serverName === '127.0.0.1'
    || str_starts_with($serverName, 'localhost:')
    || str_starts_with($serverName, '127.0.0.1:')
    || PHP_SAPI === 'cli'
);

if ($esLocal) {
    // ENTORNO LOCAL (XAMPP)
    define('DB_HOST', '127.0.0.1;port=3307');
    define('DB_NAME', 'doublej'); // <-- Cambia aquí si tu BD local tiene otro nombre
    define('DB_USER', 'root');
    define('DB_PASS', '');

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
    $baseAuto = preg_replace('#/(api|includes)$#', '', $dir) ?? $dir;
    define('BASE_URL', ($scriptName !== '' && str_starts_with($scriptName, '/')) ? $baseAuto : '/dashboard');
} else {
    // PRODUCCIÓN (DreamHost — https://doublejsolutions.com/dashboard/)
    define('DB_HOST', 'mysql.doublejsolutions.com'); // <-- Hostname MySQL en DreamHost
    define('DB_NAME', 'tu_base_de_datos_dreamhost');  // <-- Nombre de la BD en DreamHost
    define('DB_USER', 'tu_usuario_mysql_dreamhost'); // <-- Usuario MySQL en DreamHost
    define('DB_PASS', 'tu_contrasena_mysql');        // <-- Contraseña MySQL en DreamHost

    define('BASE_URL', '/dashboard');
}

// Zona horaria, sesión y moneda
define('APP_TIMEZONE', 'America/Costa_Rica');
define('SESSION_NAME', 'doublej_dash_session');
const MONEDA = '$';

date_default_timezone_set(APP_TIMEZONE);
