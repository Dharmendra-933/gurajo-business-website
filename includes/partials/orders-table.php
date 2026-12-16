<?php
if (!defined('APP')) { http_response_code(403); exit; }
/** @var array $orders @var array $statuses */
?>
<div class="table-scroll">
<table class="data-table">
  <thead><tr><th>Order</th><th>Date</th><th>Status</th><th>Units</th><th>Total</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($orders as $o): ?>
    <tr>
      <td><strong><?= e($o['order_no']) ?></strong></td>
      <td><?= e(fmt_date($o['created_at'])) ?></td>
      <td><span class="status status-<?= e($o['status']) ?>"><?= e($statuses[$o['status']] ?? $o['status']) ?></span></td>
      <td><?= (int)$o['units'] ?></td>
      <td><?= e(money((int)$o['total'], true)) ?></td>
      <td class="row-actions">
        <a class="link-arrow" href="<?= e(url('order.php', ['no' => $o['order_no']])) ?>">View <?= icon('arrow-right') ?></a>
        <form method="post" action="<?= e(url('api/cart.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="reorder"><input type="hidden" name="order_no" value="<?= e($o['order_no']) ?>"><button class="btn btn-ghost btn-sm" type="submit">Buy again</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
