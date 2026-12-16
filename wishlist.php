<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$ids = wishlist_ids();
$items = products_by_ids(array_reverse($ids));
$pageTitle = 'Wishlist';
$bodyClass = 'page-wishlist';
require __DIR__ . '/includes/header.php';
?>
<section class="page-hero page-hero-sm">
  <div class="container">
    <nav class="breadcrumb" aria-label="Breadcrumb"><a href="<?= e(url('index.php')) ?>">Home</a><span>/</span><span aria-current="page">Wishlist</span></nav>
    <h1>Wishlist</h1>
    
  </div>
</section>
<div class="container">
  <?php if (!$items): ?>
    <div class="empty-state">
      <?= icon('heart') ?>
      <h2>No products added to the wishlist</h2>
      <a class="btn btn-primary" href="<?= e(url('shop.php')) ?>">Browse store</a>
    </div>
  <?php else: ?>
    <div class="product-grid" data-wishlist-page>
      <?php foreach ($items as $p) echo product_card($p, $ids); ?>
    </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
