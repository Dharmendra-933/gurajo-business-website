<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

/** Parse "productId|size" cart keys from user input. */
function parse_key(string $key): ?array
{
    if (!preg_match('/^(\d{1,9})\|([A-Za-z0-9 ]{1,10})$/', $key, $m)) {
        return null;
    }
    return [(int)$m[1], $m[2]];
}

function respond(bool $ok, string $message, string $fallback = 'cart.php'): never
{
    if (is_ajax()) {
        json_response(['ok' => $ok, 'message' => $message, 'cart' => cart_summary()], $ok ? 200 : 422);
    }
    if ($message !== '') {
        flash($ok ? 'success' : 'error', $message);
    }
    redirect($fallback);
}

if (!is_post()) {
    json_response(['ok' => true, 'cart' => cart_summary()]);
}

require_csrf();
if (rate_limited('cart:' . session_id(), 120, 60)) {
    respond(false, 'Too many requests — please slow down.');
}
rate_hit('cart:' . session_id());

$action = (string)($_POST['action'] ?? '');

if (in_array($action, ['add_matrix', 'update', 'update_many', 'reorder', 'apply_coupon'], true) && !current_user()) {
    if (is_ajax()) json_response(['ok' => false, 'message' => 'Please sign in with an approved account.'], 401);
    redirect('login.php');
}

switch ($action) {
    case 'add_matrix':
        $pid = (int)($_POST['product_id'] ?? 0);
        $qtys = $_POST['qty'] ?? [];
        if ($pid <= 0 || !is_array($qtys)) {
            respond(false, 'Invalid request.');
        }
        $added = 0;
        $notes = [];
        foreach (array_slice($qtys, 0, 20, true) as $size => $q) {
            $size = (string)$size;
            $q = is_numeric($q) ? (int)$q : 0;
            if ($q <= 0 || !preg_match('/^[A-Za-z0-9 ]{1,10}$/', $size)) {
                continue;
            }
            $before = (int)(cart_raw()[cart_key($pid, $size)] ?? 0);
            [$ok, $msg, $final] = cart_set($pid, $size, $q, true);
            $added += max(0, $final - $before);
            if ($msg !== '' && (!$ok || $final > 0)) {
                $notes[] = $msg;
            }
        }
        if ($added === 0) {
            respond(false, $notes ? implode(' ', $notes) : 'Enter a quantity for at least one size.', 'shop.php');
        }
        respond(true, trim(plural($added, 'piece', 'pieces') . ' added to your cart. ' . implode(' ', $notes)));

    case 'update':
        $parsed = parse_key((string)($_POST['key'] ?? ''));
        if (!$parsed) {
            respond(false, 'Invalid item.');
        }
        $qty = (int)($_POST['qty'] ?? 0);
        [$ok, $msg] = cart_set($parsed[0], $parsed[1], max(0, $qty));
        respond($ok, $msg);

    case 'update_many':
        $qtys = $_POST['qty'] ?? [];
        if (!is_array($qtys)) {
            respond(false, 'Invalid request.');
        }
        $notes = [];
        foreach (array_slice($qtys, 0, CART_MAX_LINES, true) as $key => $q) {
            $parsed = parse_key((string)$key);
            if ($parsed) {
                [, $msg] = cart_set($parsed[0], $parsed[1], max(0, (int)$q));
                if ($msg !== '' && $msg !== 'Removed from your order.') {
                    $notes[] = $msg;
                }
            }
        }
        respond(true, $notes ? implode(' ', $notes) : 'Cart updated.');

    case 'remove':
        $parsed = parse_key((string)($_POST['key'] ?? ''));
        if ($parsed) {
            cart_set($parsed[0], $parsed[1], 0);
        }
        respond(true, 'Item removed.');

    case 'reorder':
        // "Buy again": copy a past order (owned by the signed-in customer) into the cart.
        $user = current_user();
        $no = (string)($_POST['order_no'] ?? '');
        $order = ($user && preg_match('/^GP[0-9A-F]{12}$/', $no))
            ? db_one('SELECT id FROM orders WHERE order_no = ? AND user_id = ?', [$no, (int)$user['id']])
            : null;
        if (!$order) {
            respond(false, 'Order not found.', 'account.php');
        }
        $added = 0;
        $skipped = [];
        foreach (db_all('SELECT product_id, name, size, qty FROM order_items WHERE order_id = ? ORDER BY id', [(int)$order['id']]) as $it) {
            if (!$it['product_id']) {
                $skipped[] = $it['name'] . ' (' . $it['size'] . ')';
                continue;
            }
            $before = (int)(cart_raw()[cart_key((int)$it['product_id'], (string)$it['size'])] ?? 0);
            [$ok, , $final] = cart_set((int)$it['product_id'], (string)$it['size'], (int)$it['qty'], true);
            $got = max(0, $final - $before);
            $added += $got;
            if (!$ok || $got < (int)$it['qty']) {
                $skipped[] = $it['name'] . ' (' . $it['size'] . ')' . ($got ? ' — only ' . $got . ' available' : ' — out of stock');
            }
        }
        if (!$added) {
            respond(false, 'None of the items from this order are in stock right now.', 'account.php?tab=orders');
        }
        respond(true, plural($added, 'piece', 'pieces') . ' added to your cart.' . ($skipped ? ' Not fully available: ' . implode('; ', $skipped) . '.' : ''));

    case 'apply_coupon':
        // Brute-force protection: 10 attempts per 10 minutes per visitor.
        $bucket = 'coupon:' . client_ip();
        if (rate_limited($bucket, 10, 600)) {
            respond(false, 'Too many coupon attempts. Please wait a few minutes.');
        }
        rate_hit($bucket);
        $c = coupon_find((string)($_POST['code'] ?? ''));
        if (!$c) {
            respond(false, 'That coupon code is not valid.');
        }
        $t = cart_totals(cart_lines());
        $problem = coupon_problem($c, $t['subtotal'] - $t['discount'], current_user());
        if ($problem !== null && !str_starts_with($problem, 'Add ')) {
            respond(false, $problem);
        }
        $_SESSION['coupon'] = $c['code'];
        respond(true, $problem ?? ('Coupon ' . $c['code'] . ' applied — ' . coupon_label($c) . '.'));

    case 'remove_coupon':
        unset($_SESSION['coupon']);
        respond(true, 'Coupon removed.');

    case 'clear':
        cart_clear();
        respond(true, 'Your cart is currently empty!');

    default:
        respond(false, 'Unknown action.');
}
