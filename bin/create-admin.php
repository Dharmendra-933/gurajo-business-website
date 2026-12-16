<?php
/**
 * Create an admin-panel login, or reset its password. Command line only:
 *   php bin/create-admin.php you@company.com "Your Name"
 * You will be prompted for the password (not echoed, not stored in shell history).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
$_SERVER['SCRIPT_NAME'] = '/bin/create-admin.php';
require dirname(__DIR__) . '/includes/bootstrap.php';

[$self, $email, $name] = array_pad($argv, 3, '');
$email = strtolower(trim($email));
if (!valid_email($email)) {
    fwrite(STDERR, "Usage: php bin/create-admin.php email@example.com \"Full Name\"\n");
    exit(1);
}
$name = trim($name) !== '' ? trim($name) : 'Administrator';

fwrite(STDOUT, 'Password (min 12 chars): ');
if (DIRECTORY_SEPARATOR === '/') { system('stty -echo'); }
$pw = trim((string)fgets(STDIN));
if (DIRECTORY_SEPARATOR === '/') { system('stty echo'); }
fwrite(STDOUT, "\n");

if (strlen($pw) < 12) {
    fwrite(STDERR, "Password must be at least 12 characters.\n");
    exit(1);
}

$hash = password_hash($pw, PASSWORD_DEFAULT);
// Admin-panel logins live in their own table (separate from customer accounts).
if (db_value('SELECT 1 FROM admins WHERE email = ?', [$email])) {
    db_exec("UPDATE admins SET role = 'admin', is_active = 1, password_hash = ? WHERE email = ?", [$hash, $email]);
    fwrite(STDOUT, "Admin login {$email} updated (password reset, access on).\n");
} else {
    db_exec("INSERT INTO admins (name, email, password_hash, role) VALUES (?, ?, ?, 'admin')", [$name, $email, $hash]);
    fwrite(STDOUT, "Admin login {$email} created.\n");
}
fwrite(STDOUT, "Sign in at /admin/login.php\n");
