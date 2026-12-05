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
// BASE DE DATOS — MySQL en DreamHost
// ---------------------------------------------------------
define('DB_HOST', 'mysql.dominio.com'); // Hostname MySQL en DreamHost
define('DB_PORT', '3306');              // Puerto MySQL
define('DB_NAME', 'nombre_bd');         // Nombre de la base de datos
define('DB_USER', 'usuario_bd');        // Usuario MySQL
define('DB_PASS', 'contrasena_bd');     // Contraseña MySQL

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
