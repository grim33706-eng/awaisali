<?php
/**
 * Shared bootstrap for the portfolio API endpoints: configuration, CORS,
 * JSON helpers, database access and rate limiting.
 */
declare(strict_types=1);

const API_ROOT = __DIR__;
define('PORTFOLIO_ROOT', dirname(__DIR__));

error_reporting(E_ALL);
ini_set('display_errors', '0');

/** Read a config value with dot notation, e.g. config('ai.model'). */
function config(?string $key = null, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $file = API_ROOT . '/config.php';
        $loaded = is_file($file) ? require $file : [];
        $config = is_array($loaded) ? $loaded : [];
    }
    if ($key === null) {
        return $config;
    }
    $value = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

function is_configured(): bool
{
    return is_file(API_ROOT . '/config.php');
}

function app_log(string $channel, string $message): void
{
    error_log("[portfolio:$channel] $message");
}

// ---------------------------------------------------------------------------
//  HTTP helpers
// ---------------------------------------------------------------------------

function send_cors(): void
{
    $origin = rtrim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''), '/');
    $allowed = array_map(static fn ($o) => rtrim((string) $o, '/'), (array) config('app.allowed_origins', []));
    if ($origin !== '' && in_array($origin, $allowed, true)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Max-Age: 600');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $message, int $status = 400, array $extra = []): never
{
    json_response(['ok' => false, 'error' => $message] + $extra, $status);
}

function require_method(string ...$methods): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        json_error('Method not allowed.', 405);
    }
}

function read_json(): array
{
    $raw = file_get_contents('php://input') ?: '';
    if (strlen($raw) > 20000) {
        json_error('Request too large.', 413);
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

/** Trim, strip control characters and cap length. */
function clean_text(mixed $value, int $max): string
{
    $text = is_scalar($value) ? (string) $value : '';
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    return mb_substr(trim($text), 0, $max);
}

function valid_email(string $email): bool
{
    return $email !== '' && strlen($email) <= 160 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function client_ip(): string
{
    if (config('app.trust_proxy', false) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        return trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function hash_ip(string $ip): string
{
    return hash_hmac('sha256', $ip, (string) config('app.secret', 'portfolio'));
}

// ---------------------------------------------------------------------------
//  Database
// ---------------------------------------------------------------------------

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            config('db.host', '127.0.0.1'),
            (int) config('db.port', 3306),
            config('db.name', 'portfolio')
        );
        $pdo = new PDO($dsn, (string) config('db.user', 'root'), (string) config('db.pass', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    }
    return $pdo;
}

function db_query(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function db_one(string $sql, array $params = []): ?array
{
    $row = db_query($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function db_all(string $sql, array $params = []): array
{
    return db_query($sql, $params)->fetchAll();
}

/**
 * Fixed-window rate limit per hashed visitor IP.
 * Returns false when the caller is over the limit.
 */
function rate_limit(string $bucket, int $limit, int $window): bool
{
    if ($limit <= 0) {
        return true;
    }
    $ipHash = hash_ip(client_ip());
    $windowStart = intdiv(time(), $window) * $window;
    db_query(
        'INSERT INTO rate_limits (bucket, ip_hash, window_start, hits) VALUES (:b, :ip, :w, 1)
         ON DUPLICATE KEY UPDATE hits = hits + 1',
        ['b' => $bucket, 'ip' => $ipHash, 'w' => $windowStart]
    );
    $hits = (int) (db_one(
        'SELECT hits FROM rate_limits WHERE bucket = :b AND ip_hash = :ip AND window_start = :w',
        ['b' => $bucket, 'ip' => $ipHash, 'w' => $windowStart]
    )['hits'] ?? 0);

    if (random_int(1, 50) === 1) {
        db_query('DELETE FROM rate_limits WHERE window_start < :old', ['old' => time() - 2 * 86400]);
    }
    return $hits <= $limit;
}

// ---------------------------------------------------------------------------
//  Boot
// ---------------------------------------------------------------------------

function load_vendor(): void
{
    $autoload = API_ROOT . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Composer dependencies are missing: run "composer install" inside the api folder.');
    }
    require_once $autoload;
}

function boot_api(bool $requireConfig = true): void
{
    date_default_timezone_set((string) config('app.timezone', 'Asia/Karachi'));
    send_cors();
    set_exception_handler(static function (Throwable $e): void {
        app_log('fatal', get_class($e) . ': ' . $e->getMessage());
        json_error('Something went wrong on the server. Please try again.', 500);
    });
    if ($requireConfig && !is_configured()) {
        json_error('The portfolio API is not configured yet.', 503);
    }
}

require_once API_ROOT . '/lib/Knowledge.php';
require_once API_ROOT . '/lib/Estimator.php';
require_once API_ROOT . '/lib/ConversationStore.php';
require_once API_ROOT . '/lib/Mailer.php';
