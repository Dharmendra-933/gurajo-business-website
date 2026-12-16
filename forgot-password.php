<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (is_post()) {
    require_csrf();
    $email = strtolower(post_str('email', 190));
    $bucket = 'reset:' . client_ip();

    if (rate_limited($bucket, 5, 3600)) {
        flash('error', 'Too many requests. Please try again in an hour.');
        redirect('forgot-password.php');
    }
    rate_hit($bucket);

    $user = valid_email($email) ? db_one('SELECT id, name, email FROM users WHERE email = ?', [$email]) : null;
    if ($user) {
        $token = bin2hex(random_bytes(32));                       // sent to the user
        db_exec('UPDATE password_resets SET used = 1 WHERE user_id = ?', [(int)$user['id']]);
        db_exec('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)',
            [(int)$user['id'], hash('sha256', $token), time() + 3600]); // only the hash is stored
        $link = absolute_url('reset-password.php', ['token' => $token]);
        $sent = send_mail($user['email'], 'Reset your Gurajo Paris password',
            "Hi {$user['name']},\n\nUse this link within 1 hour to choose a new password:\n{$link}\n\nIf you didn't ask for this, ignore this e-mail.");
        if (config('env') === 'development' && !$sent) {
            flash('info', 'Development mode — mail is not configured. Reset link: ' . $link);
        }
    }
    // Identical response whether or not the account exists (no user enumeration).
    flash('success', 'If an account exists for that e-mail, a reset link is on its way.');
    redirect('forgot-password.php');
}

$pageTitle = 'Lost password';
require APP_ROOT . '/includes/gate-layout.php';
gate_header('Forgot password');
?>
<div class="gate-card">
  <h1>Forgot your password?</h1>
  <p class="muted">Enter your account e-mail and we’ll send a secure link to set a new one.</p>
  <form method="post" action="<?= e(url('forgot-password.php')) ?>">
    <?= csrf_field() ?>
    <div class="field"><label for="f-email">E-mail address</label><input id="f-email" type="email" name="email" required maxlength="190" autocomplete="email" autofocus></div>
    <button class="btn btn-primary btn-block btn-lg" type="submit">Send reset link</button>
  </form>
  <p class="gate-switch"><a href="<?= e(url('login.php')) ?>"><?= icon('chev-left') ?> Back to sign in</a></p>
</div>
<?php gate_footer(); ?>
