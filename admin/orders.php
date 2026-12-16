<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin-layout.php';
require_permission('orders');

$statuses = order_statuses();

if (is_post()) {
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $new = (string)($_POST['status'] ?? '');
    $order = db_one('SELECT id, status, user_id, coupon_code, coupon_discount FROM orders WHERE id = ?', [$id]);
    if (!$order || !isset($statuses[$new])) {
        flash('error', 'Invalid order or status.');
        redirect('admin/orders.php');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Cancelling releases stock; un-cancelling reserves it again.
        if ($new === 'cancelled' && $order['status'] !== 'cancelled') {
            foreach (db_all('SELECT product_id, size, qty FROM order_items WHERE order_id = ?', [$id]) as $it) {
                if ($it['product_id']) {
                    db_exec('UPDATE product_sizes SET stock = stock + ? WHERE product_id = ? AND size = ?', [(int)$it['qty'], (int)$it['product_id'], $it['size']]);
                    db_exec('UPDATE products SET sold = CASE WHEN sold >= ? THEN sold - ? ELSE 0 END WHERE id = ?', [(int)$it['qty'], (int)$it['qty'], (int)$it['product_id']]);
                }
            }
            // Give the coupon use back so the customer can use it again.
            if ($order['coupon_code']) {
                $released = db_exec('DELETE FROM coupon_redemptions WHERE order_id = ?', [$id]);
                if ($released) {
                    db_exec('UPDATE coupons SET used_count = CASE WHEN used_count > 0 THEN used_count - 1 ELSE 0 END WHERE code = ?', [$order['coupon_code']]);
                }
            }
        } elseif ($order['status'] === 'cancelled' && $new !== 'cancelled') {
            foreach (db_all('SELECT product_id, size, qty FROM order_items WHERE order_id = ?', [$id]) as $it) {
                if ($it['product_id'] && db_exec('UPDATE product_sizes SET stock = stock - ? WHERE product_id = ? AND size = ? AND stock >= ?',
                        [(int)$it['qty'], (int)$it['product_id'], $it['size'], (int)$it['qty']]) !== 1) {
                    throw new RuntimeException('stock');
                }
                if ($it['product_id']) {
                    db_exec('UPDATE products SET sold = sold + ? WHERE id = ?', [(int)$it['qty'], (int)$it['product_id']]);
                }
            }
            // Re-opened order keeps its original price, so it counts as a coupon use again.
            if ($order['coupon_code']) {
                $c = db_one('SELECT id FROM coupons WHERE code = ?', [$order['coupon_code']]);
                if ($c && !db_value('SELECT 1 FROM coupon_redemptions WHERE order_id = ?', [$id])) {
                    db_exec('UPDATE coupons SET used_count = used_count + 1 WHERE id = ?', [(int)$c['id']]);
                    db_exec('INSERT INTO coupon_redemptions (coupon_id, user_id, order_id, amount) VALUES (?, ?, ?, ?)',
                        [(int)$c['id'], (int)$order['user_id'], $id, (int)$order['coupon_discount']]);
                }
            }
        }
        db_exec('UPDATE orders SET status = ? WHERE id = ?', [$new, $id]);
        $pdo->commit();
        flash('success', 'Order status updated to ' . $statuses[$new] . '.');
    } catch (RuntimeException $ex) {
        $pdo->rollBack();
        flash('error', 'Not enough stock to re-open this order.');
    }
    redirect('admin/orders.php', ['id' => $id]);
}

$id = get_int('id');
if ($id) {
    $o = db_one('SELECT * FROM orders WHERE id = ?', [$id]);
    if (!$o) {
        flash('error', 'Order not found.');
        redirect('admin/orders.php');
    }
    $items = db_all('SELECT * FROM order_items WHERE order_id = ?', [$id]);
    $methods = payment_methods();
    admin_header('Order ' . $o['order_no']);
    ?>
    <p><a class="link-arrow" href="<?= e(url('admin/orders.php')) ?>"><?= icon('chev-left') ?> All orders</a></p>
    <div class="admin-cols">
      <section class="card">
        <h2>Items</h2>
        <div class="table-scroll"><table class="data-table">
          <thead><tr><th>Product</th><th>Colour</th><th>Size</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead>
          <tbody><?php foreach ($items as $it): ?>
            <tr><td><?= e($it['name']) ?></td><td><?= e((string)$it['color_name']) ?></td><td><?= e($it['size']) ?></td><td><?= (int)$it['qty'] ?></td><td><?= e(money((int)$it['unit_price'])) ?></td><td><?= e(money((int)$it['line_total'])) ?></td></tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <dl class="totals">
          <div><dt>Subtotal (<?= (int)$o['units'] ?> pcs)</dt><dd><?= e(money((int)$o['subtotal'])) ?></dd></div>
          <?php if ((int)$o['discount']): ?><div><dt>Discount (<?= (int)$o['discount_pct'] ?>%)</dt><dd>−<?= e(money((int)$o['discount'])) ?></dd></div><?php endif; ?>
          <?php if ((int)($o['coupon_discount'] ?? 0)): ?><div><dt>Coupon <?= e((string)$o['coupon_code']) ?></dt><dd>−<?= e(money((int)$o['coupon_discount'], true)) ?></dd></div><?php endif; ?>
          <div><dt>Shipping</dt><dd><?= e(money((int)$o['shipping'])) ?></dd></div>
          <div><dt>GST</dt><dd><?= e(money((int)$o['tax'], true)) ?></dd></div>
          <div class="grand"><dt>Total</dt><dd><?= e(money((int)$o['total'], true)) ?></dd></div>
        </dl>
      </section>
      <section>
        <form class="card" method="post" action="<?= e(url('admin/orders.php')) ?>">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
          <h2>Status</h2>
          <div class="field"><select name="status" aria-label="Order status">
            <?php foreach ($statuses as $k => $label): ?><option value="<?= e($k) ?>"<?= $o['status'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select></div>
          <button class="btn btn-primary btn-block" type="submit">Update status</button>
          <p class="fine">Cancelling returns the items to stock.</p>
        </form>
        <div class="card">
          <h2>Customer</h2>
          <address>
            <strong><?= e($o['name']) ?></strong><?= $o['company'] ? '<br>' . e($o['company']) : '' ?><br>
            <?= e($o['address']) ?><br><?= e($o['city']) ?>, <?= e($o['state']) ?> <?= e($o['pincode']) ?><br>
            <a href="tel:<?= e($o['phone']) ?>"><?= e($o['phone']) ?></a><br><a href="mailto:<?= e($o['email']) ?>"><?= e($o['email']) ?></a>
            <?= $o['gstin'] ? '<br>GSTIN: ' . e($o['gstin']) : '' ?>
          </address>
          <p class="fine">Payment: <?= e($methods[$o['payment_method']][0] ?? $o['payment_method']) ?> · Placed <?= e(fmt_date($o['created_at'])) ?></p>
          <?php $waCust = whatsapp_link('Hi ' . $o['name'] . ', your Gurajo Paris order ' . $o['order_no'] . ' is now: ' . ($statuses[$o['status']] ?? $o['status']) . '. Thank you!', (string)$o['phone']); if ($waCust !== ''): ?>
            <a class="btn btn-ghost btn-block" href="<?= e($waCust) ?>" target="_blank" rel="noopener noreferrer"><?= icon('whatsapp') ?> Send status on WhatsApp</a>
          <?php endif; ?>
          <?php if ($o['notes']): ?><p><strong>Notes:</strong> <?= nl2br(e($o['notes'])) ?></p><?php endif; ?>
        </div>
      </section>
    </div>
    <?php
    admin_footer();
    exit;
}

$filter = get_str('status', 20);
$q = get_str('q', 60);
$where = [];
$params = [];
if (isset($statuses[$filter])) { $where[] = 'status = ?'; $params[] = $filter; }
if ($q !== '') {
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $where[] = "(order_no LIKE ? ESCAPE '!' OR name LIKE ? ESCAPE '!' OR company LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!')";
    array_push($params, $like, $like, $like, $like);
}
$orders = db_all('SELECT id, order_no, name, company, email, status, units, total, payment_method, created_at FROM orders'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 200', $params);

admin_header('Orders');
?>
<form class="admin-filter" method="get" action="<?= e(url('admin/orders.php')) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search order no, name, company, e-mail" aria-label="Search orders">
  <select name="status" aria-label="Filter status" data-autosubmit>
    <option value="">All statuses</option>
    <?php foreach ($statuses as $k => $label): ?><option value="<?= e($k) ?>"<?= $filter === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-primary" type="submit">Filter</button>
</form>
<section class="card">
  <?php if (!$orders): ?><p class="muted">No orders found.</p><?php else: ?>
  <div class="table-scroll"><table class="data-table">
    <thead><tr><th>Order</th><th>Date</th><th>Customer</th><th>Payment</th><th>Status</th><th>Units</th><th>Total</th></tr></thead>
    <tbody>
    <?php foreach ($orders as $o): ?>
      <tr>
        <td><a href="<?= e(url('admin/orders.php', ['id' => $o['id']])) ?>"><strong><?= e($o['order_no']) ?></strong></a></td>
        <td><?= e(fmt_date($o['created_at'])) ?></td>
        <td><?= e($o['name']) ?><br><small class="muted"><?= e((string)$o['company']) ?></small></td>
        <td><?= e(strtoupper($o['payment_method'])) ?></td>
        <td><span class="status status-<?= e($o['status']) ?>"><?= e($statuses[$o['status']] ?? $o['status']) ?></span></td>
        <td><?= (int)$o['units'] ?></td>
        <td><?= e(money((int)$o['total'])) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
