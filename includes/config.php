<?php
/**
 * NINETYNINERACING — Configuration, session bootstrap & security helpers.
 */

/* Session MUST start before any output so admin auth survives the redirect. */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/** One canonical absolute path used by index.php, admin.php, api.php and storage.php. */
define('ROOT_PATH', realpath(dirname(__DIR__)) ?: dirname(__DIR__));
define('DATA_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'data');
define('STORE_FILE', DATA_PATH . DIRECTORY_SEPARATOR . 'store.json');
define('ORDERS_FILE', DATA_PATH . DIRECTORY_SEPARATOR . 'orders.json');
define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('UPLOAD_PRODUCTS', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'products');
define('UPLOAD_MEDIA', UPLOAD_PATH . DIRECTORY_SEPARATOR . 'media');

/** Create the data / upload tree on every request so a fresh install just works. */
foreach ([DATA_PATH, UPLOAD_PATH, UPLOAD_PRODUCTS, UPLOAD_MEDIA] as $runtimeDir) {
    if (!is_dir($runtimeDir)) {
        @mkdir($runtimeDir, 0775, true);
    }
}

/** Cache-busted asset URL so admin/CSS/JS edits appear on the storefront immediately. */
function asset_url(string $relativePath): string
{
    $full = ROOT_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    $version = is_file($full) ? (string)filemtime($full) : '1';
    return htmlspecialchars($relativePath . '?v=' . $version, ENT_QUOTES, 'UTF-8');
}

/** Never let the browser serve a stale storefront / admin page. */
function no_store_headers(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

/** Default admin PIN — change this in production. */
define('ADMIN_PIN', '9999');

/** Allowed upload extensions and their allowed MIME types. */
define('ALLOWED_IMAGE_EXT', ['jpg', 'jpeg', 'png', 'webp']);
define('ALLOWED_IMAGE_MIME', ['image/jpeg', 'image/png', 'image/webp']);
define('ALLOWED_VIDEO_EXT', ['mp4', 'webm']);
define('ALLOWED_VIDEO_MIME', ['video/mp4', 'video/webm']);

date_default_timezone_set('UTC');

/**
 * Generate (or return existing) CSRF token for the current session.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate a CSRF token from request (POST body or X-CSRF-Token header).
 */
function csrf_valid(?string $token = null): bool
{
    if ($token === null) {
        $token = $_POST['csrf_token']
            ?? $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? null;
    }
    return is_string($token) && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/** Escape output for HTML context. */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** JSON response helper. */
function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    $json = json_encode($payload, $flags);
    if ($json === false) {
        // Never emit a PHP warning + invalid body that would surface as NETWORK ERROR.
        $json = json_encode(['ok' => false, 'error' => 'JSON_ENCODE_FAILED'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        http_response_code(500);
    }
    echo $json;
    exit;
}

/** Admin authentication helpers. */
function admin_logged_in(): bool
{
    return !empty($_SESSION['admin_logged_in']);
}

function require_admin(): void
{
    if (!admin_logged_in()) {
        json_response(['ok' => false, 'error' => 'UNAUTHORIZED'], 401);
    }
}

/** Accept only POST requests for state-changing endpoints. */
function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        json_response(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED'], 405);
    }
}

/** Validate + verify the admin PIN against the session rate-limit counter. */
function verify_pin(string $pin): bool
{
    // Trim stray whitespace from pasted / form-submitted PINs before comparing.
    $pin = trim($pin);
    if (!isset($_SESSION['login_attempts'])) {
        $_SESSION['login_attempts'] = 0;
        $_SESSION['login_first_attempt'] = time();
    }
    if ($_SESSION['login_attempts'] >= 10 && time() - $_SESSION['login_first_attempt'] < 300) {
        return false;
    }
    $valid = hash_equals(ADMIN_PIN, $pin);
    if ($valid) {
        unset($_SESSION['login_attempts'], $_SESSION['login_first_attempt']);
    } else {
        $_SESSION['login_attempts']++;
    }
    return $valid;
}

/** Generate a short unique id. */
function uid(string $prefix = 'id'): string
{
    return $prefix . '-' . bin2hex(random_bytes(6));
}

/** Resolve a safe relative path for a stored upload. */
function relative_upload(string $absolute): string
{
    $absolute = str_replace('\\', '/', $absolute);
    $root = str_replace('\\', '/', ROOT_PATH);
    if (strpos($absolute, $root) === 0) {
        return ltrim(substr($absolute, strlen($root)), '/');
    }
    return $absolute;
}
