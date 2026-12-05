<?php
/**
 * config.example.php
 * Plantilla de configuración. Copia este archivo como config.php
 * y completa las credenciales reales antes de desplegar.
 *
 * config.php es el ÚNICO punto de conexión a la base de datos:
 * db.php lo lee y el resto del código usa conectarDB().
 * (config.php está en .gitignore: sus credenciales nunca se suben a Git.)
 */

declare(strict_types=1);

if (defined('DOUBLEJ_CONFIG_LOADED')) {
    return;
}
define('DOUBLEJ_CONFIG_LOADED', true);

// ---------------------------------------------------------
// BASE DE DATOS — un único punto de credenciales.
// Local (XAMPP) cuando se sirve desde localhost/127.0.0.1 o por CLI;
// DreamHost en cualquier otro hostname (producción).
// ---------------------------------------------------------
$host = strtolower((string) ($_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'] ?? ''));
$esLocal = (
    PHP_SAPI === 'cli'
    || $host === 'localhost'
    || str_starts_with($host, 'localhost:')
    || $host === '127.0.0.1'
    || str_starts_with($host, '127.0.0.1:')
);

if ($esLocal) {
    define('DB_HOST', '127.0.0.1');      // MySQL local (XAMPP)
    define('DB_PORT', '3306');
    define('DB_NAME', 'nombre_bd_local');
    define('DB_USER', 'root');
    define('DB_PASS', 'clave_local');
} else {
    define('DB_HOST', 'mysql.dominio.com'); // Hostname MySQL en DreamHost
    define('DB_PORT', '3306');              // Puerto MySQL
    define('DB_NAME', 'nombre_bd');         // Nombre de la base de datos
    define('DB_USER', 'usuario_bd');        // Usuario MySQL
    define('DB_PASS', 'contrasena_bd');     // Contraseña MySQL
}

// Ruta base de la carpeta del dashboard, detectada automáticamente desde
// la URL: "/dashboard" en el servidor, y la subcarpeta que toque en local.
$scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
$dir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
$baseAuto = preg_replace('#/(api|includes)$#', '', $dir) ?? $dir;
define('BASE_URL', ($scriptName !== '' && str_starts_with($scriptName, '/')) ? $baseAuto : '/dashboard');

// Zona horaria, sesión y moneda
define('APP_TIMEZONE', 'America/Costa_Rica');
define('SESSION_NAME', 'doublej_dash_session');
const MONEDA = '$';

// ---------------------------------------------------------
// USUARIOS INICIALES (opcional)
// Se crean solo la primera vez que se abre login.php y únicamente
// si la tabla `usuarios` está vacía. Déjalos en [] si prefieres
// dar de alta las cuentas desde Configuración → Usuarios y accesos.
// ---------------------------------------------------------
define('USUARIOS_INICIALES', [
    ['nombre' => 'Nombre del dueño',         'usuario' => 'dueno', 'password' => 'cambia_esta_clave', 'rol' => 'dueno'],
    ['nombre' => 'Nombre del desarrollador', 'usuario' => 'dev',   'password' => 'cambia_esta_clave', 'rol' => 'superadmin'],
]);

date_default_timezone_set(APP_TIMEZONE);
