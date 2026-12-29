<?php
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

// ---- URLs -------------------------------------------------------------------

/** Base path of the app ('' at web root, '/b2b' in a sub-folder). Auto-detected. */
function base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $cfg = (string)config('base_path', '');
    if ($cfg !== '') {
        return $base = rtrim($cfg, '/');
    }
    $file = (string)($_SERVER['SCRIPT_FILENAME'] ?? '');
    $real = str_replace('\\', '/', realpath($file) ?: $file);
    $root = str_replace('\\', '/', realpath(APP_ROOT) ?: APP_ROOT);
    $name = (string)($_SERVER['SCRIPT_NAME'] ?? '');
    $rel  = str_starts_with($real, $root) ? substr($real, strlen($root)) : '';
    $base = ($rel !== '' && str_ends_with($name, $rel)) ? substr($name, 0, -strlen($rel)) : '';
    return $base = rtrim($base, '/');
}

function url(string $path = '', array $query = []): string
{
    $u = base_path() . '/' . ltrim($path, '/');
    if ($query) {
        $u .= (str_contains($u, '?') ? '&' : '?') . http_build_query($query);
    }
    return $u;
}

function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? (string)filemtime($file) : '1';
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function absolute_url(string $path, array $query = []): string
{
    $site = rtrim((string)config('site_url', ''), '/');
    if ($site === '') {
        $host = preg_replace('/[^A-Za-z0-9.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $site = (is_https() ? 'https://' : 'http://') . $host;
    }
    return $site . url($path, $query);
}

function redirect(string $path, array $query = []): never
{
    header('Location: ' . url($path, $query), true, 303);
    exit;
}

function current_script(): string
{
    return basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
}

// ---- Flash messages ---------------------------------------------------------

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

/** Keep submitted values across a redirect-after-POST so forms can be re-filled. */
function remember_old(array $fields): void
{
    $_SESSION['_old'] = array_intersect_key($_POST, array_flip($fields));
}

function old(string $key, string $default = ''): string
{
    static $old = null;
    if ($old === null) {
        $old = $_SESSION['_old'] ?? [];
        unset($_SESSION['_old']);
    }
    $v = $old[$key] ?? $default;
    return is_string($v) ? $v : $default;
}

// ---- Formatting -------------------------------------------------------------

/** Amounts are stored in paise (integer) to avoid floating-point errors. */
function money(int $paise, bool $decimals = false): string
{
    $rupees = $paise / 100;
    $str = $decimals || ($paise % 100 !== 0) ? number_format($rupees, 2) : number_format($rupees, 0);
    return config('currency') . indian_grouping($str);
}

function indian_grouping(string $num): string
{
    // 1,234,567.00 -> 12,34,567.00
    $parts = explode('.', str_replace(',', '', $num));
    $int = $parts[0];
    $dec = isset($parts[1]) ? '.' . $parts[1] : '';
    if (strlen($int) <= 3) {
        return $int . $dec;
    }
    $last3 = substr($int, -3);
    $rest = substr($int, 0, -3);
    $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
    return $rest . ',' . $last3 . $dec;
}

function discount_pct(int $mrp, int $price): int
{
    return ($mrp > 0 && $price < $mrp) ? (int)round(($mrp - $price) / $mrp * 100) : 0;
}

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = str_replace(["'", '’'], '', $text);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim($text, '-') ?: 'item';
}

function fmt_date(string $dt): string
{
    $t = strtotime($dt);
    return $t ? date('d M Y', $t) : '';
}

function plural(int $n, string $one, string $many): string
{
    return $n . ' ' . ($n === 1 ? $one : $many);
}

// ---- Auth -------------------------------------------------------------------

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $id = (int)($_SESSION['user_id'] ?? 0);
    // Only APPROVED accounts count as signed in — revoking approval signs the person out on their next click.
    $user = $id ? db_one("SELECT id, name, company, gstin, email, phone, role, address, city, state, pincode, created_at
                          FROM users WHERE id = ? AND status = 'approved'", [$id]) : null;
    if ($id && !$user) {
        unset($_SESSION['user_id']);
    }
    return $user;
}

// ---- Private store gate ---------------------------------------------------------

/** Pages anyone may open without signing in (the sign-in screen and password reset). */
function gate_public_pages(): array
{
    return ['login.php', 'forgot-password.php', 'reset-password.php', 'logout.php'];
}

/**
 * Private store: every page except the sign-in screen needs an approved customer login.
 * The admin panel has its own login and is not affected. Runs on every request (bootstrap).
 */
function enforce_store_gate(): void
{
    if (PHP_SAPI === 'cli' || !config('private_store', true) || is_admin_area()) {
        return;
    }
    $rel = ltrim((string)substr((string)($_SERVER['SCRIPT_NAME'] ?? ''), strlen(base_path())), '/');
    if (in_array($rel, gate_public_pages(), true) || current_user()) {
        return;
    }
    header('Cache-Control: no-store');
    if (str_starts_with($rel, 'api/')) {
        json_response(['ok' => false, 'message' => 'Please sign in to continue.'], 401);
    }
    $wanted = safe_local_path(ltrim(substr((string)($_SERVER['REQUEST_URI'] ?? ''), strlen(base_path())), '/'), '');
    if ($wanted !== '' && $wanted !== 'index.php') {
        $_SESSION['after_login'] = $wanted;
    }
    redirect('login.php');
}

// ---- Admin panel accounts (separate table, separate session cookie) ------------
//      Roles: 'admin' (everything) and 'staff' (orders, customers, messages).

function current_admin(): ?array
{
    static $admin = false;
    if ($admin !== false) {
        return $admin;
    }
    $id = is_admin_area() ? (int)($_SESSION['admin_id'] ?? 0) : 0;
    $admin = $id ? db_one('SELECT id, name, email, role, permissions, last_login_at FROM admins WHERE id = ? AND is_active = 1', [$id]) : null;
    if ($id && !$admin) {
        unset($_SESSION['admin_id']);
    }
    return $admin;
}

function is_admin(): bool
{
    $a = current_admin();
    return $a !== null && $a['role'] === 'admin';
}

function is_staff(): bool
{
    return current_admin() !== null;
}

function login_admin(int $adminId): void
{
    session_regenerate_id(true);
    $_SESSION = ['admin_id' => $adminId, '_created' => time(), '_last' => time()];
    db_exec('UPDATE admins SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?', [$adminId]);
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        $_SESSION['after_login'] = safe_local_path(ltrim(substr((string)($_SERVER['REQUEST_URI'] ?? ''), strlen(base_path())), '/'));
        redirect('login.php');
    }
    return $u;
}

/** Styled 403 page (no details about what exists behind it). */
function forbidden_page(string $message = 'You don’t have permission to view this page.'): never
{
    http_response_code(403);
    header('Cache-Control: no-store');
    $pageTitle = 'Access denied';
    require APP_ROOT . '/includes/header.php';
    echo '<section class="section"><div class="container empty-state">' . icon('shield')
       . '<h1>Access denied</h1><p>' . e($message) . '</p>'
       . '<a class="btn btn-primary" href="' . e(url('account.php')) . '">My Account</a></div></section>';
    require APP_ROOT . '/includes/footer.php';
    exit;
}

/** Admin panel pages open to staff and admins. Not signed in → admin login page. */
function require_staff(): array
{
    $a = current_admin();
    if (!$a) {
        $_SESSION['admin_after_login'] = safe_local_path(ltrim(substr((string)($_SERVER['REQUEST_URI'] ?? ''), strlen(base_path())), '/'), 'admin/index.php');
        redirect('admin/login.php');
    }
    return $a;
}

/** Everything a staff member can be allowed to manage. Admins always have all of it. */
function admin_permissions(): array
{
    return [
        'orders'      => ['Orders', 'View orders and change their status'],
        'customers'   => ['Customers', 'See registered customers and their contact details'],
        'messages'    => ['Messages', 'Read and delete Contact Us messages'],
        'products'    => ['Products', 'Edit products, photos, stock and prices'],
        'coupons'     => ['Coupons', 'Create and change coupon codes'],
        'size_charts' => ['Size charts', 'Edit and publish size charts'],
        'subscribers' => ['Subscriber export', 'Download the newsletter e-mail list'],
    ];
}

/** Permission keys a staff row has (cleaned against the known list). */
function admin_permission_list(?array $admin): array
{
    if (!$admin) {
        return [];
    }
    if ($admin['role'] === 'admin') {
        return array_keys(admin_permissions());
    }
    $list = json_decode((string)($admin['permissions'] ?? ''), true);
    return array_values(array_intersect(is_array($list) ? $list : [], array_keys(admin_permissions())));
}

/** Can the signed-in team member manage this area? */
function can(string $permission): bool
{
    return in_array($permission, admin_permission_list(current_admin()), true);
}

/** Admin-panel 403 inside the admin layout. */
function admin_denied(string $title, string $message): never
{
    http_response_code(403);
    if (function_exists('admin_header')) {
        admin_header('Access denied');
        echo '<section class="card empty-state">' . icon('shield') . '<h2>' . e($title) . '</h2>'
           . '<p>' . e($message) . '</p>'
           . '<a class="btn btn-primary" href="' . e(url('admin/index.php')) . '">Back to dashboard</a></section>';
        admin_footer();
        exit;
    }
    forbidden_page($message);
}

/** Pages a staff member may open only if an admin ticked that permission for them. */
function require_permission(string $permission): array
{
    $a = require_staff();
    if (!can($permission)) {
        $label = admin_permissions()[$permission][0] ?? 'this area';
        admin_denied('No access to ' . $label, 'You don’t have permission to manage ' . $label . '. Ask an admin to give you access in Team.');
    }
    return $a;
}

/** Admin-only pages (team management). */
function require_admin(): array
{
    $a = require_staff();
    if ($a['role'] !== 'admin') {
        admin_denied('Admin only', 'Only an admin can change this. Ask an admin if you need access.');
    }
    return $a;
}

function login_user(int $userId): void
{
    session_regenerate_id(true);           // prevent session fixation
    $_SESSION['user_id'] = $userId;
    $_SESSION['_created'] = time();
    unset($_SESSION['_csrf']);             // new token for the new privilege level
    wishlist_merge_session($userId);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000, 'path' => $p['path'], 'domain' => $p['domain'],
            'secure' => $p['secure'], 'httponly' => $p['httponly'], 'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

// ---- Wishlist (session for guests, DB for members) --------------------------

function wishlist_ids(): array
{
    $u = current_user();
    if ($u) {
        return array_map('intval', array_column(db_all('SELECT product_id FROM wishlists WHERE user_id = ?', [(int)$u['id']]), 'product_id'));
    }
    return array_map('intval', $_SESSION['wishlist'] ?? []);
}

function wishlist_toggle(int $productId): bool
{
    $u = current_user();
    if ($u) {
        $exists = db_value('SELECT 1 FROM wishlists WHERE user_id = ? AND product_id = ?', [(int)$u['id'], $productId]);
        if ($exists) {
            db_exec('DELETE FROM wishlists WHERE user_id = ? AND product_id = ?', [(int)$u['id'], $productId]);
            return false;
        }
        db_exec('INSERT INTO wishlists (user_id, product_id) VALUES (?, ?)', [(int)$u['id'], $productId]);
        return true;
    }
    $list = array_map('intval', $_SESSION['wishlist'] ?? []);
    if (in_array($productId, $list, true)) {
        $_SESSION['wishlist'] = array_values(array_diff($list, [$productId]));
        return false;
    }
    $list[] = $productId;
    $_SESSION['wishlist'] = array_slice(array_values(array_unique($list)), -100);
    return true;
}

function wishlist_merge_session(int $userId): void
{
    foreach (array_map('intval', $_SESSION['wishlist'] ?? []) as $pid) {
        if (db_value('SELECT 1 FROM products WHERE id = ?', [$pid]) && !db_value('SELECT 1 FROM wishlists WHERE user_id = ? AND product_id = ?', [$userId, $pid])) {
            db_exec('INSERT INTO wishlists (user_id, product_id) VALUES (?, ?)', [$userId, $pid]);
        }
    }
    unset($_SESSION['wishlist']);
}

// ---- Recently viewed ----------------------------------------------------------

function recently_viewed_push(int $productId): void
{
    $list = array_values(array_diff(array_map('intval', $_SESSION['recent'] ?? []), [$productId]));
    array_unshift($list, $productId);
    $_SESSION['recent'] = array_slice($list, 0, 8);
}

function recently_viewed(int $exclude = 0): array
{
    $ids = array_values(array_diff(array_map('intval', $_SESSION['recent'] ?? []), [$exclude]));
    return $ids ? products_by_ids($ids) : [];
}

// ---- Mail -------------------------------------------------------------------

/** Plain-text mail with header-injection protection. Returns false if mail() is unavailable. */
function send_mail(string $to, string $subject, string $body, ?string $replyTo = null): bool
{
    if (!valid_email($to)) {
        return false;
    }
    // Hostinger: domains/gurajoparis.com/.business-smtp-password (outside public_html).
    $password = getenv('GURAJO_SMTP_PASSWORD');
    if (!$password && PHP_SAPI !== 'cli-server') {
        $path = dirname(APP_ROOT, 2) . '/.business-smtp-password';
        if (@is_file($path)) {
            $password = rtrim((string)@file_get_contents($path), "\r\n");
            if ($password === '') {
                error_log('Mail: SMTP password file unreadable or empty.');
                return false;
            }
        }
    }
    if ($password) {
        require_once __DIR__ . '/phpmailer/Exception.php';
        require_once __DIR__ . '/phpmailer/SMTP.php';
        require_once __DIR__ . '/phpmailer/PHPMailer.php';
        $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
        try {
            $mailer->isSMTP();
            $mailer->Host = 'smtp.hostinger.com';
            $mailer->Port = 465;
            $mailer->SMTPSecure = 'ssl';
            $mailer->SMTPAuth = true;
            $mailer->Timeout = 12;
            $mailer->Username = (string)config('mail_from');
            $mailer->Password = $password;
            $mailer->CharSet = 'UTF-8';
            $mailer->setFrom($mailer->Username, (string)config('app_name'));
            $mailer->addAddress($to);
            if ($replyTo && valid_email($replyTo)) $mailer->addReplyTo($replyTo);
            $mailer->Subject = $subject;
            $mailer->Body = $body;
            return $mailer->send();
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            $code = (int)($mailer->getSMTPInstance()->getError()['smtp_code'] ?? 0);
            error_log('Mail: Hostinger SMTP failed, response code ' . $code);
            return false;
        }
    }
    // Keep existing hosting mail delivery until SMTP is configured.
    $clean = fn(string $s) => str_replace(["\r", "\n"], '', $s);
    $headers = [
        'From: ' . $clean((string)config('app_name')) . ' <' . $clean((string)config('mail_from')) . '>',
        'Content-Type: text/plain; charset=UTF-8',
        'X-Mailer: GurajoB2B',
    ];
    if ($replyTo && valid_email($replyTo)) {
        $headers[] = 'Reply-To: ' . $clean($replyTo);
    }
    if (!function_exists('mail')) {
        error_log('Mail: PHP mail unavailable and SMTP not configured.');
        return false;
    }
    $sent = @mail($clean($to), '=?UTF-8?B?' . base64_encode($clean($subject)) . '?=', $body, implode("\r\n", $headers));
    if (!$sent) error_log('Mail: PHP mail failed to accept the message.');
    return $sent;
}

// ---- Orders -------------------------------------------------------------------

function order_statuses(): array
{
    return [
        'pending'    => 'Pending',
        'confirmed'  => 'Confirmed',
        'processing' => 'Processing',
        'shipped'    => 'Shipped',
        'delivered'  => 'Delivered',
        'cancelled'  => 'Cancelled',
    ];
}

function payment_methods(): array
{
    return [
        'cod'    => ['Cash on Delivery', ''],
        'bank'   => ['Bank Transfer', ''],
    ];
}

// ---- UI ---------------------------------------------------------------------

function icon(string $name, string $class = ''): string
{
    return '<svg class="icon ' . e($class) . '" aria-hidden="true" focusable="false"><use href="#i-' . e($name) . '"></use></svg>';
}

function stars(float $rating): string
{
    $out = '<span class="stars" role="img" aria-label="' . e(number_format($rating, 1)) . ' out of 5">';
    for ($i = 1; $i <= 5; $i++) {
        $out .= icon('star', $rating >= $i - 0.25 ? 'on' : '');
    }
    return $out . '</span>';
}

/** Pagination links that keep the current query string. */
function pagination(int $page, int $pages, string $path = 'shop.php'): string
{
    if ($pages <= 1) {
        return '';
    }
    $q = $_GET;
    $link = function (int $p) use ($q, $path) {
        $q['page'] = $p;
        return e(url($path, $q));
    };
    $html = '<nav class="pagination" aria-label="Pagination">';
    if ($page > 1) {
        $html .= '<a href="' . $link($page - 1) . '" rel="prev" aria-label="Previous page">' . icon('chev-left') . '</a>';
    }
    for ($i = 1; $i <= $pages; $i++) {
        if ($i === 1 || $i === $pages || abs($i - $page) <= 1) {
            $html .= $i === $page
                ? '<span class="current" aria-current="page">' . $i . '</span>'
                : '<a href="' . $link($i) . '">' . $i . '</a>';
        } elseif (abs($i - $page) === 2) {
            $html .= '<span class="gap">…</span>';
        }
    }
    if ($page < $pages) {
        $html .= '<a href="' . $link($page + 1) . '" rel="next" aria-label="Next page">' . icon('chev-right') . '</a>';
    }
    return $html . '</nav>';
}

// ---- WhatsApp -----------------------------------------------------------------

/** Digits-only WhatsApp number with country code; 10-digit Indian numbers get "91". */
function whatsapp_number(string $phone): string
{
    $d = preg_replace('/\D/', '', $phone) ?? '';
    if (strlen($d) === 11 && $d[0] === '0') {
        $d = substr($d, 1);
    }
    if (strlen($d) === 10) {
        $d = '91' . $d;
    }
    return (strlen($d) >= 11 && strlen($d) <= 15) ? $d : '';
}

/** wa.me click-to-chat link (to the business by default) with a pre-filled message. */
function whatsapp_link(string $text = '', ?string $phone = null): string
{
    $num = whatsapp_number($phone ?? (string)config('whatsapp', ''));
    if ($num === '') {
        return '';
    }
    return 'https://wa.me/' . $num . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}
