<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$subjects = ['Order Issue', 'Return / Exchange', 'Product Question', 'Shipping Question', 'Size Help', 'Other'];
$errors = [];

if (is_post()) {
    require_csrf();
    $in = [
        'name'    => post_str('name', 120),
        'email'   => strtolower(post_str('email', 190)),
        'phone'   => post_str('phone', 20),
        'company' => '',
        'subject' => post_str('subject', 60),
        'message' => post_str('message', 5000),
    ];
    if (post_str('website') !== '') {                 // honeypot → silently accept
        flash('success', 'Thank you for your message. Our specialists will contact you shortly.');
        redirect('contact.php');
    }
    $bucket = 'contact:' . client_ip();
    if (rate_limited($bucket, 5, 3600)) {
        flash('error', 'You have sent several messages recently. Please wait a while or call us.');
        redirect('contact.php');
    }
    if (mb_strlen($in['name']) < 2) $errors['name'] = 'Please enter your name.';
    if (!valid_email($in['email'])) $errors['email'] = 'Please enter a valid e-mail.';
    if ($in['phone'] !== '' && !valid_phone($in['phone'])) $errors['phone'] = 'Please enter a valid phone number.';
    if (!in_array($in['subject'], $subjects, true)) $errors['subject'] = 'Please choose a subject.';
    if (mb_strlen($in['message']) < 10) $errors['message'] = 'Please write at least 10 characters.';

    if (!$errors) {
        rate_hit($bucket);
        db_exec('INSERT INTO messages (name, email, phone, company, subject, message, ip) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$in['name'], $in['email'], $in['phone'] ?: null, $in['company'] ?: null, $in['subject'], $in['message'], client_ip()]);
        send_mail((string)config('admin_email'), 'Website enquiry: ' . $in['subject'],
            "From: {$in['name']} <{$in['email']}>\nPhone: {$in['phone']}\n\n{$in['message']}", $in['email']);
        flash('success', 'Thank you for your message. Our specialists will contact you shortly.');
        redirect('contact.php');
    }
    remember_old(array_keys($in));
}

$pageTitle = 'Contact us';
$bodyClass = 'page-contact';
require __DIR__ . '/includes/header.php';
$err = fn(string $k) => isset($errors[$k]) ? '<p class="field-error" id="err-' . e($k) . '">' . e($errors[$k]) . '</p>' : '';
$inv = fn(string $k) => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="err-' . e($k) . '"' : '';
?>
<section class="page-hero">
  <div class="container">
    <nav class="breadcrumb" aria-label="Breadcrumb"><a href="<?= e(url('index.php')) ?>">Home</a><span>/</span><span aria-current="page">Contact</span></nav>
    <p class="eyebrow">Keep in touch with us</p>
    <h1>Contact Us</h1>
  </div>
</section>

<div class="container contact-layout">
  <aside class="contact-cards">
    <div class="card contact-card"><?= icon('phone') ?><div><h2>Contact</h2><p><a href="tel:<?= e(config('contact.phone_href')) ?>"><?= e(config('contact.phone')) ?></a></p></div></div>
    <div class="card contact-card"><?= icon('mail') ?><div><h2>Email</h2><p><a href="mailto:<?= e(config('contact.email')) ?>"><?= e(config('contact.email')) ?></a></p></div></div>
    <div class="card contact-card"><?= icon('pin') ?><div><h2>Store Location</h2><p><?= e(config('contact.address')) ?></p></div></div>
  </aside>

  <form class="card contact-form" method="post" action="<?= e(url('contact.php')) ?>" novalidate>
    <?= csrf_field() ?>
    <h2>Send Message</h2>
    <p class="muted">Fill out this form and our specialists will contact you shortly for detailed consultation.</p>
    <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
    <div class="grid-2">
      <div class="field"><label for="c-name">Full Name *</label><input id="c-name" name="name" value="<?= e(old('name')) ?>" required maxlength="120" autocomplete="name"<?= $inv('name') ?>><?= $err('name') ?></div>
      <div class="field"><label for="c-email">Email Address *</label><input id="c-email" type="email" name="email" value="<?= e(old('email')) ?>" required maxlength="190" autocomplete="email"<?= $inv('email') ?>><?= $err('email') ?></div>
      <div class="field"><label for="c-phone">Phone Number</label><input id="c-phone" type="tel" name="phone" value="<?= e(old('phone')) ?>" maxlength="20" autocomplete="tel"<?= $inv('phone') ?>><?= $err('phone') ?></div>
    </div>
    <div class="field"><label for="c-subject">Subject *</label>
      <select id="c-subject" name="subject" required<?= $inv('subject') ?>>
        <option value="">Select Subject</option>
        <?php foreach ($subjects as $s): ?><option<?= old('subject') === $s ? ' selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
      </select><?= $err('subject') ?>
    </div>
    <div class="field"><label for="c-msg">Message *</label><textarea id="c-msg" name="message" rows="6" required maxlength="5000"<?= $inv('message') ?>><?= e(old('message')) ?></textarea><?= $err('message') ?></div>
    <button class="btn btn-primary btn-lg" type="submit" data-once>Send Message <?= icon('arrow-right') ?></button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
