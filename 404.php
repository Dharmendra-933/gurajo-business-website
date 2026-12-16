<?php
declare(strict_types=1);
if (!defined('APP')) {
    require __DIR__ . '/includes/bootstrap.php';
}
http_response_code(404);
$pageTitle = 'Page not found';
require __DIR__ . '/includes/header.php';
?>
<section class="section">
  <div class="container empty-state">
    <p class="big-404">404</p>
    <h1>Page not found</h1>
    <div class="hero-actions center">
      <a class="btn btn-primary" href="<?= e(url('shop.php')) ?>">Browse store</a>
      <a class="btn btn-ghost" href="<?= e(url('index.php')) ?>">Home</a>
    </div>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
