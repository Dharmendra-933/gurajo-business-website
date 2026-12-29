<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$slug = get_str('slug', 190);
$p = preg_match('/^[a-z0-9\-]{1,190}$/', $slug) ? product_by_slug($slug) : null;
if (!$p) {
    http_response_code(404);
    $pageTitle = 'Product not found';
    require __DIR__ . '/includes/header.php';
    echo '<section class="section"><div class="container empty-state">' . icon('search')
       . '<h1>Product not found</h1>'
       . '<a class="btn btn-primary" href="' . e(url('shop.php')) . '">Browse store</a></div></section>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$user = current_user();
$pid = (int)$p['id'];

// ---- Review submission (POST-redirect-GET) ----
if (is_post() && ($_POST['action'] ?? '') === 'review') {
    require_csrf();
    if (!$user) {
        flash('error', 'Only logged in customers who have purchased this product may leave a review.');
        redirect('product.php', ['slug' => $p['slug']]);
    }
    $bought = db_value("SELECT 1 FROM order_items oi JOIN orders o ON o.id = oi.order_id
                        WHERE o.user_id = ? AND oi.product_id = ? AND o.status <> 'cancelled' LIMIT 1", [(int)$user['id'], $pid]);
    $rating = (int)($_POST['rating'] ?? 0);
    $title = post_str('title', 120);
    $body = post_str('body', 2000);
    if (!$bought) {
        flash('error', 'Only logged in customers who have purchased this product may leave a review.');
    } elseif ($rating < 1 || $rating > 5 || mb_strlen($body) < 10) {
        flash('error', 'Please choose a rating and write at least 10 characters.');
    } elseif (db_value('SELECT 1 FROM reviews WHERE product_id = ? AND user_id = ?', [$pid, (int)$user['id']])) {
        flash('error', 'You have already reviewed this product.');
    } else {
        db_exec('INSERT INTO reviews (product_id, user_id, rating, title, body) VALUES (?, ?, ?, ?, ?)',
            [$pid, (int)$user['id'], $rating, $title, $body]);
        flash('success', 'Your review has been submitted.');
    }
    redirect('product.php', ['slug' => $p['slug']]);
}

recently_viewed_push($pid);
$sizes = product_sizes($pid);
$attrs = json_decode((string)$p['attributes'], true) ?: [];
$reviews = db_all('SELECT r.rating, r.title, r.body, r.created_at, u.name FROM reviews r JOIN users u ON u.id = r.user_id
                   WHERE r.product_id = ? ORDER BY r.created_at DESC LIMIT 50', [$pid]);
$related = related_products($p);
$recent = recently_viewed($pid);
[$prev, $next] = sibling_products($p);
$wish = wishlist_ids();
$off = $user ? discount_pct((int)$p['mrp'], (int)$p['price']) : 0;
$inStock = (int)$p['total_stock'] > 0;
$images = product_images($p);
$cats = categories_with_counts();
$tiers = config('tiers', []);
usort($tiers, fn($a, $b) => $a[0] <=> $b[0]);
$canReview = $user && db_value("SELECT 1 FROM order_items oi JOIN orders o ON o.id = oi.order_id
    WHERE o.user_id = ? AND oi.product_id = ? AND o.status <> 'cancelled' LIMIT 1", [(int)$user['id'], $pid])
    && !db_value('SELECT 1 FROM reviews WHERE product_id = ? AND user_id = ?', [$pid, (int)$user['id']]);
$inCart = [];
foreach (cart_raw() as $k => $q) {
    [$kp, $ks] = array_pad(explode('|', (string)$k, 2), 2, '');
    if ((int)$kp === $pid) {
        $inCart[$ks] = (int)$q;
    }
}

// Category trail: Men > Shorts
$trail = [];
for ($c = $cats[(int)$p['category_id']] ?? null; $c; $c = $c['parent_id'] ? ($cats[(int)$c['parent_id']] ?? null) : null) {
    array_unshift($trail, $c);
}

// Description: first lines without a blank line are bullet points (e.g. the scarf's feature list).
$desc = trim((string)$p['description']);
$descBullets = [];
$descText = $desc;
if (str_contains($desc, "\n\n")) {
    [$bulletBlock, $descText] = explode("\n\n", $desc, 2);
    $descBullets = array_filter(array_map('trim', explode("\n", $bulletBlock)));
}

$variants = colour_variants($p);
$sizeChart = size_chart_for($p);
$waLink = whatsapp_link('Hi, I’m interested in ' . $p['name'] . ' — ' . absolute_url('product.php', ['slug' => $p['slug']]));

$pageTitle = $p['name'];
$pageDescription = $desc !== '' ? mb_strimwidth(str_replace("\n", ' ', $desc), 0, 155, '…') : $p['name'];
$bodyClass = 'page-product';
require __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="product-topbar">
    <nav class="breadcrumb" aria-label="Breadcrumb">
      <a href="<?= e(url('index.php')) ?>">Home</a>
      <?php foreach ($trail as $t): ?>
        <span>/</span><a href="<?= e(url('shop.php', ['cat' => $t['slug']])) ?>"><?= e($t['name']) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="prev-next">
      <?php if ($prev): ?><a href="<?= e(url('product.php', ['slug' => $prev['slug']])) ?>" title="<?= e($prev['name']) ?>" aria-label="Previous product"><?= icon('chev-left') ?></a><?php endif; ?>
      <?php if ($next): ?><a href="<?= e(url('product.php', ['slug' => $next['slug']])) ?>" title="<?= e($next['name']) ?>" aria-label="Next product"><?= icon('chev-right') ?></a><?php endif; ?>
    </div>
  </div>

  <div class="product-layout">
    <div class="gallery<?= count($images) > 1 ? '' : ' no-thumbs' ?>" data-gallery>
      <div class="gallery-main">
        <?php if ($images): foreach ($images as $i => $img): ?>
          <div class="gallery-slide<?= $i === 0 ? ' is-on' : '' ?>" data-slide="<?= $i ?>">
            <img src="<?= e(product_image_url($img)) ?>" alt="<?= e($p['name'] . ($i ? ' — image ' . ($i + 1) : '')) ?>"<?= $i ? ' loading="lazy"' : '' ?> decoding="async">
          </div>
        <?php endforeach; else: ?>
          <div class="gallery-slide is-on" data-slide="0"><?= product_media($p, 'front') ?></div>
        <?php endif; ?>
        <?php if ($off > 0 && $inStock): ?><span class="badge badge-sale badge-float">−<?= $off ?>%</span><?php endif; ?>
        <?php if (!$inStock): ?><span class="badge badge-dark badge-float">Out of stock</span><?php endif; ?>
        <?php if (count($images) > 1): ?>
          <button type="button" class="gallery-nav prev" data-gallery-step="-1" aria-label="Previous image"><?= icon('chev-left') ?></button>
          <button type="button" class="gallery-nav next" data-gallery-step="1" aria-label="Next image"><?= icon('chev-right') ?></button>
        <?php endif; ?>
        <?php if ($images): ?><span class="gallery-zoom-hint" aria-hidden="true"><?= icon('search') ?></span><?php endif; ?>
      </div>
      <?php if (count($images) > 1): ?>
      <div class="gallery-thumbs" role="tablist" aria-label="Product images">
        <?php foreach ($images as $i => $img): ?>
          <button type="button" class="<?= $i === 0 ? 'is-on' : '' ?>" data-thumb="<?= $i ?>" role="tab" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" aria-label="Image <?= $i + 1 ?>">
            <img src="<?= e(product_image_url($img, true)) ?>" alt="" loading="lazy" decoding="async">
          </button>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <div class="product-info">
      <?php if ($trail): ?><p class="eyebrow"><?= e(end($trail)['name']) ?></p><?php endif; ?>
      <h1><?= e($p['name']) ?></h1>
      <div class="product-sub">
        <a href="#reviews"><?= (int)$p['review_count'] > 0 ? stars((float)$p['avg_rating']) . ' ' : '' ?><?= plural((int)$p['review_count'], 'customer review', 'customer reviews') ?></a>
        <span class="dot"></span><span>Sold: <?= number_format((int)$p['sold']) ?></span>
      </div>

      <?php if ($user): ?>
      <div class="product-price">
        <?php if ($off > 0): ?><del><?= e(money((int)$p['mrp'], true)) ?></del><?php endif; ?>
        <strong><?= e(money((int)$p['price'], true)) ?></strong>
        <?php if ($off > 0): ?><span class="save">−<?= $off ?>%</span><?php endif; ?>
      </div>

      <?php else: ?>
        <?= price_enquiry($p) ?>
        <p class="fine">Wholesale prices are available to approved customers.</p>
      <?php endif; ?>

      <?php if (($vtText = value_tiers_text()) !== ''): ?><p class="offer-line"><?= icon('percent') ?> <?= e($vtText) ?></p><?php endif; ?>

      <?php if ($descBullets): ?>
        <ul class="feature-list"><?php foreach ($descBullets as $b): ?><li><?= icon('check') ?> <?= e($b) ?></li><?php endforeach; ?></ul>
      <?php endif; ?>

      <?php if ($variants): ?>
        <div class="colour-switch">
          <p class="colour-switch-label">Colour: <strong><?= e(colour_label($p)) ?></strong> <span class="muted">· <?= count($variants) ?> colours</span></p>
          <div class="colour-switch-list">
            <?php foreach ($variants as $v): $isMe = (int)$v['id'] === $pid; $vOos = (int)$v['total_stock'] <= 0; ?>
              <a class="colour-chip<?= $isMe ? ' is-on' : '' ?><?= $vOos ? ' is-oos' : '' ?>" href="<?= e(product_url($v)) ?>" title="<?= e($v['_colour'] . ($vOos ? ' — out of stock' : '')) ?>"<?= $isMe ? ' aria-current="true"' : '' ?>>
                <?= product_media($v, 'front', true) ?>
                <span class="visually-hidden"><?= e($v['_colour']) ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <form class="matrix-form" action="<?= e(url('api/cart.php')) ?>" method="post" data-matrix
            <?php if ($user): ?>data-price="<?= (int)$p['price'] ?>" data-moq="<?= (int)$p['moq'] ?>"
            data-tiers="<?= e(json_encode($tiers)) ?>" data-currency="<?= e(config('currency')) ?>"<?php endif; ?>>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_matrix">
        <input type="hidden" name="product_id" value="<?= $pid ?>">

        <?php if ($sizeChart): ?>
          <div class="matrix-tools"><button type="button" class="link-btn size-chart-btn" data-open-dialog="size-chart"><?= icon('ruler') ?> Size chart</button></div>
        <?php endif; ?>
        <table class="matrix">
          <thead><tr><th scope="col">Size</th><th scope="col">Stock</th><?php if ($user): ?><th scope="col">Price</th><?php endif; ?><th scope="col">Quantity</th></tr></thead>
          <tbody>
          <?php foreach ($sizes as $s): $stock = (int)$s['stock']; ?>
            <tr class="<?= $stock <= 0 ? 'is-oos' : '' ?>">
              <th scope="row"><?= e($s['size']) ?></th>
              <td>
                <?php if ($stock <= 0): ?><span class="stock stock-out">Out of stock</span>
                <?php else: ?><span class="stock stock-in"><?= $stock ?> in stock</span><?php endif; ?>
                <?php if (!empty($inCart[$s['size']])): ?><span class="in-cart"><?= (int)$inCart[$s['size']] ?> in cart</span><?php endif; ?>
              </td>
              <?php if ($user): ?><td><?= e(money((int)$p['price'], true)) ?></td><?php endif; ?>
              <td>
                <div class="qty">
                  <button type="button" data-step="-1" aria-label="Decrease <?= e($s['size']) ?>"<?= $stock <= 0 ? ' disabled' : '' ?>><?= icon('minus') ?></button>
                  <input type="number" inputmode="numeric" name="qty[<?= e($s['size']) ?>]" value="0" min="0" max="<?= max(0, $stock) ?>"
                         aria-label="Quantity for size <?= e($s['size']) ?>"<?= $stock <= 0 ? ' disabled' : '' ?>>
                  <button type="button" data-step="1" aria-label="Increase <?= e($s['size']) ?>"<?= $stock <= 0 ? ' disabled' : '' ?>><?= icon('plus') ?></button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>

        <div class="matrix-summary">
          <div><span>Items</span><strong data-m-units>0</strong></div>
          <?php if ($user): ?><div><span>Total</span><strong data-m-total><?= e(config('currency')) ?>0</strong></div><?php endif; ?>
          <button type="button" class="link-btn" data-m-clear>Clear all</button>
        </div>
        <p class="matrix-note" data-m-note></p>

        <div class="buy-row">
          <button class="btn btn-primary btn-lg" type="submit" data-m-submit disabled><?= icon('bag') ?> <?= $inStock ? 'Add to cart' : 'Out of stock' ?></button>
          <button type="button" class="btn btn-ghost btn-lg wish-btn wish-inline<?= in_array($pid, $wish, true) ? ' is-on' : '' ?>" data-wish="<?= $pid ?>" aria-pressed="<?= in_array($pid, $wish, true) ? 'true' : 'false' ?>" aria-label="Add to wishlist"><?= icon('heart') ?></button>
        </div>
        <?php if ($user && $waLink !== ''): ?>
          <a class="wa-enquire" href="<?= e($waLink) ?>" target="_blank" rel="noopener noreferrer"><?= icon('whatsapp') ?> Ask about this product on WhatsApp</a>
        <?php endif; ?>
      </form>

      <?php if ($sizeChart): ?>
        <dialog class="modal" id="size-chart" aria-labelledby="size-chart-title">
          <div class="modal-head">
            <h2 id="size-chart-title"><?= e($sizeChart['title']) ?></h2>
            <button type="button" class="icon-btn" data-close-dialog aria-label="Close"><?= icon('close') ?></button>
          </div>
          <?= size_chart_table($sizeChart) ?>
          <?php if (!empty($sizeChart['note'])): ?><p class="fine"><?= e((string)$sizeChart['note']) ?></p><?php endif; ?>
        </dialog>
      <?php endif; ?>

      <ul class="assurance">
        <li><?= icon('shield') ?> Guaranteed SAFE Checkout</li>
        <li><?= icon('truck') ?> Free Worldwide Shipping</li>
        <li><?= icon('award') ?> 100% Guaranteed Satisfaction</li>
        <li><?= icon('refresh') ?> 30 Day Guaranteed Money Back</li>
      </ul>

      <p class="product-meta">SKU: N/A · Categories:
        <?php foreach ($trail as $i => $t): ?><?= $i ? ', ' : '' ?><a href="<?= e(url('shop.php', ['cat' => $t['slug']])) ?>"><?= e($t['name']) ?></a><?php endforeach; ?>
      </p>
    </div>
  </div>

  <div class="tabs" data-tabs>
    <div class="tab-list" role="tablist">
      <?php if ($descText !== ''): ?><button type="button" role="tab" id="tab-desc" aria-controls="panel-desc" aria-selected="true">Description</button><?php endif; ?>
      <button type="button" role="tab" id="tab-info" aria-controls="panel-info" aria-selected="<?= $descText === '' ? 'true' : 'false' ?>">Additional Information</button>
      <button type="button" role="tab" id="tab-reviews" aria-controls="reviews" aria-selected="false">Reviews (<?= count($reviews) ?>)</button>
    </div>

    <?php if ($descText !== ''): ?>
    <div class="tab-panel" id="panel-desc" role="tabpanel" aria-labelledby="tab-desc">
      <p><?= nl2br(e($descText)) ?></p>
    </div>
    <?php endif; ?>

    <div class="tab-panel" id="panel-info" role="tabpanel" aria-labelledby="tab-info"<?= $descText !== '' ? ' hidden' : '' ?>>
      <table class="spec-table">
        <?php foreach ($attrs as $k => $v): ?>
          <tr><th scope="row"><?= e((string)$k) ?></th><td><?= e((string)$v) ?></td></tr>
        <?php endforeach; ?>
      </table>
    </div>

    <div class="tab-panel" id="reviews" role="tabpanel" aria-labelledby="tab-reviews" hidden>
      <?php if (!$reviews): ?>
        <p class="muted">There are no reviews yet.</p>
      <?php endif; ?>
      <div class="review-list">
        <?php foreach ($reviews as $r): ?>
          <article class="review">
            <header><?= stars((float)$r['rating']) ?><strong><?= e((string)$r['title']) ?></strong></header>
            <p><?= nl2br(e($r['body'])) ?></p>
            <footer><?= e($r['name']) ?> · <?= e(fmt_date($r['created_at'])) ?></footer>
          </article>
        <?php endforeach; ?>
      </div>

      <?php if ($canReview): ?>
        <form class="review-form card" method="post" action="<?= e(url('product.php', ['slug' => $p['slug']])) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="review">
          <h3>Add a review</h3>
          <fieldset class="rating-input">
            <legend>Your rating *</legend>
            <?php for ($i = 5; $i >= 1; $i--): ?>
              <input type="radio" id="rate-<?= $i ?>" name="rating" value="<?= $i ?>" required>
              <label for="rate-<?= $i ?>" title="<?= $i ?> stars"><?= icon('star') ?></label>
            <?php endfor; ?>
          </fieldset>
          <div class="field"><label for="r-title">Title</label><input id="r-title" name="title" maxlength="120"></div>
          <div class="field"><label for="r-body">Your review *</label><textarea id="r-body" name="body" rows="4" minlength="10" maxlength="2000" required></textarea></div>
          <button class="btn btn-primary" type="submit">Submit</button>
        </form>
      <?php else: ?>
        <p class="fine">Only logged in customers who have purchased this product may leave a review.</p>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($related): ?>
    <section class="section-tight">
      <div class="section-head"><h2>Related products</h2></div>
      <div class="product-grid"><?php foreach ($related as $rp) echo product_card($rp, $wish); ?></div>
    </section>
  <?php endif; ?>

  <?php if ($recent): ?>
    <section class="section-tight">
      <div class="section-head"><h2>Recently Viewed</h2></div>
      <div class="product-grid"><?php foreach (array_slice($recent, 0, 4) as $rp) echo product_card($rp, $wish); ?></div>
    </section>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
