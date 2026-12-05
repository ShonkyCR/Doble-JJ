<?php
/**
 * db.php
 * Conexión centralizada a la base de datos usando PDO (lee credenciales desde config.php).
 */

declare(strict_types=1);

$archivoConfig = __DIR__ . '/config.php';
if (!is_file($archivoConfig)) {
    http_response_code(500);
    die('Falta el archivo dashboard/config.php. Copia dashboard/config.example.php como config.php y configura tus credenciales.');
}
require_once $archivoConfig;

function conectarDB(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    // DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS vienen de config.php
    // (único punto de credenciales del proyecto).
    $dsn = 'mysql:host=' . DB_HOST
         . (defined('DB_PORT') && (string) DB_PORT !== '' ? ';port=' . (string) DB_PORT : '')
         . ';dbname=' . DB_NAME
         . ';charset=utf8mb4';

    $opciones = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $opciones);
        return $pdo;
    } catch (PDOException $e) {
        http_response_code(500);
        die('No se pudo conectar a la base de datos. Detalle: ' . htmlspecialchars($e->getMessage()));
    }
}
