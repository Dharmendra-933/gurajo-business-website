<?php
/**
 * Every public script starts with: require __DIR__ . '/includes/bootstrap.php';
 */
declare(strict_types=1);

if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('PHP 8.1 or newer is required.');
}

define('APP', true);
define('APP_ROOT', dirname(__DIR__));

function config(string $key, $default = null)
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require APP_ROOT . '/includes/config.php';
    }
    $value = $cfg;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

// ---- Error handling: never leak stack traces in production --------------
$logDir = APP_ROOT . '/data/logs';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0750, true);
}
error_reporting(E_ALL);
ini_set('display_errors', config('env') === 'development' ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', $logDir . '/php-error.log');

set_exception_handler(function (Throwable $e): void {
    error_log('[' . date('c') . '] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (config('env') === 'development') {
        echo '<pre>' . htmlspecialchars((string)$e, ENT_QUOTES, 'UTF-8') . '</pre>';
    } else {
        $css = function_exists('asset') ? '<link rel="stylesheet" href="' . htmlspecialchars(asset('css/style.css'), ENT_QUOTES, 'UTF-8') . '">' : '';
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Error</title>'
           . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..800&display=swap">' . $css
           . '<main class="container empty-state"><h1>Something went wrong</h1><p>Please try again shortly.</p></main>';
    }
    exit;
});

require APP_ROOT . '/includes/security.php';
require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/functions.php';
require APP_ROOT . '/includes/garments.php';
require APP_ROOT . '/includes/catalog.php';
require APP_ROOT . '/includes/coupons.php';
require APP_ROOT . '/includes/cart.php';

send_security_headers();
start_secure_session();
enforce_store_gate();     // Optional site-wide restriction. Checkout always requires approval.
