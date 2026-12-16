<?php
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

/** Escape for HTML output. Use on EVERY dynamic value printed into a page. */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

function send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    if (config('security.force_https') && !is_https() && PHP_SAPI !== 'cli') {
        $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
        header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
    // No inline scripts or inline style attributes anywhere in the app — keep it that way.
    $imgHost = '';
    if (preg_match('#^(https://[A-Za-z0-9.\-]+)/#', (string)config('image_base'), $m)) {
        $imgHost = ' ' . $m[1];   // product photos served from the live site's uploads
    }
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' https://fonts.googleapis.com; "
         . "font-src 'self' https://fonts.gstatic.com; img-src 'self' data:" . $imgHost . "; connect-src 'self'; "
         . "form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
    if (config('noindex', true)) {
        header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex');
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    header_remove('X-Powered-By');
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.cookie_httponly', '1');

    // The admin panel uses its OWN session cookie, valid only under /admin/.
    // A shopper's login never grants admin access, and the two logins are independent.
    $admin = is_admin_area();
    session_name($admin ? 'GPB_ADMIN' : 'GPB_SESSION');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => (base_path() ?: '') . ($admin ? '/admin/' : '/'),
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => $admin ? 'Strict' : 'Lax',
    ]);
    session_start();

    $now = time();
    $timeout = $admin
        ? (int)config('security.admin_idle_timeout', 3600)
        : (int)config('security.session_idle_timeout', 7200);
    if (isset($_SESSION['_last']) && ($now - (int)$_SESSION['_last']) > $timeout) {
        // Idle too long: keep nothing.
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['_last'] = $now;

    // Periodically rotate the session id to limit fixation/hijack windows.
    if (!isset($_SESSION['_created'])) {
        $_SESSION['_created'] = $now;
    } elseif ($now - (int)$_SESSION['_created'] > 1800) {
        session_regenerate_id(true);
        $_SESSION['_created'] = $now;
    }
}

// ---- CSRF -------------------------------------------------------------------

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

/** Call at the top of every POST handler. */
function require_csrf(): void
{
    if (!csrf_valid()) {
        http_response_code(419);
        if (is_ajax()) {
            json_response(['ok' => false, 'message' => 'Your session expired. Please refresh the page.'], 419);
        }
        exit('Session expired. Please go back, refresh the page and try again.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function is_ajax(): bool
{
    return strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    exit;
}

function client_ip(): string
{
    // Only REMOTE_ADDR is trustworthy unless you sit behind a known proxy.
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

// ---- Rate limiting (DB backed, works across PHP workers) ------------------

function rate_limited(string $bucket, int $max, int $windowSeconds): bool
{
    $since = time() - $windowSeconds;
    $count = (int)db_value('SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND created_at > ?', [$bucket, $since]);
    return $count >= $max;
}

function rate_hit(string $bucket): void
{
    db_exec('INSERT INTO rate_limits (bucket, created_at) VALUES (?, ?)', [$bucket, time()]);
    // Opportunistic cleanup (1% of hits)
    if (random_int(1, 100) === 1) {
        db_exec('DELETE FROM rate_limits WHERE created_at < ?', [time() - 86400]);
    }
}

function rate_clear(string $bucket): void
{
    db_exec('DELETE FROM rate_limits WHERE bucket = ?', [$bucket]);
}

// ---- Input helpers ----------------------------------------------------------

/** Trimmed string from POST, stripped of control chars and capped in length. */
function post_str(string $key, int $max = 255): string
{
    $v = $_POST[$key] ?? '';
    if (!is_string($v)) {
        return '';
    }
    $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr(trim($v), 0, $max);
}

function get_str(string $key, int $max = 120): string
{
    $v = $_GET[$key] ?? '';
    if (!is_string($v)) {
        return '';
    }
    $v = preg_replace('/[\x00-\x1F\x7F]/u', '', $v) ?? '';
    return mb_substr(trim($v), 0, $max);
}

function get_int(string $key, int $default = 0): int
{
    $v = $_GET[$key] ?? null;
    return (is_string($v) && preg_match('/^\d{1,9}$/', $v)) ? (int)$v : $default;
}

/** GET array of short slugs/words (e.g. sizes[]=M&sizes[]=L). */
function get_list(string $key, int $maxItems = 20): array
{
    $v = $_GET[$key] ?? [];
    if (!is_array($v)) {
        $v = [$v];
    }
    $out = [];
    foreach (array_slice($v, 0, $maxItems) as $item) {
        if (is_string($item) && preg_match('/^[A-Za-z0-9\- ]{1,30}$/', $item)) {
            $out[] = $item;
        }
    }
    return array_values(array_unique($out));
}

function valid_email(string $email): bool
{
    return strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function valid_phone(string $phone): bool
{
    return (bool)preg_match('/^\+?[0-9 ()\-]{7,20}$/', $phone);
}

function valid_gstin(string $gstin): bool
{
    return (bool)preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $gstin);
}

function valid_pincode(string $pin): bool
{
    return (bool)preg_match('/^[1-9][0-9]{5}$/', $pin);
}

/** Only allow local redirect targets (prevents open redirects). */
function safe_local_path(string $path, string $fallback = 'account.php'): string
{
    if ($path === '' || !preg_match('#^[A-Za-z0-9_\-./?=&%]+$#', $path) || str_contains($path, '//') || str_contains($path, '..')) {
        return $fallback;
    }
    return ltrim($path, '/');
}

/** True when the current script lives in /admin/ (admin panel). */
function is_admin_area(): bool
{
    $rel = substr((string)($_SERVER['SCRIPT_NAME'] ?? ''), strlen(base_path()));
    return str_starts_with((string)$rel, '/admin/');
}
