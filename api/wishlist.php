<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

if (!is_post()) {
    json_response(['ok' => false, 'message' => 'Method not allowed'], 405);
}
require_csrf();
if (rate_limited('wish:' . session_id(), 60, 60)) {
    json_response(['ok' => false, 'message' => 'Too many requests.'], 429);
}
rate_hit('wish:' . session_id());

$pid = (int)($_POST['product_id'] ?? 0);
if ($pid <= 0 || !db_value('SELECT 1 FROM products WHERE id = ? AND is_active = 1', [$pid])) {
    json_response(['ok' => false, 'message' => 'Product not found.'], 404);
}
$on = wishlist_toggle($pid);

if (!is_ajax()) {
    flash('success', $on ? 'Saved to your wishlist.' : 'Removed from your wishlist.');
    redirect('wishlist.php');
}
json_response(['ok' => true, 'on' => $on, 'count' => count(wishlist_ids()),
    'message' => $on ? 'Saved to your wishlist.' : 'Removed from your wishlist.']);
