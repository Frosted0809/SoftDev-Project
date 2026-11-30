<?php
declare(strict_types=1);

// Prevent raw PHP warnings/HTML from corrupting JSON responses
ini_set('display_errors', '0');
error_reporting(E_ALL);

/**
 * Send a standardized JSON response and terminate execution.
 */
function json_response(bool $success, string $message, mixed $data = null, int $statusCode = 200): never
{
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data'    => $data,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Convert PHP notices/warnings into exceptions so they return clean JSON
set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

// Catch uncaught exceptions and return HTTP 500 JSON
set_exception_handler(function (Throwable $e): void {
    json_response(false, 'Server error: ' . $e->getMessage(), null, 500);
});

// Catch fatal shutdown errors (e.g., parse or memory errors)
register_shutdown_function(function (): void {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        json_response(false, 'Fatal server error: ' . $error['message'], null, 500);
    }
});

// Load local configuration
$configPath = __DIR__ . '/config.local.php';
if (!file_exists($configPath)) {
    json_response(false, 'Missing api/config.local.php. Copy config.local.example.php first.', null, 500);
}
$APP_CONFIG = require $configPath;

/**
 * Return a shared PDO database connection (MySQL on 127.0.0.1:3307).
 */
function get_pdo(): PDO
{
    static $pdo = null;
    global $APP_CONFIG;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $db = $APP_CONFIG['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $db['host'],
        $db['port'],
        $db['name'],
        $db['charset']
    );

    try {
        $pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        json_response(false, 'Database connection failed: ' . $e->getMessage(), null, 500);
    }

    return $pdo;
}

/**
 * Read JSON request body, falling back to $_POST form fields.
 */
function get_request_data(): array
{
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }
    }
    return $_POST;
}

/**
 * Enforce an expected HTTP method (e.g., 'GET', 'POST').
 */
function require_method(string $expectedMethod): void
{
    if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== strtoupper($expectedMethod)) {
        json_response(false, 'Method not allowed. Expected ' . strtoupper($expectedMethod) . '.', null, 405);
    }
}

/**
 * Start a PHP session safely for web admin requests.
 */
function start_web_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

/**
 * Extract the Bearer token from the Authorization header (for Android Retrofit calls).
 */
function get_bearer_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $header = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }

    if (preg_match('/Bearer\s+(\S+)/i', $header, $matches)) {
        return $matches[1];
    }
    return null;
}

/**
 * Authenticate the current user via Bearer token (mobile) or PHP session (web),
 * verify active status, and optionally enforce a specific role ('admin' or 'staff').
 */
function require_auth(?string $requiredRole = null): array
{
    $pdo = get_pdo();
    $user = null;

    // 1. Check Bearer token (Android app)
    $token = get_bearer_token();
    if ($token !== null) {
        $tokenHash = hash('sha256', $token);
        $stmt = $pdo->prepare(
            'SELECT u.id, u.full_name, u.username, u.role, u.status
             FROM api_tokens t
             INNER JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute([$tokenHash]);
        $user = $stmt->fetch() ?: null;
    } else {
        // 2. Fallback to PHP session (Web admin)
        start_web_session();
        if (!empty($_SESSION['user_id'])) {
            $stmt = $pdo->prepare(
                'SELECT id, full_name, username, role, status
                 FROM users
                 WHERE id = ?
                 LIMIT 1'
            );
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch() ?: null;
        }
    }

    if (!$user) {
        json_response(false, 'Unauthorized. Please log in.', null, 401);
    }

    if ($user['status'] !== 'active') {
        json_response(false, 'Your account is disabled. Contact the administrator.', null, 403);
    }

    if ($requiredRole !== null && $user['role'] !== $requiredRole) {
        json_response(false, 'Access denied for role: ' . $user['role'] . '.', null, 403);
    }

    return $user;
}