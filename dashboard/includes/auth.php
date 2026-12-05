<?php
/**
 * includes/auth.php
 * Sesión, roles (dueno / superadmin) y guardas de acceso.
 *
 * Identificación: se entra con un NOMBRE DE USUARIO (no con un correo),
 * definido en la columna `usuarios.usuario`.
 *
 * Roles:
 *  - dueno      → ve el Resumen y una lista básica de sus movimientos.
 *  - superadmin → además ve el Detalle de auditoría y el módulo
 *                 "Auditoría y capacitación" (análisis para exponerle
 *                 al dueño sus falencias y buenas prácticas).
 */

declare(strict_types=1);

$archivoConfigAuth = __DIR__ . '/../config.php';
if (is_file($archivoConfigAuth)) {
    require_once $archivoConfigAuth;
}

/** Detecta la ruta web base de la subcarpeta del dashboard (ej. /dashboard/). */
function rutaCookieDashboard(): string
{
    if (defined('BASE_URL') && BASE_URL !== '') {
        $trimmed = trim((string) BASE_URL, '/');
        if ($trimmed === '') {
            return '/';
        }
        return '/' . implode('/', array_map(
            static fn(string $seg): string => rawurlencode(rawurldecode($seg)),
            explode('/', $trimmed)
        )) . '/';
    }

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($scriptName === '' || !str_starts_with($scriptName, '/')) {
        return '/';
    }
    $dir = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
    $base = preg_replace('#/(api|includes)$#', '', $dir) ?? $dir;
    if ($base === '') {
        return '/';
    }
    return implode('/', array_map(
        static fn(string $seg): string => rawurlencode(rawurldecode($seg)),
        explode('/', $base)
    )) . '/';
}

if (session_status() === PHP_SESSION_NONE) {
    if (defined('SESSION_NAME') && SESSION_NAME !== '') {
        session_name(SESSION_NAME);
    }
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => rutaCookieDashboard(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function usuarioActual(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function estaLogueado(): bool
{
    return isset($_SESSION['usuario']);
}

function esSuperadmin(): bool
{
    return (usuarioActual()['rol'] ?? '') === 'superadmin';
}

/**
 * Crea la tabla de usuarios, agrega columnas nuevas a facturas si
 * faltan (migración suave), renombra `usuarios.email` → `usuarios.usuario`
 * en instalaciones anteriores y crea los usuarios iniciales definidos
 * en `USUARIOS_INICIALES` (config.php) cuando la tabla queda vacía.
 * Se ejecuta una sola vez por petición.
 */
function asegurarEsquemaAuth(PDO $pdo, bool $forzar = false): void
{
    static $hecho = false;
    if ($hecho && !$forzar) {
        return;
    }
    if (!$forzar && !empty($_SESSION['auth_esquema_listo'])) {
        $hecho = true;
        return;
    }
    $hecho = true;

    $pdo->exec("CREATE TABLE IF NOT EXISTS usuarios (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        nombre        VARCHAR(120) NOT NULL,
        usuario       VARCHAR(160) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        rol           ENUM('dueno','superadmin') NOT NULL DEFAULT 'dueno',
        activo        TINYINT(1) NOT NULL DEFAULT 1,
        creado_en     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_usuarios_usuario (usuario)
    ) ENGINE=InnoDB");

    // Instalaciones anteriores: el login pasó de correo a nombre de usuario.
    if ($pdo->query("SHOW COLUMNS FROM usuarios LIKE 'email'")->fetch()) {
        $pdo->exec("ALTER TABLE usuarios CHANGE COLUMN email usuario VARCHAR(160) NOT NULL");
    }

    // Borrado de los usuarios de ejemplo de versiones anteriores (una sola vez:
    // en cuanto se eliminan, la tabla ya no está vacía y no se repite).
    $pdo->exec("DELETE FROM usuarios WHERE usuario IN ('dueno@demo.com', 'super@demo.com')");

    // Columnas nuevas en facturas y transacciones (para instalaciones anteriores)
    foreach ([
        'ALTER TABLE facturas ADD COLUMN contacto_id INT DEFAULT NULL',
        'ALTER TABLE facturas ADD COLUMN transaccion_id INT DEFAULT NULL',
        'ALTER TABLE transacciones ADD COLUMN contacto_id INT DEFAULT NULL',
        'ALTER TABLE transacciones ADD COLUMN origen ENUM(\'manual\', \'planilla\') NOT NULL DEFAULT \'manual\'',
        'ALTER TABLE transacciones ADD COLUMN colaborador_id INT DEFAULT NULL',
        'ALTER TABLE transacciones MODIFY COLUMN frecuencia_planilla ENUM(\'mes\', \'quincena\', \'semana\', \'hora\') DEFAULT NULL',
        'ALTER TABLE contactos ADD COLUMN proyecto_finalizado TINYINT(1) NOT NULL DEFAULT 0',
    ] as $sqlAlter) {
        try {
            $pdo->exec($sqlAlter);
        } catch (Throwable $e) {
            // La columna ya existe: se ignora.
        }
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['auth_esquema_listo'] = true;
    }

    // Usuarios iniciales definidos en config.php (USUARIOS_INICIALES).
    // Si no están definidos, no se crea ningún usuario: las cuentas se
    // dan de alta desde Configuración → Usuarios y accesos.
    $total = (int) $pdo->query('SELECT COUNT(*) AS c FROM usuarios')->fetch()['c'];
    if ($total === 0 && defined('USUARIOS_INICIALES') && is_array(USUARIOS_INICIALES)) {
        $stmt = $pdo->prepare(
            'INSERT INTO usuarios (nombre, usuario, password_hash, rol) VALUES (:n, :u, :p, :r)'
        );
        foreach (USUARIOS_INICIALES as $fila) {
            $login = strtolower(trim((string) ($fila['usuario'] ?? '')));
            $clave = (string) ($fila['password'] ?? '');
            $rol   = ($fila['rol'] ?? 'dueno') === 'superadmin' ? 'superadmin' : 'dueno';
            $nombre = trim((string) ($fila['nombre'] ?? ''));

            if ($nombre === '' || $login === '' || mb_strlen($clave) < 6) {
                continue;
            }
            $stmt->execute([
                ':n' => $nombre,
                ':u' => $login,
                ':p' => password_hash($clave, PASSWORD_DEFAULT),
                ':r' => $rol,
            ]);
        }
    }
}

/** Intenta iniciar sesión con nombre de usuario. Devuelve el usuario o false si no coincide. */
function intentarLogin(PDO $pdo, string $login, string $clave): array|false
{
    $login = strtolower(trim($login));
    $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE usuario = :u AND activo = 1 LIMIT 1');
    $stmt->execute([':u' => $login]);
    $usuario = $stmt->fetch();

    if (!$usuario || !password_verify($clave, $usuario['password_hash'])) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['usuario'] = [
        'id'      => (int) $usuario['id'],
        'nombre'  => $usuario['nombre'],
        'usuario' => $usuario['usuario'],
        'rol'     => $usuario['rol'],
    ];

    return $_SESSION['usuario'];
}

function cerrarSesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** Prefijo relativo hacia la raíz de /dashboard según estemos en la raíz del dashboard o en /api. */
function prefijoDashboard(): string
{
    $carpetaActual = basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
    return in_array($carpetaActual, ['api', 'includes'], true) ? '../' : '';
}

/** Ruta al login correcta según estemos en la raíz del dashboard o en /api. */
function rutaLogin(): string
{
    return prefijoDashboard() . 'login.php';
}

/** Guarda para páginas HTML: redirige al login si no hay sesión. */
function requerirLoginPagina(): array
{
    if (!estaLogueado()) {
        header('Location: ' . rutaLogin());
        exit;
    }
    return usuarioActual();
}

/** Guarda para endpoints JSON (fetch): responde 401 en JSON. */
function requerirLoginApiJson(): array
{
    if (!estaLogueado()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'mensaje' => 'Tu sesión expiró. Vuelve a iniciar sesión.']);
        exit;
    }
    return usuarioActual();
}

/** Guarda para endpoints de formulario (POST normal) que redirigen. */
function requerirLoginApiForm(): array
{
    if (!estaLogueado()) {
        header('Location: ' . rutaLogin());
        exit;
    }
    return usuarioActual();
}
