<?php
declare(strict_types=1);

// Load an optional local .env file (gitignored) so XAMPP and `php -S` setups can
// be configured without changing Apache. Real server environment variables win.
(function (): void {
    $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (!is_readable($path)) return;
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) return;
    foreach ($lines as $line) {
        $line = ltrim($line, "\xEF\xBB\xBF \t");
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) continue;
        $current = getenv($name);
        if ($current !== false && $current !== '') continue;
        $value = trim($value);
        $length = strlen($value);
        if ($length >= 2 && (($value[0] === '"' && $value[$length - 1] === '"') || ($value[0] === "'" && $value[$length - 1] === "'"))) {
            $value = substr($value, 1, -1);
        }
        putenv($name . '=' . $value);
    }
})();

ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');
if (!defined('MTS_API_REQUEST') && !defined('MTS_SKIP_SESSION')) {
    $forwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (getenv('MTS_TRUST_PROXY') === '1' && is_string($forwardedProto)
            && strtolower(trim(explode(',', $forwardedProto)[0])) === 'https');
    if ($isHttps) ini_set('session.cookie_secure', '1');
    session_start();
}
set_exception_handler(function(Throwable $e): void {
    error_log('MTS application error: '.$e->getMessage());
    http_response_code(500);
    if (defined('MTS_API_REQUEST')) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['error'=>'The application could not complete this request.']); }
    else { header('Content-Type: text/plain; charset=utf-8'); echo 'The application could not complete this request. Please try again later.'; }
    exit;
});

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') ?: 'money_tracking_system');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: ''); // Override through the server environment outside local development.
const APP_NAME = 'Money Tracking System';
// Largest value that fits DECIMAL(12,2).
const MTS_MAX_AMOUNT = 9999999999.99;

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $pdo = new PDO(
        'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
         PDO::ATTR_EMULATE_PREPARES=>false]
    );
    return $pdo;
}
function e(?string $value): string { return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8'); }
function post_str(string $key, string $default = ''): string {
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? $value : $default;
}
function csrf_token(): string {
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verify_csrf(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $sent = $_POST['csrf'] ?? '';
        $expected = $_SESSION['csrf'] ?? '';
        if (!is_string($sent) || !is_string($expected) || $expected === '' || !hash_equals($expected, $sent)) {
            http_response_code(419); exit('Invalid form token. Reload and try again.');
        }
    }
}
function current_user(): ?array { return $_SESSION['user'] ?? null; }
function require_login(): void {
    if (!current_user()) { header('Location: index.php?page=login'); exit; }
}
function money(float $amount): string {
    $formatted = number_format(abs($amount), 2);
    return ($amount < 0 ? '-₱' : '₱') . $formatted;
}
