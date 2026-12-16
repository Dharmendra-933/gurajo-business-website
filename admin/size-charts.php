<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin-layout.php';
require_permission('size_charts');

$cats = categories_with_counts();

if (is_post()) {
    require_csrf();
    $cid = (int)($_POST['category_id'] ?? 0);
    if (!isset($cats[$cid])) {
        flash('error', 'Unknown category.');
        redirect('admin/size-charts.php');
    }
    if (($_POST['action'] ?? '') === 'delete') {
        db_exec('DELETE FROM size_charts WHERE category_id = ?', [$cid]);
        flash('success', 'Size chart deleted.');
        redirect('admin/size-charts.php');
    }
    $title = post_str('title', 120);
    $chart = post_str('chart', 4000);
    $note = post_str('note', 500);
    $active = empty($_POST['is_active']) ? 0 : 1;
    $parsed = size_chart_parse($chart);
    if ($title === '' || !$parsed['head'] || !$parsed['rows']) {
        flash('error', 'Add a title and at least a header line plus one size line.');
        redirect('admin/size-charts.php', ['category' => $cid]);
    }
    if (db_value('SELECT 1 FROM size_charts WHERE category_id = ?', [$cid])) {
        db_exec('UPDATE size_charts SET title = ?, chart = ?, note = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE category_id = ?',
            [$title, $chart, $note ?: null, $active, $cid]);
    } else {
        db_exec('INSERT INTO size_charts (category_id, title, chart, note, is_active) VALUES (?, ?, ?, ?, ?)', [$cid, $title, $chart, $note ?: null, $active]);
    }
    flash('success', $active ? 'Size chart saved and shown on product pages.' : 'Size chart saved as a draft (hidden).');
    redirect('admin/size-charts.php', ['category' => $cid]);
}

$charts = [];
foreach (db_all('SELECT * FROM size_charts') as $row) {
    $charts[(int)$row['category_id']] = $row;
}
$cid = get_int('category');

if ($cid && isset($cats[$cid])) {
    $c = $charts[$cid] ?? ['title' => $cats[$cid]['name'] . ' size chart', 'chart' => "Size, Chest (in), Length (in)\nM, , \nL, , ", 'note' => '', 'is_active' => 0];
    admin_header('Size chart — ' . $cats[$cid]['name']);
    ?>
    <p><a class="link-arrow" href="<?= e(url('admin/size-charts.php')) ?>"><?= icon('chev-left') ?> All size charts</a></p>
    <div class="admin-cols">
      <form class="card" method="post" action="<?= e(url('admin/size-charts.php')) ?>">
        <?= csrf_field() ?><input type="hidden" name="category_id" value="<?= $cid ?>">
        <div class="field"><label for="sc-title">Title</label><input id="sc-title" name="title" value="<?= e($c['title']) ?>" maxlength="120" required></div>
        <div class="field">
          <label for="sc-chart">Chart <small>(one size per line, values separated by commas — first line is the header)</small></label>
          <textarea id="sc-chart" name="chart" rows="12" class="mono" maxlength="4000" required data-chart-input><?= e($c['chart']) ?></textarea>
        </div>
        <div class="field"><label for="sc-note">Note under the chart <small>(optional)</small></label><input id="sc-note" name="note" value="<?= e((string)$c['note']) ?>" maxlength="500"></div>
        <label class="check"><input type="checkbox" name="is_active" value="1"<?= (int)$c['is_active'] ? ' checked' : '' ?>> <span>Show on product pages</span></label>
        <div class="row-between">
          <button class="btn btn-primary" type="submit">Save</button>
          <?php if (isset($charts[$cid])): ?>
            <button class="btn btn-ghost" type="submit" name="action" value="delete" formnovalidate data-confirm-click="Delete this size chart?">Delete chart</button>
          <?php endif; ?>
        </div>
      </form>
      <section class="card">
        <h2>Preview</h2>
        <?php if (!(int)$c['is_active']): ?><p class="alert alert-warning">Draft — customers can’t see this yet. Check the measurements against your garments, then tick “Show on product pages”.</p><?php endif; ?>
        <div data-chart-preview><?= size_chart_table(size_chart_parse((string)$c['chart'])) ?></div>
        <?php if ($c['note']): ?><p class="fine"><?= e((string)$c['note']) ?></p><?php endif; ?>
        <p class="fine">Products in sub-categories use their parent’s chart when they don’t have their own (e.g. Socks → Accessories).</p>
      </section>
    </div>
    <?php
    admin_footer();
    exit;
}

admin_header('Size charts');
?>
<section class="card">
  <p class="muted">Each category can have one size chart. It appears as a “Size chart” link on that category’s product pages.</p>
  <div class="table-scroll"><table class="data-table">
    <thead><tr><th>Category</th><th>Products</th><th>Size chart</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($cats as $id => $cat): $ch = $charts[$id] ?? null; ?>
      <tr>
        <td><?= $cat['parent_id'] ? '— ' : '' ?><?= e($cat['name']) ?></td>
        <td><?= (int)$cat['count'] ?></td>
        <td><?= $ch ? e($ch['title']) : '<span class="muted">None</span>' ?></td>
        <td><?= $ch ? ((int)$ch['is_active'] ? '<span class="status status-delivered">Live</span>' : '<span class="status status-pending">Draft</span>') : '—' ?></td>
        <td><a class="btn btn-ghost btn-sm" href="<?= e(url('admin/size-charts.php', ['category' => $id])) ?>"><?= $ch ? 'Edit' : 'Create' ?></a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php admin_footer(); ?>
