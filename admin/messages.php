<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin-layout.php';
require_permission('messages');

if (is_post()) {
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'read') {
        db_exec('UPDATE messages SET is_read = 1 WHERE id = ?', [$id]);
    } elseif (($_POST['action'] ?? '') === 'delete') {
        db_exec('DELETE FROM messages WHERE id = ?', [$id]);
        flash('success', 'Message deleted.');
    }
    redirect('admin/messages.php');
}

if (get_str('export') === 'subscribers') {
    if (!can('subscribers')) {
        admin_denied('No access to subscriber export', 'Ask an admin to give you the “Subscriber export” permission.');
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="subscribers-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['email', 'subscribed_at'], ',', '"', '');
    foreach (db_all('SELECT email, created_at FROM subscribers ORDER BY id') as $s) {
        // Prefix cells that could be read as spreadsheet formulas (CSV injection).
        fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@]/', (string)$v) ? "'" . $v : $v, [$s['email'], $s['created_at']]), ',', '"', '');
    }
    exit;
}

$messages = db_all('SELECT * FROM messages ORDER BY id DESC LIMIT 200');
$subCount = (int)db_value('SELECT COUNT(*) FROM subscribers');

admin_header('Messages');
?>
<div class="row-between">
  <p class="muted"><?= plural($subCount, 'newsletter subscriber', 'newsletter subscribers') ?></p>
  <?php if (can('subscribers')): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/messages.php', ['export' => 'subscribers'])) ?>">Export subscribers (CSV)</a><?php endif; ?>
</div>
<?php if (!$messages): ?>
  <section class="card"><p class="muted">No messages yet.</p></section>
<?php endif; ?>
<?php foreach ($messages as $m): ?>
  <article class="card message<?= $m['is_read'] ? '' : ' is-unread' ?>">
    <header class="row-between">
      <div>
        <strong><?= e($m['subject']) ?></strong> — <?= e($m['name']) ?><?= $m['company'] ? ' (' . e($m['company']) . ')' : '' ?>
        <br><small class="muted"><a href="mailto:<?= e($m['email']) ?>"><?= e($m['email']) ?></a><?= $m['phone'] ? ' · ' . e($m['phone']) : '' ?> · <?= e(fmt_date($m['created_at'])) ?></small>
      </div>
      <div class="msg-actions">
        <?php if (!$m['is_read']): ?>
          <form method="post" action="<?= e(url('admin/messages.php')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="action" value="read"><button class="btn btn-ghost btn-sm" type="submit">Mark read</button></form>
        <?php endif; ?>
        <form method="post" action="<?= e(url('admin/messages.php')) ?>" data-confirm="Delete this message?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-ghost btn-sm" type="submit">Delete</button></form>
      </div>
    </header>
    <p><?= nl2br(e($m['message'])) ?></p>
  </article>
<?php endforeach; ?>
<?php admin_footer(); ?>
