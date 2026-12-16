<?php
/**
 * Router for PHP's built-in dev server ONLY (it ignores .htaccess):
 *   php -S localhost:8000 router.php
 * Blocks private folders the same way .htaccess does on Apache.
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rawurldecode($path);

if (preg_match('#^/(includes|data|bin)(/|$)#', $path) || preg_match('#/\.#', $path)
    || preg_match('#\.(sqlite|sqlite-wal|sqlite-shm|sql|log|md|ini|lock|json)$#i', $path) || $path === '/router.php') {
    http_response_code(403);
    echo 'Forbidden';
    return true;
}
if ($path === '/' || $path === '') {
    return false; // serves index.php
}
$file = __DIR__ . $path;
if (is_file($file) || (is_dir($file) && is_file(rtrim($file, '/') . '/index.php'))) {
    return false; // let the server handle real files and folder index pages
}
http_response_code(404);
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/404.php';
$_SERVER['SCRIPT_NAME'] = '/404.php';
require __DIR__ . '/404.php';
return true;
