<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin-layout.php';
require_permission('customers');

$statusLabels = ['pending' => 'Pending approval', 'approved' => 'Approved', 'rejected' => 'Rejected'];

if (is_post()) {
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $action = (string)($_POST['action'] ?? '');
    $u = $id ? db_one('SELECT id, name, email, status FROM users WHERE id = ?', [$id]) : null;
    $back = in_array($_POST['back'] ?? '', array_keys($statusLabels), true) ? (string)$_POST['back'] : 'pending';
    if (!$u) {
        flash('error', 'Account not found.');
        redirect('admin/customers.php', ['status' => $back]);
    }

    if ($action === 'approve') {
        db_exec("UPDATE users SET status = 'approved', status_note = NULL, reviewed_at = CURRENT_TIMESTAMP WHERE id = ?", [$id]);
        $emailSent = send_mail((string)$u['email'], 'Your ' . config('app_name') . ' account is approved',
            "Hi {$u['name']},\n\nGood news — your account has been approved. You can now sign in and order:\n" . absolute_url('login.php') . "\n\n— " . config('app_name'));
        flash('success', $u['name'] . ' is approved and can now sign in.');
        if (!$emailSent) {
            flash('error', 'The approval email could not be sent. Please notify the customer directly.');
        }
    } elseif ($action === 'reject' || $action === 'revoke') {
        $note = post_str('note', 255);
        db_exec("UPDATE users SET status = 'rejected', status_note = ?, reviewed_at = CURRENT_TIMESTAMP WHERE id = ?", [$note ?: null, $id]);
        if ($action === 'reject') {
            send_mail((string)$u['email'], 'About your ' . config('app_name') . ' account request',
                "Hi {$u['name']},\n\nThank you for your interest. We're unable to approve your account at this time."
                . ($note ? "\nReason: {$note}" : '') . "\n\nFor questions, contact " . config('contact.email') . ".\n\n— " . config('app_name'));
        }
        flash('success', $action === 'revoke' ? 'Access removed. ' . $u['name'] . ' is signed out and can no longer use the website.' : 'Request rejected.');
    } elseif ($action === 'delete') {
        if (db_value('SELECT 1 FROM orders WHERE user_id = ? LIMIT 1', [$id])) {
            flash('error', 'This customer has orders, so the account can’t be deleted. Use “Remove access” instead.');
        } else {
            db_exec('DELETE FROM users WHERE id = ?', [$id]);
            flash('success', 'Account deleted.');
        }
    }
    redirect('admin/customers.php', ['status' => $back]);
}

$status = get_str('status', 20);
$counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach (db_all('SELECT status, COUNT(*) AS n FROM users GROUP BY status') as $r) {
    if (isset($counts[$r['status']])) {
        $counts[$r['status']] = (int)$r['n'];
    }
}
if (!isset($statusLabels[$status])) {
    $status = $counts['pending'] > 0 ? 'pending' : 'approved';
}
$q = get_str('q', 60);
$params = [$status];
$search = '';
if ($q !== '') {
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $search = " AND (u.name LIKE ? ESCAPE '!' OR u.email LIKE ? ESCAPE '!' OR u.company LIKE ? ESCAPE '!' OR u.phone LIKE ? ESCAPE '!')";
    array_push($params, $like, $like, $like, $like);
}
$customers = db_all("SELECT u.id, u.name, u.company, u.gstin, u.email, u.phone, u.city, u.state, u.status, u.status_note, u.created_at, u.reviewed_at,
    (SELECT COUNT(*) FROM orders o WHERE o.user_id = u.id) AS orders,
    (SELECT COALESCE(SUM(total),0) FROM orders o WHERE o.user_id = u.id AND o.status <> 'cancelled') AS spend
    FROM users u WHERE u.status = ?$search ORDER BY " . ($status === 'pending' ? 'u.created_at ASC' : 'u.id DESC') . ' LIMIT 500', $params);

admin_header('Customers');
?>
<div class="seg-tabs" role="tablist">
  <?php foreach ($statusLabels as $k => $label): ?>
    <a href="<?= e(url('admin/customers.php', ['status' => $k])) ?>" role="tab" aria-selected="<?= $status === $k ? 'true' : 'false' ?>" class="<?= $status === $k ? 'is-on' : '' ?><?= $k === 'pending' && $counts[$k] ? ' has-alert' : '' ?>">
      <?= e($label) ?> <span><?= $counts[$k] ?></span>
    </a>
  <?php endforeach; ?>
</div>

<form class="admin-filter" method="get" action="<?= e(url('admin/customers.php')) ?>">
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, business, e-mail or phone" aria-label="Search customers">
  <button class="btn btn-ghost" type="submit">Search</button>
</form>

<?php if ($status === 'pending'): ?>
  <p class="muted">These customers can browse the store. Approve their accounts to let them see wholesale prices and place orders.</p>
<?php endif; ?>

<?php if (!$customers): ?>
  <section class="card empty-state">
    <?= icon($status === 'pending' ? 'check' : 'user') ?>
    <h2><?= $status === 'pending' ? 'No requests waiting' : 'No ' . e(strtolower($statusLabels[$status])) . ' accounts' ?></h2>
    <?php if ($status === 'pending'): ?><p>New sign-ups will appear here for approval.</p><?php endif; ?>
  </section>
<?php else: ?>
  <div class="approval-list">
  <?php foreach ($customers as $c): ?>
    <article class="card approval-card">
      <div class="approval-info">
        <h2><?= e($c['name']) ?> <?php if ($c['company']): ?><small>· <?= e((string)$c['company']) ?></small><?php endif; ?></h2>
        <dl class="kv kv-inline">
          <div><dt>E-mail</dt><dd><a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a></dd></div>
          <?php if ($c['phone']): ?><div><dt>Phone</dt><dd><a href="tel:<?= e((string)$c['phone']) ?>"><?= e((string)$c['phone']) ?></a></dd></div><?php endif; ?>
          <?php if ($c['city'] || $c['state']): ?><div><dt>City</dt><dd><?= e(trim(($c['city'] ?? '') . ', ' . ($c['state'] ?? ''), ', ')) ?></dd></div><?php endif; ?>
          <?php if ($c['gstin']): ?><div><dt>GSTIN</dt><dd><?= e((string)$c['gstin']) ?></dd></div><?php endif; ?>
          <div><dt>Signed up</dt><dd><?= e(date('d M Y, H:i', (int)strtotime((string)$c['created_at']))) ?></dd></div>
          <?php if ($status !== 'pending'): ?><div><dt>Orders</dt><dd><?= (int)$c['orders'] ?> · <?= e(money((int)$c['spend'])) ?></dd></div><?php endif; ?>
          <?php if ($status === 'rejected' && $c['status_note']): ?><div><dt>Note</dt><dd><?= e((string)$c['status_note']) ?></dd></div><?php endif; ?>
        </dl>
      </div>
      <div class="approval-actions">
        <?php if ($status !== 'approved'): ?>
          <form method="post" action="<?= e(url('admin/customers.php')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="back" value="<?= e($status) ?>"><input type="hidden" name="action" value="approve">
            <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> Approve</button></form>
        <?php endif; ?>
        <?php if ($status === 'pending'): ?>
          <details class="reject-box">
            <summary class="btn btn-ghost btn-block">Reject</summary>
            <form method="post" action="<?= e(url('admin/customers.php')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="back" value="pending"><input type="hidden" name="action" value="reject">
              <input name="note" maxlength="255" placeholder="Reason (optional, sent to them)" aria-label="Reason for rejecting">
              <button class="btn btn-ghost btn-block danger-text" type="submit">Confirm reject</button></form>
          </details>
        <?php elseif ($status === 'approved'): ?>
          <form method="post" action="<?= e(url('admin/customers.php')) ?>" data-confirm="Remove website access for <?= e($c['name']) ?>? They will be signed out."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="back" value="approved"><input type="hidden" name="action" value="revoke"><input type="hidden" name="note" value="Access removed">
            <button class="btn btn-ghost btn-block" type="submit">Remove access</button></form>
        <?php endif; ?>
        <?php if (!(int)$c['orders'] && $status !== 'approved'): ?>
          <form method="post" action="<?= e(url('admin/customers.php')) ?>" data-confirm="Delete this account request permanently?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="back" value="<?= e($status) ?>"><input type="hidden" name="action" value="delete">
            <button class="link-btn" type="submit">Delete</button></form>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php admin_footer(); ?>
