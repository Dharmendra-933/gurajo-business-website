<?php
/**
 * Layout for pages shown BEFORE sign-in (private store): no shop menu, categories or prices.
 */
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

function gate_header(string $title): void
{
    header('Cache-Control: no-store');
    $fullTitle = $title . ' — ' . config('app_name') . ' ' . config('app_suffix');
    ?><!doctype html>
<html lang="en-IN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($fullTitle) ?></title>
<?php if (config('noindex', true)): ?><meta name="robots" content="noindex, nofollow, noarchive, nosnippet, noimageindex"><?php endif; ?>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-path" content="<?= e(base_path()) ?>">
<link rel="icon" href="<?= e(asset('images/logo-mark.png')) ?>" type="image/png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..800&display=swap">
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
<script src="<?= e(asset('js/main.js')) ?>" defer></script>
</head>
<body class="gate">
<?php require APP_ROOT . '/includes/icons.php'; ?>
<div class="gate-shell">
  <aside class="gate-brand">
    <img class="gate-logo" src="<?= e(asset('images/logo.webp')) ?>" alt="<?= e(config('app_name')) ?>" width="1536" height="1024">
    <div class="gate-brand-text">
      <p class="gate-tag"><?= e(config('app_name') . ' ' . config('app_suffix')) ?></p>
      <h2>Private trade portal</h2>
      <p>Sign in with your approved account to view products, prices and place orders.</p>
    </div>
    <ul class="gate-steps">
      <li><span>1</span> Create your account</li>
      <li><span>2</span> We review and approve it</li>
      <li><span>3</span> Sign in and start ordering</li>
    </ul>
    <p class="gate-contact"><?= icon('phone') ?> <a href="tel:<?= e(config('contact.phone_href')) ?>"><?= e(config('contact.phone')) ?></a><br>
      <?= icon('mail') ?> <a href="mailto:<?= e(config('contact.email')) ?>"><?= e(config('contact.email')) ?></a></p>
  </aside>
  <main class="gate-main" id="main">
    <?php foreach (take_flashes() as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div>
    <?php endforeach;
}

function gate_footer(): void
{
    ?>
    <p class="gate-copy">© <?= date('Y') ?>, <?= e(config('app_name')) ?>. All rights reserved.</p>
  </main>
</div>
</body>
</html>
<!-- deploy-check: 2026-12-16 auto-deploy test -->
<?php
}
