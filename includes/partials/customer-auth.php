<?php if (!defined('APP')) exit; ?>
<div class="gate-card">
  <?php if ($submitted): ?>
    <div class="gate-done">
      <?= icon('check') ?>
      <h1>Account request received</h1>
      <p class="alert alert-error" data-signup-mail-error<?= empty($emailFailed) ? ' hidden' : '' ?>>Your request was saved, but we could not send the confirmation email. Please contact our team if you need help.</p>
      <p>Your account is pending admin approval. We will email you when your account is approved. You can then sign in and place orders.</p>
      <a class="btn btn-primary btn-block" href="<?= e(url('login.php')) ?>">Back to sign in</a>
    </div>
  <?php else: ?>
    <div class="gate-tabs" role="tablist">
      <a href="<?= e(url('login.php')) ?>" role="tab" aria-selected="<?= $tab === 'login' ? 'true' : 'false' ?>"<?= $tab === 'login' ? ' class="is-on"' : '' ?>>Login</a>
      <a href="<?= e(url('login.php', ['tab' => 'register'])) ?>" role="tab" aria-selected="<?= $tab === 'register' ? 'true' : 'false' ?>"<?= $tab === 'register' ? ' class="is-on"' : '' ?>>Sign Up</a>
    </div>

    <?php if ($popup || $tab === 'login'): ?>
    <div data-auth-panel="login">
      <h1>Welcome back</h1>
      <p class="muted">Sign in with an approved account to view wholesale prices and place orders. New customers can create an account for admin review.</p>
      <?php if ($loginError !== ''): ?><div class="alert alert-error" role="alert"><?= e($loginError) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('login.php')) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="login">
        <div class="field"><label for="g-email">E-mail</label><input id="g-email" type="email" name="email" value="<?= e(post_str('email', 190)) ?>" required maxlength="190" autocomplete="username"></div>
        <div class="field"><label for="g-pass">Password</label>
          <div class="pw-wrap"><input id="g-pass" type="password" name="password" required maxlength="256" autocomplete="current-password"><button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password"><?= icon('eye') ?></button></div>
        </div>
        <div class="row-between gate-row"><span></span><a href="<?= e(url('forgot-password.php')) ?>">Forgot password?</a></div>
        <button class="btn btn-primary btn-block btn-lg" type="submit">Sign in</button>
      </form>
      <p class="gate-switch">New here? <a href="<?= e(url('login.php', ['tab' => 'register'])) ?>">Create an account</a></p>
    </div>
    <?php endif; ?>
    <?php if ($popup || $tab === 'register'): ?>
    <div data-auth-panel="register"<?= $popup ? ' hidden' : '' ?>>
      <h1>Create your account</h1>
      <p class="muted">Create your business account to start shopping. Once an admin approves your account, you can view wholesale prices and place orders. We will notify you by email.</p>
      <?php if ($regErrors): ?>
        <div class="alert alert-error" role="alert"><ul><?php foreach ($regErrors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
      <?php endif; ?>
      <form method="post" action="<?= e(url('login.php', ['tab' => 'register'])) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="register">
        <input type="text" name="signup_extra" class="hp" hidden tabindex="-1" autocomplete="off" aria-hidden="true">
        <div class="grid-2">
          <div class="field"><label for="r-name">Full name *</label><input id="r-name" name="name" value="<?= e(post_str('name', 120)) ?>" required maxlength="120" autocomplete="name"></div>
          <div class="field"><label for="r-company">Business / shop name *</label><input id="r-company" name="company" value="<?= e(post_str('company', 160)) ?>" required maxlength="160" autocomplete="organization"></div>
          <div class="field"><label for="r-phone">Phone *</label><input id="r-phone" type="tel" name="phone" value="<?= e(post_str('phone', 20)) ?>" required maxlength="20" autocomplete="tel"></div>
          <div class="field"><label for="r-city">City *</label><input id="r-city" name="city" value="<?= e(post_str('city', 80)) ?>" required maxlength="80" autocomplete="address-level2"></div>
        </div>
        <div class="field"><label for="r-gst">GSTIN <small>(optional)</small></label><input id="r-gst" name="gstin" class="upper" value="<?= e(post_str('gstin', 15)) ?>" maxlength="15" placeholder="06ABCDE1234F1Z5"></div>
        <div class="field"><label for="r-email">E-mail *</label><input id="r-email" type="email" name="email" value="<?= e(post_str('email', 190)) ?>" required maxlength="190" autocomplete="email"></div>
        <div class="grid-2">
          <div class="field"><label for="r-pass">Password *</label><input id="r-pass" type="password" name="password" required minlength="10" maxlength="256" autocomplete="new-password" data-strength></div>
          <div class="field"><label for="r-pass2">Confirm password *</label><input id="r-pass2" type="password" name="password_confirm" required minlength="10" maxlength="256" autocomplete="new-password"></div>
        </div>
        <div class="strength" data-strength-meter aria-live="polite"><span></span><em>10+ characters, letters and numbers</em></div>
        <button class="btn btn-primary btn-block btn-lg" type="submit">Sign Up</button>
      </form>
      <p class="gate-switch">Already have an account? <a href="<?= e(url('login.php')) ?>">Sign in</a></p>
    </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
