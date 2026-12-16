<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = current_user();
if (!$user) {
    // Sign-in and account creation live on the front window (login.php).
    redirect('login.php');
}
$tab = get_str('tab', 20);
$errors = [];

// ---------------------------------------------------------------- POST actions
if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    // ---- Profile ----
    if ($action === 'profile' && $user) {
        $in = [
            'name' => post_str('name', 120), 'company' => post_str('company', 160), 'gstin' => strtoupper(post_str('gstin', 15)),
            'phone' => post_str('phone', 20), 'address' => post_str('address', 255), 'city' => post_str('city', 80),
            'state' => post_str('state', 80), 'pincode' => post_str('pincode', 10),
        ];
        if (mb_strlen($in['name']) < 2) $errors[] = 'Enter your name.';
        if ($in['phone'] !== '' && !valid_phone($in['phone'])) $errors[] = 'Enter a valid phone number.';
        if ($in['gstin'] !== '' && !valid_gstin($in['gstin'])) $errors[] = 'GSTIN format looks wrong.';
        if ($in['pincode'] !== '' && !valid_pincode($in['pincode'])) $errors[] = 'PIN code must be 6 digits.';
        if ($errors) {
            foreach ($errors as $er) flash('error', $er);
        } else {
            db_exec('UPDATE users SET name = ?, company = ?, gstin = ?, phone = ?, address = ?, city = ?, state = ?, pincode = ? WHERE id = ?', [
                $in['name'], $in['company'] ?: null, $in['gstin'] ?: null, $in['phone'] ?: null, $in['address'] ?: null,
                $in['city'] ?: null, $in['state'] ?: null, $in['pincode'] ?: null, (int)$user['id'],
            ]);
            flash('success', 'Profile saved.');
        }
        redirect('account.php', ['tab' => 'profile']);
    }

    // ---- Password ----
    if ($action === 'password' && $user) {
        $current = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        $hash = (string)db_value('SELECT password_hash FROM users WHERE id = ?', [(int)$user['id']]);
        if (rate_limited('pw:' . $user['id'], 5, 900)) {
            flash('error', 'Too many attempts. Try again later.');
        } elseif (!password_verify($current, $hash)) {
            rate_hit('pw:' . $user['id']);
            flash('error', 'Your current password is incorrect.');
        } elseif (strlen($new) < 10 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
            flash('error', 'New password must be 10+ characters with letters and numbers.');
        } elseif ($new !== (string)($_POST['confirm'] ?? '')) {
            flash('error', 'New passwords do not match.');
        } else {
            db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), (int)$user['id']]);
            session_regenerate_id(true);
            flash('success', 'Password updated.');
        }
        redirect('account.php', ['tab' => 'password']);
    }

    redirect('account.php');
}

// ---------------------------------------------------------------- Views
$pageTitle = 'My account';
$bodyClass = 'page-account';
require __DIR__ . '/includes/header.php';

    $tabs = ['dashboard' => 'Dashboard', 'orders' => 'Orders', 'profile' => 'Business profile', 'password' => 'Password'];
    if (!isset($tabs[$tab])) $tab = 'dashboard';
    $orders = db_all('SELECT order_no, status, units, total, created_at FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 100', [(int)$user['id']]);
    $statuses = order_statuses();
    $spent = (int)db_value("SELECT COALESCE(SUM(total),0) FROM orders WHERE user_id = ? AND status <> 'cancelled'", [(int)$user['id']]);
    $unitsAll = (int)db_value("SELECT COALESCE(SUM(units),0) FROM orders WHERE user_id = ? AND status <> 'cancelled'", [(int)$user['id']]);
?>
<section class="page-hero page-hero-sm">
  <div class="container">
    <p class="eyebrow"><?= e((string)($user['company'] ?: 'My Account')) ?></p>
    <h1>Hello, <?= e(explode(' ', $user['name'])[0]) ?></h1>
  </div>
</section>

<div class="container account-layout">
  <nav class="account-nav" aria-label="Account">
    <?php foreach ($tabs as $k => $label): ?>
      <a href="<?= e(url('account.php', ['tab' => $k])) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
    <a href="<?= e(url('wishlist.php')) ?>">Wishlist</a>
    <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button type="submit"><?= icon('logout') ?> Log out</button></form>
  </nav>

  <section class="account-main">
  <?php if ($tab === 'dashboard'): ?>
    <div class="stat-grid">
      <div class="stat"><span>Orders</span><strong><?= count($orders) ?></strong></div>
      <div class="stat"><span>Units bought</span><strong><?= number_format($unitsAll) ?></strong></div>
      <div class="stat"><span>Total spend</span><strong><?= e(money($spent)) ?></strong></div>
    </div>
    <div class="card">
      <div class="row-between"><h2>Recent orders</h2><a class="link-arrow" href="<?= e(url('account.php', ['tab' => 'orders'])) ?>">All orders <?= icon('arrow-right') ?></a></div>
      <?php if (!$orders): ?>
        <p class="muted">No orders yet. <a href="<?= e(url('shop.php')) ?>">Start your first order</a>.</p>
      <?php else: ?>
        <?php $orders = array_slice($orders, 0, 5); include __DIR__ . '/includes/partials/orders-table.php'; ?>
      <?php endif; ?>
    </div>
  <?php elseif ($tab === 'orders'): ?>
    <div class="card">
      <h2>Order history</h2>
      <?php if (!$orders): ?><p class="muted">No orders yet.</p><?php else: include __DIR__ . '/includes/partials/orders-table.php'; endif; ?>
    </div>
  <?php elseif ($tab === 'profile'): ?>
    <form class="card" method="post" action="<?= e(url('account.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="profile">
      <h2>Business profile</h2>
      <div class="grid-2">
        <div class="field"><label for="p-name">Full name *</label><input id="p-name" name="name" value="<?= e($user['name']) ?>" required maxlength="120"></div>
        <div class="field"><label for="p-email">E-mail</label><input id="p-email" value="<?= e($user['email']) ?>" disabled><small class="fine">Contact us to change your login e-mail.</small></div>
        <div class="field"><label for="p-company">Company name</label><input id="p-company" name="company" value="<?= e((string)$user['company']) ?>" maxlength="160"></div>
        <div class="field"><label for="p-phone">Phone</label><input id="p-phone" name="phone" value="<?= e((string)$user['phone']) ?>" maxlength="20"></div>
        <div class="field"><label for="p-pin">PIN code</label><input id="p-pin" name="pincode" value="<?= e((string)$user['pincode']) ?>" maxlength="6" inputmode="numeric"></div>
      </div>
      <div class="field"><label for="p-addr">Address</label><input id="p-addr" name="address" value="<?= e((string)$user['address']) ?>" maxlength="255"></div>
      <div class="grid-2">
        <div class="field"><label for="p-city">City</label><input id="p-city" name="city" value="<?= e((string)$user['city']) ?>" maxlength="80"></div>
        <div class="field"><label for="p-state">State</label><input id="p-state" name="state" value="<?= e((string)$user['state']) ?>" maxlength="80"></div>
      </div>
      <button class="btn btn-primary" type="submit">Save changes</button>
    </form>
  <?php else: ?>
    <form class="card narrow" method="post" action="<?= e(url('account.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="password">
      <h2>Change password</h2>
      <div class="field"><label for="pw-c">Current password</label><input id="pw-c" type="password" name="current" required autocomplete="current-password"></div>
      <div class="field"><label for="pw-n">New password</label><input id="pw-n" type="password" name="new" required minlength="10" autocomplete="new-password" data-strength></div>
      <div class="strength" data-strength-meter aria-live="polite"><span></span><em>10+ characters, letters and numbers</em></div>
      <div class="field"><label for="pw-r">Confirm new password</label><input id="pw-r" type="password" name="confirm" required minlength="10" autocomplete="new-password"></div>
      <button class="btn btn-primary" type="submit">Update password</button>
    </form>
  <?php endif; ?>
  </section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
