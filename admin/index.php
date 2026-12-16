<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin-layout.php';
$me = require_staff();

// Each person only sees figures for the areas they are allowed to manage.
$stats = [];
if (can('orders')) {
    $stats['Revenue'] = money((int)db_value("SELECT COALESCE(SUM(total),0) FROM orders WHERE status <> 'cancelled'"));
    $stats['Orders'] = (int)db_value('SELECT COUNT(*) FROM orders');
    $stats['Pending'] = (int)db_value("SELECT COUNT(*) FROM orders WHERE status = 'pending'");
    $stats['Units sold'] = number_format((int)db_value("SELECT COALESCE(SUM(units),0) FROM orders WHERE status <> 'cancelled'"));
}
if (can('customers')) {
    $stats['Pending approvals'] = (int)db_value("SELECT COUNT(*) FROM users WHERE status = 'pending'");
    $stats['Approved customers'] = (int)db_value("SELECT COUNT(*) FROM users WHERE status = 'approved'");
}
if (can('messages')) {
    $stats['Unread messages'] = (int)db_value('SELECT COUNT(*) FROM messages WHERE is_read = 0');
}
if (can('subscribers')) {
    $stats['Subscribers'] = (int)db_value('SELECT COUNT(*) FROM subscribers');
}
$orders = can('orders') ? db_all('SELECT id, order_no, name, company, status, units, total, created_at FROM orders ORDER BY id DESC LIMIT 8') : null;
$lowStock = can('products') ? db_all('SELECT p.id, p.name, s.size, s.stock FROM product_sizes s JOIN products p ON p.id = s.product_id
                    WHERE p.is_active = 1 AND s.stock < 10 ORDER BY s.stock ASC, p.name LIMIT 12') : null;
$statuses = order_statuses();

admin_header('Dashboard');
?>
<p class="muted">Welcome, <?= e(explode(' ', (string)$me['name'])[0]) ?>.</p>

<?php if (can('customers') && ($awaitingCount = (int)db_value("SELECT COUNT(*) FROM users WHERE status = 'pending'")) > 0): ?>
  <a class="approval-banner" href="<?= e(url('admin/customers.php', ['status' => 'pending'])) ?>"><?= icon('user') ?> <strong><?= plural($awaitingCount, 'new account is', 'new accounts are') ?> waiting for your approval</strong><span>Review now <?= icon('arrow-right') ?></span></a>
<?php endif; ?>

<?php if ($stats): ?>
<div class="stat-grid stat-grid-6">
  <?php foreach ($stats as $label => $v): ?>
    <div class="stat"><span><?= e($label) ?></span><strong><?= e((string)$v) ?></strong></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($orders === null && $lowStock === null && !$stats): ?>
  <section class="card empty-state">
    <?= icon('shield') ?>
    <h2>No areas assigned yet</h2>
    <p>An admin hasn’t given you access to any part of the admin panel. Ask them to tick your permissions in Team.</p>
  </section>
<?php endif; ?>

<div class="admin-cols">
  <?php if ($orders !== null): ?>
  <section class="card">
    <div class="row-between"><h2>Latest orders</h2><a class="link-arrow" href="<?= e(url('admin/orders.php')) ?>">All orders <?= icon('arrow-right') ?></a></div>
    <?php if (!$orders): ?><p class="muted">No orders yet.</p><?php else: ?>
    <div class="table-scroll"><table class="data-table">
      <thead><tr><th>Order</th><th>Customer</th><th>Status</th><th>Units</th><th>Total</th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td><a href="<?= e(url('admin/orders.php', ['id' => $o['id']])) ?>"><strong><?= e($o['order_no']) ?></strong></a><br><small class="muted"><?= e(fmt_date($o['created_at'])) ?></small></td>
          <td><?= e($o['name']) ?><br><small class="muted"><?= e((string)$o['company']) ?></small></td>
          <td><span class="status status-<?= e($o['status']) ?>"><?= e($statuses[$o['status']] ?? $o['status']) ?></span></td>
          <td><?= (int)$o['units'] ?></td>
          <td><?= e(money((int)$o['total'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
  <?php endif; ?>
  <?php if ($lowStock !== null): ?>
  <section class="card">
    <h2>Low stock</h2>
    <?php if (!$lowStock): ?><p class="muted">All sizes well stocked.</p><?php else: ?>
    <ul class="low-list">
      <?php foreach ($lowStock as $l): ?>
        <li><a href="<?= e(url('admin/products.php', ['id' => $l['id']])) ?>"><?= e($l['name']) ?></a><span>Size <?= e($l['size']) ?></span><strong class="<?= (int)$l['stock'] === 0 ? 'neg' : '' ?>"><?= (int)$l['stock'] ?></strong></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</div>
<?php admin_footer(); ?>
