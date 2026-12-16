<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$token = (string)($_POST['token'] ?? ($_GET['token'] ?? ''));
$reset = preg_match('/^[a-f0-9]{64}$/', $token)
    ? db_one('SELECT id, user_id FROM password_resets WHERE token_hash = ? AND used = 0 AND expires_at > ?', [hash('sha256', $token), time()])
    : null;

if (is_post()) {
    require_csrf();
    if (!$reset) {
        flash('error', 'This reset link is invalid or has expired. Please request a new one.');
        redirect('forgot-password.php');
    }
    $pw = (string)($_POST['password'] ?? '');
    if (strlen($pw) < 10 || strlen($pw) > 256 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) {
        flash('error', 'Password must be 10+ characters with letters and numbers.');
        redirect('reset-password.php', ['token' => $token]);
    }
    if ($pw !== (string)($_POST['password_confirm'] ?? '')) {
        flash('error', 'Passwords do not match.');
        redirect('reset-password.php', ['token' => $token]);
    }
    db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), (int)$reset['user_id']]);
    db_exec('UPDATE password_resets SET used = 1 WHERE user_id = ?', [(int)$reset['user_id']]);
    flash('success', 'Password updated. Please sign in.');
    redirect('login.php');
}

header('Referrer-Policy: no-referrer'); // don't leak the token to third parties
$pageTitle = 'Choose a new password';
require APP_ROOT . '/includes/gate-layout.php';
gate_header('Choose a new password');
?>
<div class="gate-card">
<?php if (!$reset): ?>
  <h1>This link has expired</h1>
  <p class="muted">Password reset links work once and expire after 1 hour.</p>
  <a class="btn btn-primary btn-block btn-lg" href="<?= e(url('forgot-password.php')) ?>">Request a new link</a>
<?php else: ?>
  <h1>Choose a new password</h1>
  <form method="post" action="<?= e(url('reset-password.php')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <div class="field"><label for="n-pass">New password</label><input id="n-pass" type="password" name="password" required minlength="10" maxlength="256" autocomplete="new-password" data-strength></div>
    <div class="strength" data-strength-meter aria-live="polite"><span></span><em>10+ characters, letters and numbers</em></div>
    <div class="field"><label for="n-pass2">Confirm password</label><input id="n-pass2" type="password" name="password_confirm" required minlength="10" maxlength="256" autocomplete="new-password"></div>
    <button class="btn btn-primary btn-block btn-lg" type="submit">Save password</button>
  </form>
<?php endif; ?>
  <p class="gate-switch"><a href="<?= e(url('login.php')) ?>"><?= icon('chev-left') ?> Back to sign in</a></p>
</div>
<?php gate_footer(); ?>
