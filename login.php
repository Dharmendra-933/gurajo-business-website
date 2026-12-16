<?php
/**
 * Front window of the private store: Login + Create account.
 * New accounts are "pending" until an admin approves them (Admin → Customers).
 */
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require APP_ROOT . '/includes/gate-layout.php';

if (current_user()) {
    redirect('index.php');
}

$tab = get_str('tab', 20) === 'register' ? 'register' : 'login';
$loginError = '';
$regErrors = [];

if (is_post()) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');

    // ---- Login ----------------------------------------------------------------
    if ($action === 'login') {
        $email = strtolower(post_str('email', 190));
        $password = (string)($_POST['password'] ?? '');
        $max = (int)config('security.login_max_attempts', 5);
        $window = (int)config('security.login_window', 900);
        $bucketAcct = 'login-acct:' . hash('sha256', $email);
        $bucketIp = 'login-ip:' . client_ip();

        if (rate_limited($bucketAcct, $max, $window) || rate_limited($bucketIp, $max * 4, $window)) {
            $loginError = 'Too many sign-in attempts. Please wait ' . (int)ceil($window / 60) . ' minutes and try again.';
        } else {
            $row = valid_email($email) ? db_one('SELECT id, password_hash, status, status_note FROM users WHERE email = ?', [$email]) : null;
            $hash = $row['password_hash'] ?? password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
            $ok = password_verify(mb_substr($password, 0, 256), $hash) && $row !== null;
            if (!$ok) {
                rate_hit($bucketAcct);
                rate_hit($bucketIp);
                $loginError = 'Incorrect e-mail or password.';
            } elseif ($row['status'] === 'pending') {
                // Status is only revealed after the correct password.
                $loginError = 'Your account is waiting for approval. You’ll be able to sign in as soon as our team approves it.';
            } elseif ($row['status'] !== 'approved') {
                $loginError = 'Your account request was not approved.'
                    . ($row['status_note'] ? ' Reason: ' . $row['status_note'] . '.' : '')
                    . ' For help, contact ' . config('contact.email') . '.';
            } else {
                if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
                    db_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int)$row['id']]);
                }
                rate_clear($bucketAcct);
                $next = safe_local_path((string)($_SESSION['after_login'] ?? ''), 'index.php');
                unset($_SESSION['after_login']);
                login_user((int)$row['id']);
                redirect($next);
            }
        }
        $tab = 'login';
    }

    // ---- Create account (goes to "pending") ------------------------------------
    if ($action === 'register') {
        $tab = 'register';
        $in = [
            'name'    => post_str('name', 120),
            'company' => post_str('company', 160),
            'phone'   => post_str('phone', 20),
            'city'    => post_str('city', 80),
            'gstin'   => strtoupper(post_str('gstin', 15)),
            'email'   => strtolower(post_str('email', 190)),
        ];
        $pw = (string)($_POST['password'] ?? '');
        $bucket = 'register:' . client_ip();

        if (post_str('website') !== '') {                 // honeypot → pretend success
            redirect('login.php', ['submitted' => 1]);
        }
        if (rate_limited($bucket, 5, 3600)) {
            $regErrors[] = 'Too many sign-ups from your network. Please try again later.';
        } else {
            if (mb_strlen($in['name']) < 2) $regErrors[] = 'Enter your full name.';
            if (mb_strlen($in['company']) < 2) $regErrors[] = 'Enter your business / shop name.';
            if (!valid_phone($in['phone'])) $regErrors[] = 'Enter a valid phone number.';
            if (mb_strlen($in['city']) < 2) $regErrors[] = 'Enter your city.';
            if ($in['gstin'] !== '' && !valid_gstin($in['gstin'])) $regErrors[] = 'GSTIN should be 15 characters, e.g. 06ABCDE1234F1Z5 (or leave it empty).';
            if (!valid_email($in['email'])) $regErrors[] = 'Enter a valid e-mail address.';
            if (strlen($pw) < 10 || strlen($pw) > 256 || !preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) {
                $regErrors[] = 'Password must be at least 10 characters with letters and numbers.';
            }
            if ($pw !== (string)($_POST['password_confirm'] ?? '')) $regErrors[] = 'Passwords do not match.';
            if (!$regErrors && db_value('SELECT 1 FROM users WHERE email = ?', [$in['email']])) {
                $regErrors[] = 'An account with this e-mail already exists. Sign in instead, or use “Forgot password”.';
            }
            rate_hit($bucket);
        }
        if (!$regErrors) {
            db_exec("INSERT INTO users (name, company, phone, city, gstin, email, password_hash, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')",
                [$in['name'], $in['company'], $in['phone'], $in['city'], $in['gstin'] ?: null, $in['email'], password_hash($pw, PASSWORD_DEFAULT)]);
            send_mail((string)config('admin_email'), 'New account waiting for approval: ' . $in['company'],
                "A new customer account needs your approval.\n\nName: {$in['name']}\nBusiness: {$in['company']}\nPhone: {$in['phone']}\nCity: {$in['city']}\nGSTIN: {$in['gstin']}\nE-mail: {$in['email']}\n\nApprove or reject it in the admin panel: " . absolute_url('admin/customers.php'));
            send_mail($in['email'], 'We received your account request — ' . config('app_name'),
                "Hi {$in['name']},\n\nThanks for creating an account with " . config('app_name') . ". Our team will review it shortly.\nYou'll be able to sign in once it's approved.\n\n— " . config('app_name'));
            redirect('login.php', ['submitted' => 1]);
        }
    }
}

$submitted = get_str('submitted') === '1';
gate_header($tab === 'register' ? 'Create account' : 'Sign in');
?>
<div class="gate-card">
  <?php if ($submitted): ?>
    <div class="gate-done">
      <?= icon('check') ?>
      <h1>Account request received</h1>
      <p>Thank you! Our team will review your details and approve your account shortly. You’ll be able to sign in as soon as it’s approved.</p>
      <a class="btn btn-primary btn-block" href="<?= e(url('login.php')) ?>">Back to sign in</a>
    </div>
  <?php else: ?>
    <div class="gate-tabs" role="tablist">
      <a href="<?= e(url('login.php')) ?>" role="tab" aria-selected="<?= $tab === 'login' ? 'true' : 'false' ?>"<?= $tab === 'login' ? ' class="is-on"' : '' ?>>Login</a>
      <a href="<?= e(url('login.php', ['tab' => 'register'])) ?>" role="tab" aria-selected="<?= $tab === 'register' ? 'true' : 'false' ?>"<?= $tab === 'register' ? ' class="is-on"' : '' ?>>Create account</a>
    </div>

    <?php if ($tab === 'login'): ?>
      <h1>Welcome back</h1>
      <p class="muted">Sign in to view products and place orders.</p>
      <?php if ($loginError !== ''): ?><div class="alert alert-error" role="alert"><?= e($loginError) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('login.php')) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="login">
        <div class="field"><label for="g-email">E-mail</label><input id="g-email" type="email" name="email" value="<?= e(post_str('email', 190)) ?>" required maxlength="190" autocomplete="username" autofocus></div>
        <div class="field"><label for="g-pass">Password</label>
          <div class="pw-wrap"><input id="g-pass" type="password" name="password" required maxlength="256" autocomplete="current-password"><button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password"><?= icon('eye') ?></button></div>
        </div>
        <div class="row-between gate-row"><span></span><a href="<?= e(url('forgot-password.php')) ?>">Forgot password?</a></div>
        <button class="btn btn-primary btn-block btn-lg" type="submit">Sign in</button>
      </form>
      <p class="gate-switch">New here? <a href="<?= e(url('login.php', ['tab' => 'register'])) ?>">Create an account</a></p>
    <?php else: ?>
      <h1>Create your account</h1>
      <p class="muted">Fill in your business details. We’ll review your request and approve your account.</p>
      <?php if ($regErrors): ?>
        <div class="alert alert-error" role="alert"><ul><?php foreach ($regErrors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
      <?php endif; ?>
      <form method="post" action="<?= e(url('login.php', ['tab' => 'register'])) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="register">
        <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
        <div class="grid-2">
          <div class="field"><label for="r-name">Full name *</label><input id="r-name" name="name" value="<?= e(post_str('name', 120)) ?>" required maxlength="120" autocomplete="name"></div>
          <div class="field"><label for="r-company">Business / shop name *</label><input id="r-company" name="company" value="<?= e(post_str('company', 160)) ?>" required maxlength="160" autocomplete="organization"></div>
          <div class="field"><label for="r-phone">Phone *</label><input id="r-phone" type="tel" name="phone" value="<?= e(post_str('phone', 20)) ?>" required maxlength="20" autocomplete="tel"></div>
          <div class="field"><label for="r-city">City *</label><input id="r-city" name="city" value="<?= e(post_str('city', 80)) ?>" required maxlength="80" autocomplete="address-level2"></div>
        </div>
        <div class="field"><label for="r-gst">GSTIN <small>(optional)</small></label><input id="r-gst" name="gstin" class="upper" value="<?= e(post_str('gstin', 15)) ?>" maxlength="15" placeholder="06ABCDE1234F1Z5"></div>
        <div class="field"><label for="r-email">E-mail *</label><input id="r-email" type="email" name="email" value="<?= e(post_str('email', 190)) ?>" required maxlength="190" autocomplete="email"></div>
        <div class="grid-2">
          <div class="field"><label for="r-pass">Password *</label><input id="r-pass" type="password" name="password" required minlength="10" maxlength="256" autocomplete="new-password" data-strength></div>
          <div class="field"><label for="r-pass2">Confirm password *</label><input id="r-pass2" type="password" name="password_confirm" required minlength="10" maxlength="256" autocomplete="new-password"></div>
        </div>
        <div class="strength" data-strength-meter aria-live="polite"><span></span><em>10+ characters, letters and numbers</em></div>
        <button class="btn btn-primary btn-block btn-lg" type="submit">Create account</button>
      </form>
      <p class="gate-switch">Already have an account? <a href="<?= e(url('login.php')) ?>">Sign in</a></p>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php gate_footer(); ?>
