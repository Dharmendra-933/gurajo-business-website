<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

if (current_admin()) {
    redirect('admin/index.php');
}

$error = '';
if (is_post()) {
    require_csrf();
    $email = strtolower(post_str('email', 190));
    $password = (string)($_POST['password'] ?? '');
    $max = (int)config('security.login_max_attempts', 5);
    $window = (int)config('security.login_window', 900);
    $bucketAcct = 'admin-login-acct:' . hash('sha256', $email);
    $bucketIp = 'admin-login-ip:' . client_ip();

    if (rate_limited($bucketAcct, $max, $window) || rate_limited($bucketIp, $max * 2, $window)) {
        $error = 'Too many sign-in attempts. Please wait ' . (int)ceil($window / 60) . ' minutes and try again.';
    } else {
        $row = valid_email($email) ? db_one('SELECT id, password_hash FROM admins WHERE email = ? AND is_active = 1', [$email]) : null;
        // Same work whether or not the account exists (no timing hint).
        $hash = $row['password_hash'] ?? password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        if ($row && password_verify(mb_substr($password, 0, 256), $hash)) {
            if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
                db_exec('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int)$row['id']]);
            }
            rate_clear($bucketAcct);
            $next = safe_local_path((string)($_SESSION['admin_after_login'] ?? ''), 'admin/index.php');
            login_admin((int)$row['id']);
            redirect(str_starts_with($next, 'admin/') ? $next : 'admin/index.php');
        }
        rate_hit($bucketAcct);
        rate_hit($bucketIp);
        $error = 'Incorrect e-mail or password.';
    }
}

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
$flashes = take_flashes();
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Admin sign in — <?= e(config('app_name')) ?></title>
<link rel="icon" href="<?= e(asset('images/logo-mark.png')) ?>" type="image/png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..800&display=swap">
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
<script src="<?= e(asset('js/main.js')) ?>" defer></script>
</head>
<body class="admin-login">
<?php require APP_ROOT . '/includes/icons.php'; ?>
<main class="admin-login-wrap">
  <div class="admin-login-card">
    <img class="admin-login-logo" src="<?= e(asset('images/logo.webp')) ?>" alt="<?= e(config('app_name')) ?>" width="1536" height="1024">
    <p class="admin-login-tag"><?= icon('shield') ?> Admin panel</p>
    <h1>Sign in to manage your store</h1>
    <p class="muted">For Gurajo Paris admins and staff only. Customer accounts can’t sign in here.</p>

    <?php foreach ($flashes as $f): ?><div class="alert alert-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div><?php endforeach; ?>
    <?php if ($error !== ''): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

    <form method="post" action="<?= e(url('admin/login.php')) ?>">
      <?= csrf_field() ?>
      <div class="field"><label for="a-email">E-mail</label><input id="a-email" type="email" name="email" value="<?= e(post_str('email', 190)) ?>" required maxlength="190" autocomplete="username" autofocus></div>
      <div class="field"><label for="a-pass">Password</label>
        <div class="pw-wrap"><input id="a-pass" type="password" name="password" required maxlength="256" autocomplete="current-password"><button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password"><?= icon('eye') ?></button></div>
      </div>
      <button class="btn btn-primary btn-block btn-lg" type="submit">Sign in</button>
    </form>
    <p class="fine">Forgot your password? Ask the store admin to reset it, or run <code>php bin/create-admin.php</code> on the server.</p>
  </div>
  <a class="admin-login-back" href="<?= e(url('index.php')) ?>"><?= icon('chev-left') ?> Back to the store</a>
</main>
</body>
</html>
