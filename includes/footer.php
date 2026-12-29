<?php
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }
$footerCats = categories_with_counts();
?>
</main>

<section class="trust-strip">
  <div class="container trust-single">
    <?= icon('shield') ?>
    <p><strong>100% Secure delivery</strong> without contacting the courier</p>
  </div>
</section>

<section class="newsletter">
  <div class="container newsletter-inner">
    <div>
      <h2>Sign Up for Our Newsletter</h2>
      <p class="muted-light">Leave your email to get all hot deals &amp; news which benefit you most!</p>
    </div>
    <form class="newsletter-form" action="<?= e(url('api/newsletter.php')) ?>" method="post" data-ajax-form>
      <?= csrf_field() ?>
      <label class="visually-hidden" for="nl-email">Email address</label>
      <input id="nl-email" type="email" name="email" placeholder="Your email address" required maxlength="190" autocomplete="email">
      <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
      <button class="btn btn-accent" type="submit">Subscribe</button>
    </form>
  </div>
</section>

<footer class="site-footer">
  <div class="container footer-grid footer-grid-4">
    <div class="footer-brand">
      <a class="logo logo-light" href="<?= e(url('index.php')) ?>">
        <img class="logo-img" src="<?= e(asset('images/logo.webp')) ?>" alt="<?= e(config('app_name')) ?>" width="1536" height="1024">
      </a>
      <p>If you have any question, please contact us at <a href="mailto:<?= e(config('contact.email')) ?>"><?= e(config('contact.email')) ?></a></p>
      <?php if (config('social', [])): ?>
      <div class="socials">
        <?php foreach (config('social', []) as $net => $href): ?>
          <a href="<?= e($href) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e(ucfirst($net)) ?>"><?= icon($net) ?></a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    <div>
      <h3>Shop</h3>
      <ul>
        <?php foreach ($footerCats as $c): if ($c['count'] === 0) continue; ?>
          <li><a href="<?= e(url('shop.php', ['cat' => $c['slug']])) ?>"><?= e($c['name']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div>
      <h3>Quick Links</h3>
      <ul>
        <li><a href="<?= e(url('account.php')) ?>">My Account</a></li>
        <li><a href="<?= e(url('wishlist.php')) ?>">Wishlist</a></li>
        <li><a href="<?= e(url('cart.php')) ?>">Cart</a></li>
        <li><a href="<?= e(url('checkout.php')) ?>">Checkout</a></li>
        <li><a href="<?= e(url('contact.php')) ?>">Contact Us</a></li>
      </ul>
    </div>
    <div class="footer-contact">
      <h3>Store Location</h3>
      <p><?= icon('pin') ?> <?= e(config('contact.address')) ?></p>
      <p><?= icon('phone') ?> <a href="tel:<?= e(config('contact.phone_href')) ?>"><?= e(config('contact.phone')) ?></a></p>
      <p><?= icon('mail') ?> <a href="mailto:<?= e(config('contact.email')) ?>"><?= e(config('contact.email')) ?></a></p>
    </div>
  </div>
  <div class="container footer-bottom">
    <p>© <?= date('Y') ?>, <?= e(config('app_name')) ?>. All rights reserved.</p>
  </div>
</footer>

<?php $waFloat = whatsapp_link('Hi Gurajo Paris, I have a question.'); if ($waFloat !== ''): ?>
<a class="wa-float" href="<?= e($waFloat) ?>" target="_blank" rel="noopener noreferrer" aria-label="Chat with us on WhatsApp"><?= icon('whatsapp-fill') ?><span>Chat with us</span></a>
<?php endif; ?>
<button class="to-top" type="button" aria-label="Back to top" data-to-top hidden><?= icon('arrow-up') ?></button>
<?php if (!current_user() && in_array($bodyClass, ['page-shop', 'page-wishlist', 'page-product', 'page-cart'], true)): ?>
<dialog class="modal auth-popup" id="customer-auth" aria-label="Login or sign up">
  <button type="button" class="icon-btn" data-close-dialog aria-label="Close"><?= icon('close') ?></button>
  <div class="alert alert-error" role="alert" hidden></div>
  <?php
    $popup = true;
    $tab = 'login';
    $loginError = '';
    $regErrors = [];
    $submitted = false;
    require APP_ROOT . '/includes/partials/customer-auth.php';
  ?>
  <div data-auth-success hidden>
    <?php $submitted = true; require APP_ROOT . '/includes/partials/customer-auth.php'; ?>
    <button type="button" class="btn btn-ghost btn-block" data-close-dialog>Continue shopping</button>
  </div>
</dialog>
<?php endif; ?>
</body>
</html>
