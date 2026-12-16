<?php
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

function admin_header(string $title): void
{
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    $script = current_script();
    $unread = (int)db_value('SELECT COUNT(*) FROM messages WHERE is_read = 0');
    $pending = (int)db_value("SELECT COUNT(*) FROM orders WHERE status = 'pending'");
    $awaiting = (int)db_value("SELECT COUNT(*) FROM users WHERE status = 'pending'");
    $admin = is_admin();
    // [label, icon, badge, permission needed (null = everyone, 'admin' = admins only)]
    $nav = [
        'index.php'       => ['Dashboard', 'grid', 0, null],
        'orders.php'      => ['Orders', 'box', $pending, 'orders'],
        'customers.php'   => ['Customers', 'user', $awaiting, 'customers'],
        'messages.php'    => ['Messages', 'mail', $unread, 'messages'],
        'products.php'    => ['Products', 'tag', 0, 'products'],
        'coupons.php'     => ['Coupons', 'percent', 0, 'coupons'],
        'size-charts.php' => ['Size charts', 'ruler', 0, 'size_charts'],
        'staff.php'       => ['Team', 'building', 0, 'admin'],
    ];
    $nav = array_filter($nav, fn($n) => $n[3] === null || ($n[3] === 'admin' ? $admin : can($n[3])));
    $roleLabel = $admin ? 'Admin' : 'Staff';
    ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-path" content="<?= e(base_path()) ?>">
<title><?= e($title) ?> — Admin · <?= e(config('app_name')) ?></title>
<link rel="icon" href="<?= e(asset('images/logo-mark.png')) ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= e(asset('images/logo-mark.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..800&display=swap">
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
<script src="<?= e(asset('js/main.js')) ?>" defer></script>
</head>
<body class="admin">
<?php require APP_ROOT . '/includes/icons.php'; ?>
<div class="admin-shell">
  <aside class="admin-side">
    <a class="logo logo-light" href="<?= e(url('admin/index.php')) ?>"><img class="logo-img" src="<?= e(asset('images/logo.webp')) ?>" alt="<?= e(config('app_name')) ?>" width="1536" height="1024"><span class="logo-sub"><?= e($roleLabel) ?></span></a>
    <nav aria-label="Admin">
      <?php foreach ($nav as $file => [$label, $ic, $badge]): ?>
        <a href="<?= e(url('admin/' . $file)) ?>"<?= $script === $file ? ' aria-current="page"' : '' ?>><?= icon($ic) ?> <?= e($label) ?><?= $badge ? '<span class="pill">' . (int)$badge . '</span>' : '' ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="admin-side-foot">
      <?php $me = current_admin(); if ($me): ?><p class="admin-who"><?= icon('user') ?> <span><?= e($me['name']) ?><small><?= e($me['email']) ?></small></span></p><?php endif; ?>
      <a href="<?= e(url('admin/account.php')) ?>"<?= $script === 'account.php' ? ' aria-current="page"' : '' ?>><?= icon('shield') ?> My login</a>
      <a href="<?= e(url('index.php')) ?>" target="_blank" rel="noopener"><?= icon('eye') ?> View store</a>
      <form method="post" action="<?= e(url('admin/logout.php')) ?>"><?= csrf_field() ?><button type="submit"><?= icon('logout') ?> Sign out</button></form>
    </div>
  </aside>
  <main class="admin-main" id="main">
    <header class="admin-top"><h1><?= e($title) ?></h1></header>
    <?php foreach (take_flashes() as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div>
    <?php endforeach;
}

function admin_footer(): void
{
    ?>
  </main>
</div>
<div class="toast-stack" aria-live="polite" data-toasts></div>
</body>
</html>
<?php
}
