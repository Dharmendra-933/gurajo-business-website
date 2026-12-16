<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin-layout.php';
require_permission('coupons');

/** "YYYY-MM-DD" from a date input → DB datetime, or null. */
function date_in(string $v, bool $endOfDay): ?string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || !strtotime($v)) {
        return null;
    }
    return $v . ($endOfDay ? ' 23:59:59' : ' 00:00:00');
}

if (is_post()) {
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'toggle' && $id) {
        db_exec('UPDATE coupons SET is_active = 1 - is_active WHERE id = ?', [$id]);
        flash('success', 'Coupon updated.');
        redirect('admin/coupons.php');
    }
    if ($action === 'delete' && $id) {
        if ((int)db_value('SELECT used_count FROM coupons WHERE id = ?', [$id]) > 0) {
            flash('error', 'This coupon has been used on orders, so it can only be switched off, not deleted.');
        } else {
            db_exec('DELETE FROM coupons WHERE id = ?', [$id]);
            flash('success', 'Coupon deleted.');
        }
        redirect('admin/coupons.php');
    }

    $code = coupon_normalize(post_str('code', 40));
    $type = post_str('type', 10) === 'fixed' ? 'fixed' : 'percent';
    $valueRaw = post_str('value', 12);
    $value = $type === 'fixed'
        ? (preg_match('/^\d{1,7}(\.\d{1,2})?$/', $valueRaw) ? (int)round((float)$valueRaw * 100) : 0)
        : (int)$valueRaw;
    $min = preg_match('/^\d{1,7}(\.\d{1,2})?$/', post_str('min_subtotal', 12)) ? (int)round((float)post_str('min_subtotal', 12) * 100) : 0;
    $maxUses = post_str('max_uses', 9) === '' ? null : max(1, (int)post_str('max_uses', 9));
    $perUser = post_str('per_user', 9) === '' ? null : max(1, (int)post_str('per_user', 9));
    $starts = date_in(post_str('starts_at', 10), false);
    $ends = date_in(post_str('ends_at', 10), true);
    $active = empty($_POST['is_active']) ? 0 : 1;

    $errors = [];
    if (strlen($code) < 3) $errors[] = 'Code must be at least 3 letters or numbers (A–Z, 0–9, - or _).';
    if ($type === 'percent' && ($value < 1 || $value > 90)) $errors[] = 'Percentage must be between 1 and 90.';
    if ($type === 'fixed' && $value < 100) $errors[] = 'Fixed discount must be at least ₹1.';
    if ($starts && $ends && strtotime($ends) < strtotime($starts)) $errors[] = 'End date must be after the start date.';
    if (db_value('SELECT 1 FROM coupons WHERE code = ? AND id <> ?', [$code, $id])) $errors[] = 'A coupon with this code already exists.';

    if ($errors) {
        foreach ($errors as $er) flash('error', $er);
        redirect('admin/coupons.php', $id ? ['id' => $id] : ['new' => 1]);
    }
    $vals = [$code, $type, $value, $min, $maxUses, $perUser, $starts, $ends, $active];
    if ($id) {
        db_exec('UPDATE coupons SET code = ?, type = ?, value = ?, min_subtotal = ?, max_uses = ?, per_user = ?, starts_at = ?, ends_at = ?, is_active = ? WHERE id = ?',
            array_merge($vals, [$id]));
    } else {
        db_exec('INSERT INTO coupons (code, type, value, min_subtotal, max_uses, per_user, starts_at, ends_at, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', $vals);
    }
    flash('success', 'Coupon ' . $code . ' saved.');
    redirect('admin/coupons.php');
}

$id = get_int('id');
if ($id || get_str('new') === '1') {
    $c = $id ? db_one('SELECT * FROM coupons WHERE id = ?', [$id]) : null;
    if ($id && !$c) {
        redirect('admin/coupons.php');
    }
    $c = $c ?? ['id' => 0, 'code' => '', 'type' => 'percent', 'value' => 10, 'min_subtotal' => 0, 'max_uses' => null, 'per_user' => 1,
                'starts_at' => null, 'ends_at' => null, 'is_active' => 1, 'used_count' => 0];
    $valueShown = $c['type'] === 'fixed' ? rtrim(rtrim(number_format($c['value'] / 100, 2, '.', ''), '0'), '.') : (string)$c['value'];
    admin_header($id ? 'Edit coupon' : 'New coupon');
    ?>
    <p><a class="link-arrow" href="<?= e(url('admin/coupons.php')) ?>"><?= icon('chev-left') ?> All coupons</a></p>
    <form class="card narrow-admin" method="post" action="<?= e(url('admin/coupons.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
      <div class="field"><label for="c-code">Coupon code *</label><input id="c-code" name="code" class="upper" value="<?= e($c['code']) ?>" required maxlength="40" placeholder="e.g. FIRST10"></div>
      <div class="grid-2">
        <div class="field"><label for="c-type">Discount type</label><select id="c-type" name="type">
          <option value="percent"<?= $c['type'] === 'percent' ? ' selected' : '' ?>>Percentage (%)</option>
          <option value="fixed"<?= $c['type'] === 'fixed' ? ' selected' : '' ?>>Fixed amount (₹)</option>
        </select></div>
        <div class="field"><label for="c-val">Discount value *</label><input id="c-val" name="value" inputmode="decimal" value="<?= e($valueShown) ?>" required></div>
      </div>
      <div class="grid-3">
        <div class="field"><label for="c-min">Minimum order (₹)</label><input id="c-min" name="min_subtotal" inputmode="decimal" value="<?= (int)$c['min_subtotal'] ? e((string)($c['min_subtotal'] / 100)) : '' ?>" placeholder="No minimum"></div>
        <div class="field"><label for="c-max">Total uses allowed</label><input id="c-max" name="max_uses" type="number" min="1" value="<?= e((string)($c['max_uses'] ?? '')) ?>" placeholder="Unlimited"></div>
        <div class="field"><label for="c-per">Uses per customer</label><input id="c-per" name="per_user" type="number" min="1" value="<?= e((string)($c['per_user'] ?? '')) ?>" placeholder="Unlimited"></div>
      </div>
      <div class="grid-2">
        <div class="field"><label for="c-start">Starts</label><input id="c-start" type="date" name="starts_at" value="<?= e($c['starts_at'] ? substr((string)$c['starts_at'], 0, 10) : '') ?>"></div>
        <div class="field"><label for="c-end">Ends</label><input id="c-end" type="date" name="ends_at" value="<?= e($c['ends_at'] ? substr((string)$c['ends_at'], 0, 10) : '') ?>"></div>
      </div>
      <label class="check"><input type="checkbox" name="is_active" value="1"<?= $c['is_active'] ? ' checked' : '' ?>> <span>Active</span></label>
      <?php if ((int)$c['used_count']): ?><p class="fine">Used <?= (int)$c['used_count'] ?> times so far.</p><?php endif; ?>
      <button class="btn btn-primary" type="submit">Save coupon</button>
    </form>
    <?php
    admin_footer();
    exit;
}

$coupons = db_all('SELECT c.*, (SELECT COALESCE(SUM(amount),0) FROM coupon_redemptions r WHERE r.coupon_id = c.id) AS saved FROM coupons c ORDER BY c.id DESC');
admin_header('Coupons');
?>
<div class="admin-filter"><a class="btn btn-primary" href="<?= e(url('admin/coupons.php', ['new' => 1])) ?>"><?= icon('plus') ?> New coupon</a></div>
<section class="card">
  <?php if (!$coupons): ?>
    <p class="muted">No coupons yet. Create one (for example <strong>FIRST10</strong> for 10% off) and share the code with customers.</p>
  <?php else: ?>
  <div class="table-scroll"><table class="data-table">
    <thead><tr><th>Code</th><th>Discount</th><th>Minimum</th><th>Used</th><th>Valid</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($coupons as $c):
        $expired = $c['ends_at'] && strtotime((string)$c['ends_at']) < time(); ?>
      <tr>
        <td><a href="<?= e(url('admin/coupons.php', ['id' => $c['id']])) ?>"><strong><?= e($c['code']) ?></strong></a></td>
        <td><?= e(coupon_label($c)) ?></td>
        <td><?= (int)$c['min_subtotal'] ? e(money((int)$c['min_subtotal'])) : '—' ?></td>
        <td><?= (int)$c['used_count'] ?><?= $c['max_uses'] !== null ? ' / ' . (int)$c['max_uses'] : '' ?><?= (int)$c['saved'] ? '<br><small class="muted">' . e(money((int)$c['saved'])) . ' given</small>' : '' ?></td>
        <td><small><?= $c['starts_at'] ? e(fmt_date((string)$c['starts_at'])) : 'Now' ?> → <?= $c['ends_at'] ? e(fmt_date((string)$c['ends_at'])) : 'No end' ?></small></td>
        <td><?= $expired ? '<span class="status status-cancelled">Expired</span>' : ((int)$c['is_active'] ? '<span class="status status-delivered">Active</span>' : '<span class="status">Off</span>') ?></td>
        <td class="row-actions">
          <form method="post" action="<?= e(url('admin/coupons.php')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="toggle"><button class="btn btn-ghost btn-sm" type="submit"><?= (int)$c['is_active'] ? 'Switch off' : 'Switch on' ?></button></form>
          <?php if (!(int)$c['used_count']): ?>
          <form method="post" action="<?= e(url('admin/coupons.php')) ?>" data-confirm="Delete coupon <?= e($c['code']) ?>?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-ghost btn-sm" type="submit">Delete</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_footer(); ?>
