<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$no = get_str('no', 24);
$order = preg_match('/^GP[0-9A-F]{12}$/', $no)
    ? db_one('SELECT * FROM orders WHERE order_no = ?', [$no])
    : null;

// Owner only — never reveal whether someone else's order exists (team uses the admin panel).
if (!$order || (int)$order['user_id'] !== (int)$user['id']) {
    http_response_code(404);
    flash('error', 'Order not found.');
    redirect('account.php', ['tab' => 'orders']);
}
$items = db_all('SELECT * FROM order_items WHERE order_id = ? ORDER BY id', [(int)$order['id']]);
$methods = payment_methods();
$statuses = order_statuses();
$flow = ['pending', 'confirmed', 'processing', 'shipped', 'delivered'];
$pos = array_search($order['status'], $flow, true);

$pageTitle = 'Order ' . $order['order_no'];
$bodyClass = 'page-order';
require __DIR__ . '/includes/header.php';
?>

<section class="page-hero page-hero-sm">
  <div class="container">
    <nav class="breadcrumb" aria-label="Breadcrumb"><a href="<?= e(url('account.php')) ?>">Account</a><span>/</span><a href="<?= e(url('account.php', ['tab' => 'orders'])) ?>">Orders</a><span>/</span><span aria-current="page"><?= e($order['order_no']) ?></span></nav>
    <h1>Order <?= e($order['order_no']) ?></h1>
    <p class="lead">Placed on <?= e(fmt_date($order['created_at'])) ?> · <span class="status status-<?= e($order['status']) ?>"><?= e($statuses[$order['status']] ?? $order['status']) ?></span></p>
  </div>
</section>

<div class="container order-layout">
  <div>
    <?php if ($order['status'] !== 'cancelled'): ?>
      <ol class="timeline">
        <?php foreach ($flow as $i => $s): ?>
          <li class="<?= $pos !== false && $i <= $pos ? 'done' : '' ?>"><span><?= icon('check') ?></span><?= e($statuses[$s]) ?></li>
        <?php endforeach; ?>
      </ol>
    <?php endif; ?>

    <div class="card">
      <h2>Items</h2>
      <table class="cart-table compact">
        <thead><tr><th>Product</th><th>Size</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
          <tr><td><?= e($it['name']) ?></td><td><?= e($it['size']) ?></td><td><?= (int)$it['qty'] ?></td><td><?= e(money((int)$it['unit_price'])) ?></td><td><?= e(money((int)$it['line_total'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <aside>
    <div class="card">
      <h2>Summary</h2>
      <dl class="totals">
        <div><dt>Subtotal (<?= (int)$order['units'] ?> pcs)</dt><dd><?= e(money((int)$order['subtotal'])) ?></dd></div>
        <?php if ((int)$order['discount']): ?><div class="ok"><dt>Discount (<?= (int)$order['discount_pct'] ?>%)</dt><dd>−<?= e(money((int)$order['discount'])) ?></dd></div><?php endif; ?>
        <?php if ((int)($order['coupon_discount'] ?? 0)): ?><div class="ok"><dt>Coupon <?= e((string)$order['coupon_code']) ?></dt><dd>−<?= e(money((int)$order['coupon_discount'], true)) ?></dd></div><?php endif; ?>
        <div><dt>Shipping</dt><dd><?= (int)$order['shipping'] ? e(money((int)$order['shipping'])) : 'Free' ?></dd></div>
        <?php if ((int)$order['tax']): ?><div><dt>GST</dt><dd><?= e(money((int)$order['tax'], true)) ?></dd></div><?php endif; ?>
        <div class="grand"><dt>Total</dt><dd><?= e(money((int)$order['total'], true)) ?></dd></div>
      </dl>
      <p class="fine">Payment: <?= e($methods[$order['payment_method']][0] ?? $order['payment_method']) ?></p>
    </div>
    <div class="card">
      <h2>Ship to</h2>
      <address>
        <strong><?= e($order['name']) ?></strong><br>
        <?php if ($order['company']): ?><?= e($order['company']) ?><br><?php endif; ?>
        <?= e($order['address']) ?><br><?= e($order['city']) ?>, <?= e($order['state']) ?> <?= e($order['pincode']) ?><br>
        <?= e($order['phone']) ?><br><?= e($order['email']) ?>
        <?php if ($order['gstin']): ?><br>GSTIN: <?= e($order['gstin']) ?><?php endif; ?>
      </address>
    </div>
    <?php if ((int)$order['user_id'] === (int)$user['id']): ?>
      <form method="post" action="<?= e(url('api/cart.php')) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="reorder"><input type="hidden" name="order_no" value="<?= e($order['order_no']) ?>">
        <button class="btn btn-primary btn-block" type="submit"><?= icon('refresh') ?> Buy again</button>
      </form>
    <?php endif; ?>
    <button class="btn btn-ghost btn-block" type="button" data-print><?= icon('box') ?> Print order</button>
    <?php $waHelp = whatsapp_link('Hi, I need help with my order ' . $order['order_no'] . '.'); if ($waHelp !== ''): ?>
      <a class="btn btn-ghost btn-block" href="<?= e($waHelp) ?>" target="_blank" rel="noopener noreferrer"><?= icon('whatsapp') ?> Help on WhatsApp</a>
    <?php endif; ?>
  </aside>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
