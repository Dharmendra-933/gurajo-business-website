<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$sorts = sort_options();
$filters = [
    'cat'    => preg_match('/^[a-z0-9\-]{1,80}$/', get_str('cat')) ? get_str('cat') : '',
    'q'      => get_str('q', 80),
    'sizes'  => get_list('size'),
    'colors' => get_list('color'),
    'min'    => current_user() ? get_int('min') : 0,
    'max'    => current_user() ? get_int('max') : 0,
    'stock'  => get_str('stock') === '1',
    'sort'   => array_key_exists(get_str('sort'), $sorts) ? get_str('sort') : '',
    'page'   => max(1, get_int('page', 1)),
];
$result = catalog_search($filters);
$category = $filters['cat'] ? category_by_slug($filters['cat']) : null;
$cats = categories_with_counts();
$wish = wishlist_ids();
$view = get_str('view') === 'list' ? 'list' : 'grid';

if ($filters['cat'] !== '' && !$category) {
    http_response_code(404);
}

$heading = $category['name'] ?? ($filters['q'] !== '' ? 'Results for “' . $filters['q'] . '”' : 'Shop');
$pageTitle = $category['name'] ?? ($filters['q'] !== '' ? 'Search: ' . $filters['q'] : 'Shop');
$bodyClass = 'page-shop';

$activeFilters = count($filters['sizes']) + count($filters['colors']) + ($filters['min'] ? 1 : 0) + ($filters['max'] ? 1 : 0) + ($filters['stock'] ? 1 : 0);
$from = $result['total'] ? $result['offset'] + 1 : 0;
$to = min($result['total'], $result['offset'] + $result['per']);

require __DIR__ . '/includes/header.php';
?>

<section class="page-hero page-hero-sm">
  <div class="container">
    <nav class="breadcrumb" aria-label="Breadcrumb">
      <a href="<?= e(url('index.php')) ?>">Home</a>
      <?php if ($category):
          $trail = [];
          for ($c = $category; $c && $c['parent_id']; $c = $cats[(int)$c['parent_id']] ?? null) {
              array_unshift($trail, $cats[(int)$c['parent_id']]);
          }
          foreach ($trail as $t): ?>
          <span>/</span><a href="<?= e(url('shop.php', ['cat' => $t['slug']])) ?>"><?= e($t['name']) ?></a>
        <?php endforeach; ?>
        <span>/</span><span aria-current="page"><?= e($category['name']) ?></span>
      <?php endif; ?>
    </nav>
    <h1><?= e($heading) ?></h1>
  </div>
</section>

<div class="container shop-layout">
  <aside class="filters" id="filters" aria-label="Filters">
    <form method="get" action="<?= e(url('shop.php')) ?>" data-filter-form>
      <?php if ($filters['q'] !== ''): ?><input type="hidden" name="q" value="<?= e($filters['q']) ?>"><?php endif; ?>
      <?php if ($filters['sort'] !== ''): ?><input type="hidden" name="sort" value="<?= e($filters['sort']) ?>"><?php endif; ?>
      <?php if ($view === 'list'): ?><input type="hidden" name="view" value="list"><?php endif; ?>

      <div class="filters-head">
        <h2>Filter</h2>
        <button class="icon-btn filters-close" type="button" data-filters-close aria-label="Close filters"><?= icon('close') ?></button>
      </div>

      <details class="filter-group" open>
        <summary>Category</summary>
        <ul class="filter-cats">
          <li><label class="radio"><input type="radio" name="cat" value=""<?= $filters['cat'] === '' ? ' checked' : '' ?>><span>All</span><em><?= total_active_products() ?></em></label></li>
          <?php foreach ($cats as $c): ?>
            <li class="<?= $c['parent_id'] ? 'sub' : '' ?>"><label class="radio"><input type="radio" name="cat" value="<?= e($c['slug']) ?>"<?= $filters['cat'] === $c['slug'] ? ' checked' : '' ?>><span><?= e($c['name']) ?></span><em><?= (int)$c['count'] ?></em></label></li>
          <?php endforeach; ?>
        </ul>
      </details>

      <details class="filter-group" open>
        <summary>Size</summary>
        <div class="chip-set">
          <?php foreach (all_sizes() as $s): ?>
            <label class="chip"><input type="checkbox" name="size[]" value="<?= e($s) ?>"<?= in_array($s, $filters['sizes'], true) ? ' checked' : '' ?>><span><?= e($s) ?></span></label>
          <?php endforeach; ?>
        </div>
      </details>


      <?php if ($user): ?>
      <details class="filter-group" open>
        <summary>Price (₹)</summary>
        <div class="price-range">
          <input type="number" name="min" min="0" max="100000" step="10" placeholder="Min" value="<?= $filters['min'] ?: '' ?>" aria-label="Minimum price">
          <span>–</span>
          <input type="number" name="max" min="0" max="100000" step="10" placeholder="Max" value="<?= $filters['max'] ?: '' ?>" aria-label="Maximum price">
        </div>
      </details>

      <?php endif; ?>
      <label class="switch"><input type="checkbox" name="stock" value="1"<?= $filters['stock'] ? ' checked' : '' ?>><span>In stock only</span></label>

      <div class="filter-actions">
        <button class="btn btn-primary btn-block" type="submit">Apply filters</button>
        <?php if ($activeFilters || $filters['cat'] || $filters['q']): ?>
          <a class="btn btn-ghost btn-block" href="<?= e(url('shop.php')) ?>">Clear all</a>
        <?php endif; ?>
      </div>
    </form>
  </aside>

  <section class="shop-main">
    <div class="toolbar">
      <button class="btn btn-ghost btn-sm filters-open" type="button" data-filters-open><?= icon('filter') ?> Filters<?= $activeFilters ? ' (' . $activeFilters . ')' : '' ?></button>
      <p class="result-count">Showing <?= $from ?>–<?= $to ?> of <?= plural($result['total'], 'result', 'results') ?></p>
      <form method="get" action="<?= e(url('shop.php')) ?>" class="sort-form">
        <?php foreach (['cat', 'q', 'min', 'max', 'stock'] as $k): if (!empty($filters[$k])): ?>
          <input type="hidden" name="<?= e($k) ?>" value="<?= e((string)($k === 'stock' ? '1' : $filters[$k])) ?>">
        <?php endif; endforeach; ?>
        <?php foreach ($filters['sizes'] as $s): ?><input type="hidden" name="size[]" value="<?= e($s) ?>"><?php endforeach; ?>
        <?php foreach ($filters['colors'] as $c): ?><input type="hidden" name="color[]" value="<?= e($c) ?>"><?php endforeach; ?>
        <?php if ($view === 'list'): ?><input type="hidden" name="view" value="list"><?php endif; ?>
        <label for="sort">Sort by</label>
        <select id="sort" name="sort" data-autosubmit>
          <?php foreach ($sorts as $k => $label): ?>
            <option value="<?= e($k) ?>"<?= $filters['sort'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-sm" type="submit">Go</button></noscript>
      </form>
      <div class="view-toggle" role="group" aria-label="Layout">
        <a href="<?= e(url('shop.php', array_merge($_GET, ['view' => 'grid']))) ?>" class="<?= $view === 'grid' ? 'is-on' : '' ?>" aria-label="Grid view" data-view="grid"><?= icon('grid') ?></a>
        <a href="<?= e(url('shop.php', array_merge($_GET, ['view' => 'list']))) ?>" class="<?= $view === 'list' ? 'is-on' : '' ?>" aria-label="List view" data-view="list"><?= icon('list') ?></a>
      </div>
    </div>

    <?php if ($result['items']): ?>
      <div class="product-grid shop-grid <?= $view === 'list' ? 'is-list' : '' ?>" data-product-grid>
        <?php foreach ($result['items'] as $p) echo product_card($p, $wish); ?>
      </div>
      <?= pagination($result['page'], $result['pages']) ?>
    <?php else: ?>
      <div class="empty-state">
        <?= icon('search') ?>
        <h2>No products were found matching your selection.</h2>
        <a class="btn btn-primary" href="<?= e(url('shop.php')) ?>">Browse store</a>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
