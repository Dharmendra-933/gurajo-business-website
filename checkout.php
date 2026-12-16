<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$lines = cart_lines();
$t = cart_totals($lines);

if (!$lines) {
    flash('info', 'Your cart is currently empty!');
    redirect('cart.php');
}
if ($t['issues']) {
    redirect('cart.php');
}

$fields = ['name', 'company', 'gstin', 'email', 'phone', 'address', 'city', 'state', 'pincode', 'notes', 'payment'];
$errors = [];
$methods = payment_methods();
$states = ['Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chhattisgarh', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh',
    'Jharkhand', 'Karnataka', 'Kerala', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha',
    'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal',
    'Andaman and Nicobar Islands', 'Chandigarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Jammu and Kashmir',
    'Ladakh', 'Lakshadweep', 'Puducherry'];

if (is_post()) {
    require_csrf();
    $in = [
        'name'    => post_str('name', 120),
        'company' => post_str('company', 160),
        'gstin'   => '',
        'email'   => strtolower(post_str('email', 190)),
        'phone'   => post_str('phone', 20),
        'address' => post_str('address', 255),
        'city'    => post_str('city', 80),
        'state'   => post_str('state', 80),
        'pincode' => post_str('pincode', 10),
        'notes'   => post_str('notes', 1000),
        'payment' => post_str('payment', 20),
    ];
    if (mb_strlen($in['name']) < 2) $errors['name'] = 'Enter the contact name.';
    if (!valid_email($in['email'])) $errors['email'] = 'Enter a valid e-mail address.';
    if (!valid_phone($in['phone'])) $errors['phone'] = 'Enter a valid phone number.';
    if (mb_strlen($in['address']) < 5) $errors['address'] = 'Enter the delivery address.';
    if (mb_strlen($in['city']) < 2) $errors['city'] = 'Enter the city.';
    if (!in_array($in['state'], $states, true)) $errors['state'] = 'Choose a state.';
    if (!valid_pincode($in['pincode'])) $errors['pincode'] = 'Enter a 6-digit PIN code.';
    if (!isset($methods[$in['payment']])) $errors['payment'] = 'Choose a payment method.';

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            // Re-price inside the transaction and atomically reserve stock.
            $lines = cart_lines();
            $t = cart_totals($lines);
            if (!$lines || $t['issues']) {
                throw new RuntimeException('cart_changed');
            }
            foreach ($lines as $l) {
                $n = db_exec('UPDATE product_sizes SET stock = stock - ? WHERE product_id = ? AND size = ? AND stock >= ?',
                    [$l['qty'], (int)$l['product']['id'], $l['size'], $l['qty']]);
                if ($n !== 1) {
                    throw new RuntimeException('stock');
                }
                db_exec('UPDATE products SET sold = sold + ? WHERE id = ?', [$l['qty'], (int)$l['product']['id']]);
            }
            // Claim one coupon use atomically (fails if the last use was just taken).
            if ($t['coupon']) {
                $claimed = db_exec('UPDATE coupons SET used_count = used_count + 1 WHERE id = ? AND is_active = 1 AND (max_uses IS NULL OR used_count < max_uses)',
                    [(int)$t['coupon']['id']]);
                if ($claimed !== 1) {
                    throw new RuntimeException('coupon');
                }
            }
            $orderNo = 'GP' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
            db_exec('INSERT INTO orders (order_no, user_id, status, units, subtotal, discount, discount_pct, shipping, tax, total, payment_method,
                     name, company, gstin, email, phone, address, city, state, pincode, notes, coupon_code, coupon_discount)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $orderNo, (int)$user['id'], 'pending', $t['units'], $t['subtotal'], $t['discount'], $t['discount_pct'], $t['shipping'], $t['tax'], $t['total'],
                $in['payment'], $in['name'], $in['company'] ?: null, $in['gstin'] ?: null, $in['email'], $in['phone'], $in['address'],
                $in['city'], $in['state'], $in['pincode'], $in['notes'] ?: null,
                $t['coupon'] ? $t['coupon']['code'] : null, (int)$t['coupon_discount'],
            ]);
            $orderId = db_insert_id();
            if ($t['coupon']) {
                db_exec('INSERT INTO coupon_redemptions (coupon_id, user_id, order_id, amount) VALUES (?, ?, ?, ?)',
                    [(int)$t['coupon']['id'], (int)$user['id'], $orderId, (int)$t['coupon_discount']]);
            }
            foreach ($lines as $l) {
                db_exec('INSERT INTO order_items (order_id, product_id, name, color_name, size, qty, unit_price, line_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$orderId, (int)$l['product']['id'], $l['product']['name'], $l['product']['color_name'], $l['size'], $l['qty'], $l['unit_price'], $l['line_total']]);
            }
            // Remember address for next time
            db_exec('UPDATE users SET company = COALESCE(company, ?), gstin = COALESCE(gstin, ?), phone = COALESCE(phone, ?),
                     address = ?, city = ?, state = ?, pincode = ? WHERE id = ?',
                [$in['company'] ?: null, $in['gstin'] ?: null, $in['phone'], $in['address'], $in['city'], $in['state'], $in['pincode'], (int)$user['id']]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            if (!in_array($ex->getMessage(), ['stock', 'cart_changed', 'coupon'], true)) {
                throw $ex;
            }
            if ($ex->getMessage() === 'coupon') {
                unset($_SESSION['coupon']);
                flash('error', 'That coupon has just reached its usage limit and was removed. Please review your cart.');
            } else {
                flash('error', 'Stock changed while you were checking out. Please review your cart.');
            }
            redirect('cart.php');
        }

        cart_clear();
        unset($_SESSION['coupon']);
        $body = "Thank you for your order {$orderNo}.\n\nUnits: {$t['units']}\nTotal: " . money($t['total'], true)
              . "\nPayment: " . $methods[$in['payment']][0] . "\n\nTrack it at " . absolute_url('order.php', ['no' => $orderNo]) . "\n\n— Gurajo Paris Business";
        send_mail($in['email'], 'Order received: ' . $orderNo, $body);
        send_mail((string)config('admin_email'), 'New order ' . $orderNo, $body . "\n\nCustomer: {$in['name']} ({$in['email']})");
        flash('success', 'Order placed — thank you! We’ll confirm dispatch shortly.');
        redirect('order.php', ['no' => $orderNo]);
    }
    remember_old($fields);
}

$val = function (string $k) use ($user): string {
    $o = old($k);
    if ($o !== '') return $o;
    return (string)($user[$k] ?? '');
};

$pageTitle = 'Checkout';
$bodyClass = 'page-checkout';
require __DIR__ . '/includes/header.php';
$err = fn(string $k) => isset($errors[$k]) ? '<p class="field-error" id="err-' . e($k) . '">' . e($errors[$k]) . '</p>' : '';
$inv = fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="err-' . e($k) . '"' : '';
?>

<section class="page-hero page-hero-sm">
  <div class="container">
    <nav class="breadcrumb" aria-label="Breadcrumb"><a href="<?= e(url('cart.php')) ?>">Cart</a><span>/</span><span aria-current="page">Checkout</span></nav>
    <h1>Checkout</h1>
  </div>
</section>

<div class="container">
  <?php if ($errors): ?><div class="alert alert-error" role="alert">Please correct the highlighted fields.</div><?php endif; ?>
  <form class="checkout-layout" method="post" action="<?= e(url('checkout.php')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="checkout-main">
      <fieldset class="card">
        <legend><span>1</span> Billing details</legend>
        <div class="grid-2">
          <div class="field"><label for="name">Contact name *</label><input id="name" name="name" value="<?= e($val('name')) ?>" required maxlength="120" autocomplete="name"<?= $inv('name') ?>><?= $err('name') ?></div>
          <div class="field"><label for="company">Company name <small>(optional)</small></label><input id="company" name="company" value="<?= e($val('company')) ?>" maxlength="160" autocomplete="organization"></div>
          <div class="field"><label for="email">E-mail *</label><input id="email" type="email" name="email" value="<?= e($val('email')) ?>" required maxlength="190" autocomplete="email"<?= $inv('email') ?>><?= $err('email') ?></div>
          <div class="field"><label for="phone">Phone *</label><input id="phone" type="tel" name="phone" value="<?= e($val('phone')) ?>" required maxlength="20" autocomplete="tel"<?= $inv('phone') ?>><?= $err('phone') ?></div>
        </div>
      </fieldset>

      <fieldset class="card">
        <legend><span>2</span> Shipping address</legend>
        <div class="field"><label for="address">Street address *</label><input id="address" name="address" value="<?= e($val('address')) ?>" required maxlength="255" autocomplete="street-address"<?= $inv('address') ?>><?= $err('address') ?></div>
        <div class="grid-3">
          <div class="field"><label for="city">City *</label><input id="city" name="city" value="<?= e($val('city')) ?>" required maxlength="80" autocomplete="address-level2"<?= $inv('city') ?>><?= $err('city') ?></div>
          <div class="field"><label for="state">State *</label>
            <select id="state" name="state" required<?= $inv('state') ?>>
              <option value="">Select state</option>
              <?php foreach ($states as $s): ?><option<?= $val('state') === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
            </select><?= $err('state') ?></div>
          <div class="field"><label for="pincode">PIN code *</label><input id="pincode" name="pincode" value="<?= e($val('pincode')) ?>" required maxlength="6" inputmode="numeric" autocomplete="postal-code"<?= $inv('pincode') ?>><?= $err('pincode') ?></div>
        </div>
        <div class="field"><label for="notes">Order notes <small>(optional)</small></label><textarea id="notes" name="notes" rows="3" maxlength="1000" placeholder="Notes about your order"><?= e(old('notes')) ?></textarea></div>
      </fieldset>

      <fieldset class="card">
        <legend><span>3</span> Payment</legend>
        <div class="pay-options">
          <?php $chosen = old('payment', 'cod'); foreach ($methods as $k => [$label, $desc]): ?>
            <label class="pay-option">
              <input type="radio" name="payment" value="<?= e($k) ?>"<?= $chosen === $k ? ' checked' : '' ?>>
              <span><strong><?= e($label) ?></strong><small><?= e($desc) ?></small></span>
            </label>
          <?php endforeach; ?>
        </div>
        <?= $err('payment') ?>
      </fieldset>
    </div>

    <aside class="summary card">
      <h2>Your order</h2>
      <ul class="summary-lines">
        <?php foreach ($lines as $l): ?>
          <li><span class="sum-thumb"><?= product_media($l['product']) ?></span><span><?= e($l['product']['name']) ?> <small>Size <?= e($l['size']) ?> × <?= (int)$l['qty'] ?></small></span><strong><?= e(money($l['line_total'], true)) ?></strong></li>
        <?php endforeach; ?>
      </ul>
      <dl class="totals">
        <div><dt>Subtotal (<?= (int)$t['units'] ?> pcs)</dt><dd><?= e(money($t['subtotal'])) ?></dd></div>
        <?php if ($t['discount']): ?><div class="ok"><dt>Discount (<?= (int)$t['discount_pct'] ?>%)</dt><dd>−<?= e(money($t['discount'])) ?></dd></div><?php endif; ?>
        <?php if ($t['coupon']): ?><div class="ok"><dt>Coupon <?= e($t['coupon']['code']) ?></dt><dd>−<?= e(money($t['coupon_discount'], true)) ?></dd></div><?php endif; ?>
        <div><dt>Shipping</dt><dd><?= $t['shipping'] ? e(money($t['shipping'])) : 'Free' ?></dd></div>
        <?php if ((float)config('gst_rate') > 0): ?><div><dt>GST (<?= e((string)config('gst_rate')) ?>%)</dt><dd><?= e(money($t['tax'], true)) ?></dd></div><?php endif; ?>
        <div class="grand"><dt>Total</dt><dd><?= e(money($t['total'], true)) ?></dd></div>
      </dl>
      <button class="btn btn-primary btn-block btn-lg" type="submit" data-once>Place order <?= icon('arrow-right') ?></button>
      <p class="secure-note"><?= icon('shield') ?> Guaranteed SAFE Checkout</p>
    </aside>
  </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
