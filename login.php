<?php
/**
 * Customer login and account requests.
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
                $loginError = 'Your account is waiting for approval. We will email you when you can sign in and place orders.';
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
                if (is_ajax()) json_response(['ok' => true, 'csrf' => csrf_token()]);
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

        if (post_str('signup_extra') !== '') {
            $regErrors[] = 'We could not verify this form. Refresh the page and enter your details manually.';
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
            $saved = db_exec("INSERT INTO users (name, company, phone, city, gstin, email, password_hash, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')",
                [$in['name'], $in['company'], $in['phone'], $in['city'], $in['gstin'] ?: null, $in['email'], password_hash($pw, PASSWORD_DEFAULT)]);
            if ($saved !== 1) {
                throw new RuntimeException('Customer registration was not saved.');
            }
            $adminSent = send_mail((string)config('admin_email'), 'New account waiting for approval: ' . $in['company'],
                "A new customer account needs your approval.\n\nName: {$in['name']}\nBusiness: {$in['company']}\nPhone: {$in['phone']}\nCity: {$in['city']}\nGSTIN: {$in['gstin']}\nE-mail: {$in['email']}\n\nApprove or reject it in the admin panel: " . absolute_url('admin/customers.php'));
            $customerSent = send_mail($in['email'], 'We received your account request — ' . config('app_name'),
                "Hi {$in['name']},\n\nThanks for creating an account with " . config('app_name') . ". Our team will review it shortly.\nYou'll be able to sign in once it's approved.\n\n— " . config('app_name'));
            if (!$adminSent) error_log('Signup: admin notification failed.');
            if (!$customerSent) error_log('Signup: customer confirmation failed.');
            if (is_ajax()) json_response(['ok' => true, 'submitted' => true, 'emailSent' => $customerSent]);
            $_SESSION['signup_result'] = ['emailSent' => $customerSent];
            redirect('login.php', ['submitted' => 1]);
        }
    }
}

if (is_post() && is_ajax()) {
    json_response(['ok' => false, 'message' => $loginError ?: implode(' ', $regErrors)], 422);
}
$submitted = get_str('submitted') === '1' && isset($_SESSION['signup_result']);
$emailFailed = $submitted && !$_SESSION['signup_result']['emailSent'];
unset($_SESSION['signup_result']);
gate_header($tab === 'register' ? 'Create account' : 'Sign in');
?>
<?php $popup = false; require APP_ROOT . '/includes/partials/customer-auth.php'; ?>
<p class="gate-switch"><a href="<?= e(url('shop.php')) ?>">Continue shopping</a></p>
<?php gate_footer(); ?>
