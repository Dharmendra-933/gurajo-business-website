<?php
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

/** @var string $pageTitle @var string $pageDescription @var string $bodyClass */
$pageTitle = $pageTitle ?? '';
$pageDescription = $pageDescription ?? (config('app_name') . ' ' . config('app_suffix'));
$bodyClass = $bodyClass ?? '';
$user = current_user();
$wishCount = count(wishlist_ids());
$cartUnits = $user ? cart_units() : 0;
$cats = categories_with_counts();
$script = current_script();
$fullTitle = ($pageTitle !== '' ? $pageTitle . ' — ' : '') . config('app_name') . ' ' . config('app_suffix');
$men = category_by_slug('men');
?><!doctype html>
<html lang="en-IN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($fullTitle) ?></title>
<meta name="description" content="<?= e($pageDescription) ?>">
<?php if (config('noindex', true)): ?><meta name="robots" content="noindex, nofollow, noarchive, nosnippet, noimageindex">
<meta name="googlebot" content="noindex, nofollow"><?php endif; ?>
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<meta name="base-path" content="<?= e(base_path()) ?>">
<meta name="theme-color" content="#141414">
<link rel="icon" href="<?= e(asset('images/logo-mark.png')) ?>" type="image/png">
<link rel="apple-touch-icon" href="<?= e(asset('images/logo-mark.png')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..800&display=swap">
<link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
<script src="<?= e(asset('js/main.js')) ?>" defer></script>
</head>
<body class="<?= e($bodyClass) ?>">
<?php require APP_ROOT . '/includes/icons.php'; ?>
<a class="skip-link" href="#main">Skip to content</a>

<div class="announce">
  <div class="container announce-inner">
    <a class="store-phone" href="tel:<?= e(config('contact.phone_href')) ?>"><?= icon('phone') ?> <?= e(config('contact.phone')) ?></a>
    <p class="store-label">Wholesale Store</p>
    <div class="store-contact">
      <a class="store-email" href="mailto:<?= e(config('contact.email')) ?>"><?= icon('mail') ?> <?= e(config('contact.email')) ?></a>
    <?php if ($user): ?>
      <div class="announce-user"><span class="hide-sm">Hi, <?= e(explode(' ', (string)$user['name'])[0]) ?></span>
        <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button type="submit"><?= icon('logout') ?> Sign out</button></form></div>
    <?php endif; ?>
    </div>
  </div>
</div>

<header class="site-header" data-header>
  <div class="container header-inner">
    <button class="icon-btn nav-toggle" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="mobile-nav" data-open="mobile-nav"><?= icon('menu') ?></button>

    <button class="icon-btn compact-search" type="button" aria-label="Search" data-open="search-panel"><?= icon('search') ?></button>
    <a class="logo" href="<?= e(url('index.php')) ?>" aria-label="<?= e(config('app_name') . ' ' . config('app_suffix')) ?> home">
      <img class="logo-img" src="<?= e(asset('images/logo.webp')) ?>" alt="<?= e(config('app_name')) ?>" width="1536" height="1024">
    </a>

    <nav class="main-nav" aria-label="Primary">
      <ul>
        <li><a href="<?= e(url('index.php')) ?>"<?= in_array($script, ['index.php', 'shop.php'], true) && !isset($_GET['cat']) ? ' aria-current="page"' : '' ?>>Shop</a></li>
        <?php if ($men): ?>
        <li class="has-mega">
          <button type="button" class="mega-trigger" aria-controls="men-categories" aria-expanded="false"><?= e($men['name']) ?> <?= icon('chev-down') ?></button>
          <div class="mega" id="men-categories">
            <?php
            $menuLink = static function (array $item, string $class, string $prefix = '') use ($script): void {
                $current = in_array($script, ['index.php', 'shop.php'], true) && ($_GET['cat'] ?? '') === $item['slug'];
                ?>
                <a class="<?= e($class) ?>" href="<?= e(url('shop.php', ['cat' => $item['slug']])) ?>"<?= $current ? ' aria-current="page"' : '' ?>>
                  <?= e($prefix . $item['name']) ?><span><?= (int)$item['count'] ?></span>
                </a>
                <?php
            };
            $menuLink($men, 'mega-all', 'All ');
            foreach ($men['children'] as $cid) {
                $menuCategory = $cats[$cid];
                if (!$menuCategory['count']) continue;
                $menuLink($menuCategory, 'mega-head');
                foreach ($menuCategory['children'] as $childId) {
                    if ($cats[$childId]['count']) $menuLink($cats[$childId], 'mega-sub');
                }
            }
            ?>
          </div>
        </li>
        <?php endif; ?>
        <li><a href="<?= e(url('contact.php')) ?>"<?= $script === 'contact.php' ? ' aria-current="page"' : '' ?>>Contact Us</a></li>
      </ul>
    </nav>

    <div class="header-actions">
      <button class="store-search" type="button" aria-label="Search products" data-open="search-panel"><?= icon('search') ?> Search products</button>
      <a class="icon-btn store-account" href="<?= e(url('account.php')) ?>" aria-label="<?= $user ? 'My account' : 'Sign in' ?>"><?= icon('user') ?></a>
      <a class="icon-btn" href="<?= e(url('wishlist.php')) ?>" aria-label="Wishlist">
        <?= icon('heart') ?><span class="count" data-wish-count<?= $wishCount ? '' : ' hidden' ?>><?= $wishCount ?></span>
      </a>
      <button class="icon-btn" type="button" aria-label="Open cart" data-open="cart-drawer">
        <?= icon('bag') ?><span class="count" data-cart-count<?= $cartUnits ? '' : ' hidden' ?>><?= $cartUnits ?></span>
      </button>
    </div>
  </div>

  <nav class="cat-strip" aria-label="Categories">
    <div class="container">
      <?php foreach ($cats as $c): if ($c['count'] === 0) continue; ?>
        <a href="<?= e(url('shop.php', ['cat' => $c['slug']])) ?>"<?= (($_GET['cat'] ?? '') === $c['slug']) ? ' aria-current="page"' : '' ?>><?= $c['slug'] === 'men' ? 'All ' : '' ?><?= e($c['name']) ?> <span><?= (int)$c['count'] ?></span></a>
      <?php endforeach; ?>
    </div>
  </nav>
</header>

<!-- Search panel -->
<div class="overlay-panel search-panel" id="search-panel" role="dialog" aria-modal="true" aria-label="Search products" hidden>
  <div class="container">
    <form class="search-form" action="<?= e(url('shop.php')) ?>" method="get" role="search">
      <?= icon('search') ?>
      <input type="search" name="q" placeholder="Search products…" autocomplete="off" maxlength="80" data-live-search aria-label="Search">
      <button class="icon-btn" type="button" data-close aria-label="Close search"><?= icon('close') ?></button>
    </form>
    <div class="search-results" data-search-results aria-live="polite"></div>
  </div>
</div>

<!-- Mobile nav -->
<aside class="drawer drawer-left" id="mobile-nav" aria-label="Menu" hidden>
  <div class="drawer-head">
    <img class="logo-img" src="<?= e(asset('images/logo.webp')) ?>" alt="<?= e(config('app_name')) ?>" width="1536" height="1024">
    <button class="icon-btn" type="button" data-close aria-label="Close menu"><?= icon('close') ?></button>
  </div>
  <nav class="drawer-body mobile-links">
    <a href="<?= e(url('index.php')) ?>">Shop</a>
    <?php foreach ($cats as $c): ?>
      <a class="<?= $c['parent_id'] ? 'sub' : '' ?>" href="<?= e(url('shop.php', ['cat' => $c['slug']])) ?>"><?= e($c['name']) ?> <span><?= (int)$c['count'] ?></span></a>
    <?php endforeach; ?>
    <a href="<?= e(url('contact.php')) ?>">Contact Us</a>
    <a href="<?= e(url('wishlist.php')) ?>">Wishlist</a>
    <a href="<?= e(url('cart.php')) ?>">Cart</a>
    <a href="<?= e(url('checkout.php')) ?>">Checkout</a>
    <a href="<?= e(url('account.php')) ?>"><?= $user ? 'My Account' : 'Sign in' ?></a>
  </nav>
</aside>

<!-- Mini cart -->
<aside class="drawer drawer-right" id="cart-drawer" aria-label="Cart" hidden>
  <div class="drawer-head">
    <h2>Cart</h2>
    <button class="icon-btn" type="button" data-close aria-label="Close cart"><?= icon('close') ?></button>
  </div>
  <div class="drawer-body" data-minicart>
    <p class="muted">Loading…</p>
  </div>
  <div class="drawer-foot" data-minicart-foot hidden>
    <p class="tier-hint" data-minicart-hint hidden></p>
    <dl class="totals-mini">
      <div><dt>Subtotal</dt><dd data-minicart-subtotal></dd></div>
      <div data-minicart-discount-row hidden><dt>Discount</dt><dd data-minicart-discount></dd></div>
      <div class="grand"><dt>Total</dt><dd data-minicart-total></dd></div>
    </dl>
    <a class="btn btn-ghost btn-block" href="<?= e(url('cart.php')) ?>">View cart</a>
    <a class="btn btn-primary btn-block" href="<?= e(url('checkout.php')) ?>">Checkout</a>
  </div>
</aside>
<div class="scrim" data-scrim hidden></div>

<div class="toast-stack" aria-live="polite" data-toasts></div>

<main id="main">
<?php foreach (take_flashes() as $f): ?>
  <div class="container"><div class="alert alert-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div></div>
<?php endforeach; ?>
