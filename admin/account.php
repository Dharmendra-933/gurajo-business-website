<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin-layout.php';
$me = require_staff();

if (is_post()) {
    require_csrf();
    $current = (string)($_POST['current'] ?? '');
    $new = (string)($_POST['new'] ?? '');
    $hash = (string)db_value('SELECT password_hash FROM admins WHERE id = ?', [(int)$me['id']]);
    $bucket = 'admin-pw:' . (int)$me['id'];
    if (rate_limited($bucket, 5, 900)) {
        flash('error', 'Too many attempts. Please try again in 15 minutes.');
    } elseif (!password_verify($current, $hash)) {
        rate_hit($bucket);
        flash('error', 'Your current password is incorrect.');
    } elseif (strlen($new) < 12 || strlen($new) > 256 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
        flash('error', 'New password must be at least 12 characters with letters and numbers.');
    } elseif ($new !== (string)($_POST['confirm'] ?? '')) {
        flash('error', 'New passwords do not match.');
    } else {
        db_exec('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), (int)$me['id']]);
        session_regenerate_id(true);
        flash('success', 'Password updated.');
    }
    redirect('admin/account.php');
}

admin_header('My login');
?>
<div class="admin-cols">
  <form class="card" method="post" action="<?= e(url('admin/account.php')) ?>">
    <?= csrf_field() ?>
    <h2>Change password</h2>
    <div class="field"><label for="pw-c">Current password</label><input id="pw-c" type="password" name="current" required autocomplete="current-password"></div>
    <div class="field"><label for="pw-n">New password</label><input id="pw-n" type="password" name="new" required minlength="12" autocomplete="new-password" data-strength></div>
    <div class="strength" data-strength-meter aria-live="polite"><span></span><em>12+ characters, letters and numbers</em></div>
    <div class="field"><label for="pw-r">Confirm new password</label><input id="pw-r" type="password" name="confirm" required minlength="12" autocomplete="new-password"></div>
    <button class="btn btn-primary" type="submit">Update password</button>
  </form>
  <section class="card">
    <h2>Your admin login</h2>
    <dl class="kv">
      <div><dt>Name</dt><dd><?= e($me['name']) ?></dd></div>
      <div><dt>E-mail</dt><dd><?= e($me['email']) ?></dd></div>
      <div><dt>Role</dt><dd><?= $me['role'] === 'admin' ? 'Admin' : 'Staff' ?></dd></div>
      <div><dt>Last sign-in</dt><dd><?= $me['last_login_at'] ? e(date('d M Y, H:i', (int)strtotime((string)$me['last_login_at']))) : '—' ?></dd></div>
    </dl>
    <p class="fine">This login is only for the admin panel. Shopping on the website uses a separate customer account.</p>
  </section>
</div>
<?php admin_footer(); ?>
