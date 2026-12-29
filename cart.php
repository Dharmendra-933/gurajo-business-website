<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$lines = current_user() ? cart_lines() : [];
$t = cart_totals($lines);
$wish = wishlist_ids();
$pageTitle = 'Cart';
$bodyClass = 'page-cart';
require __DIR__ . '/includes/header.php';
?>

<section class="page-hero page-hero-sm">
  <div class="container">
    <nav class="breadcrumb" aria-label="Breadcrumb"><a href="<?= e(url('index.php')) ?>">Home</a><span>/</span><span aria-current="page">Cart</span></nav>
    <h1>Cart</h1>
  </div>
</section>

<div class="container">
<?php if (!$lines): ?>
  <div class="empty-state">
    <?= icon('bag') ?>
    <h2>Your cart is currently empty!</h2>
    <a class="btn btn-primary" href="<?= e(url('shop.php')) ?>">Browse store</a>
  </div>
  <section class="section-tight">
    <div class="section-head"><h2>New in store</h2></div>
    <div class="product-grid"><?php foreach (featured_products('new', 4) as $p) echo product_card($p, $wish); ?></div>
  </section>
<?php else: ?>
  <?php if ($t['issues']): ?>
    <div class="alert alert-warning" role="alert">
      <ul><?php foreach ($t['issues'] as $i): ?><li><?= e($i) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <div class="cart-layout">
    <form class="cart-table-wrap" method="post" action="<?= e(url('api/cart.php')) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_many">
      <table class="cart-table">
        <thead><tr><th scope="col">Product</th><th scope="col">Price</th><th scope="col">Quantity</th><th scope="col">Total</th><th><span class="visually-hidden">Remove</span></th></tr></thead>
        <tbody>
        <?php foreach ($lines as $l): $p = $l['product']; ?>
          <tr>
            <td>
              <div class="cart-item">
                <a class="cart-thumb" href="<?= e(product_url($p)) ?>"><?= product_media($p) ?></a>
                <div>
                  <a class="cart-name" href="<?= e(product_url($p)) ?>"><?= e($p['name']) ?></a>
                  <p class="muted">Size <strong><?= e($l['size']) ?></strong> · <?= e($p['color_name']) ?></p>
                </div>
              </div>
            </td>
            <td data-label="Price"><?= e(money($l['unit_price'], true)) ?></td>
            <td data-label="Qty">
              <div class="qty">
                <button type="button" data-step="-1" aria-label="Decrease"><?= icon('minus') ?></button>
                <input type="number" inputmode="numeric" name="qty[<?= e($l['key']) ?>]" value="<?= (int)$l['qty'] ?>" min="0" max="<?= (int)$l['stock'] ?>" aria-label="Quantity">
                <button type="button" data-step="1" aria-label="Increase"><?= icon('plus') ?></button>
              </div>
            </td>
            <td data-label="Total"><strong><?= e(money($l['line_total'], true)) ?></strong></td>
            <td>
              <button class="icon-btn" type="submit" form="remove-<?= e(md5($l['key'])) ?>" aria-label="Remove <?= e($p['name'] . ' ' . $l['size']) ?>"><?= icon('trash') ?></button>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <div class="cart-actions">
        <a class="btn btn-ghost" href="<?= e(url('shop.php')) ?>"><?= icon('chev-left') ?> Continue shopping</a>
        <div>
          <button class="btn btn-ghost" type="submit" form="clear-cart">Clear cart</button>
          <button class="btn btn-primary" type="submit">Update cart</button>
        </div>
      </div>
    </form>

    <?php foreach ($lines as $l): ?>
      <form id="remove-<?= e(md5($l['key'])) ?>" method="post" action="<?= e(url('api/cart.php')) ?>" hidden>
        <?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="key" value="<?= e($l['key']) ?>">
      </form>
    <?php endforeach; ?>
    <form id="clear-cart" method="post" action="<?= e(url('api/cart.php')) ?>" hidden data-confirm="Remove everything from your cart?">
      <?= csrf_field() ?><input type="hidden" name="action" value="clear">
    </form>

    <aside class="summary card">
      <h2>Cart totals</h2>
      <?php if ($t['coupon_code'] !== ''): ?>
        <div class="coupon-applied<?= $t['coupon'] ? '' : ' is-pending' ?>">
          <span><?= icon('tag') ?> <strong><?= e($t['coupon_code']) ?></strong>
            <?= $t['coupon'] ? '— ' . e(coupon_label($t['coupon'])) : '' ?></span>
          <form method="post" action="<?= e(url('api/cart.php')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="remove_coupon"><button class="link-btn" type="submit">Remove</button></form>
        </div>
        <?php if ($t['coupon_error'] !== ''): ?><p class="coupon-msg"><?= e($t['coupon_error']) ?></p><?php endif; ?>
      <?php else: ?>
        <form class="coupon-form" method="post" action="<?= e(url('api/cart.php')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="apply_coupon">
          <label class="visually-hidden" for="coupon">Coupon code</label>
          <input id="coupon" name="code" placeholder="Coupon code" maxlength="40" autocomplete="off" required>
          <button class="btn btn-ghost" type="submit">Apply</button>
        </form>
      <?php endif; ?>
      <?php if ($t['discount_hint'] !== ''): ?>
        <p class="tier-hint"><?= icon('percent') ?> <?= e($t['discount_hint']) ?></p>
      <?php elseif ($t['discount']): ?>
        <p class="tier-hint is-ok"><?= icon('check') ?> <?= (int)$t['discount_pct'] ?>% order discount applied.</p>
      <?php endif; ?>
      <dl class="totals">
        <div><dt>Items</dt><dd><?= (int)$t['units'] ?></dd></div>
        <div><dt>Subtotal</dt><dd><?= e(money($t['subtotal'], true)) ?></dd></div>
        <?php if ($t['discount']): ?><div class="ok"><dt>Discount (<?= (int)$t['discount_pct'] ?>%)</dt><dd>−<?= e(money($t['discount'], true)) ?></dd></div><?php endif; ?>
        <?php if ($t['coupon']): ?><div class="ok"><dt>Coupon <?= e($t['coupon']['code']) ?></dt><dd>−<?= e(money($t['coupon_discount'], true)) ?></dd></div><?php endif; ?>
        <?php if ($t['shipping']): ?><div><dt>Shipping</dt><dd><?= e(money($t['shipping'], true)) ?></dd></div><?php endif; ?>
        <?php if ((float)config('gst_rate') > 0): ?><div><dt>GST (<?= e((string)config('gst_rate')) ?>%)</dt><dd><?= e(money($t['tax'], true)) ?></dd></div><?php endif; ?>
        <div class="grand"><dt>Total</dt><dd><?= e(money($t['total'], true)) ?></dd></div>
      </dl>
      <?php if ($t['issues']): ?>
        <button class="btn btn-primary btn-block btn-lg" type="button" disabled>Proceed to checkout</button>
      <?php else: ?>
        <a class="btn btn-primary btn-block btn-lg" href="<?= e(url('checkout.php')) ?>">Proceed to checkout <?= icon('arrow-right') ?></a>
      <?php endif; ?>
      <?php if (!$user): ?>
        <p class="muted">Orders require admin approval of your account.
          <a href="<?= e(url('login.php', ['tab' => 'register'])) ?>">Create an account</a> or sign in at checkout.</p>
      <?php endif; ?>
      <p class="secure-note"><?= icon('shield') ?> Guaranteed SAFE Checkout</p>
    </aside>
  </div>
<?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
