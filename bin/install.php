<?php
/**
 * Create tables + demo catalogue. Needed for MySQL; SQLite installs itself on first visit.
 *   php bin/install.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$_SERVER['SCRIPT_NAME'] = '/bin/install.php';
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/install.php';

db_install(db());
echo 'Database ready (' . config('db.driver') . '). Products: ' . db_value('SELECT COUNT(*) FROM products') . PHP_EOL;
