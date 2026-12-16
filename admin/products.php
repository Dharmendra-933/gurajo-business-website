<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/admin-layout.php';
require_permission('products');

$cats = categories_with_counts();
$garments = garment_types();
$families = ['Black', 'White', 'Grey', 'Blue', 'Green', 'Brown', 'Beige', 'Red', 'Yellow', 'Pink', 'Purple', 'Orange', 'Multi'];
const MAX_PHOTOS = 20;
const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

/** Rupees string → paise int (accepts "359" or "719.40"). */
function to_paise(string $v): ?int
{
    return preg_match('/^\d{1,7}(\.\d{1,2})?$/', $v) ? (int)round((float)$v * 100) : null;
}

/** $_FILES['photos'] (multiple) → list of ['name','tmp','size','error']. */
function uploaded_files(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!is_array($f) || !isset($f['tmp_name'])) {
        return [];
    }
    $out = [];
    foreach ((array)$f['tmp_name'] as $i => $tmp) {
        $out[] = ['name' => (string)($f['name'][$i] ?? ''), 'tmp' => (string)$tmp,
                  'size' => (int)($f['size'][$i] ?? 0), 'error' => (int)($f['error'][$i] ?? UPLOAD_ERR_NO_FILE)];
    }
    return $out;
}

// ---------------------------------------------------------------- Photo actions
$action = (string)($_POST['action'] ?? '');
if (is_post() && str_starts_with($action, 'photo')) {
    require_csrf();
    require_once APP_ROOT . '/includes/images.php';
    $id = (int)($_POST['id'] ?? 0);
    $p = db_one('SELECT id, slug, image, image_back, gallery FROM products WHERE id = ?', [$id]);
    if (!$p) {
        flash('error', 'Product not found.');
        redirect('admin/products.php');
    }
    $imgs = product_images($p);
    $k = (int)($_POST['k'] ?? -1);

    if ($action === 'photos_upload') {
        if (rate_limited('upload:' . session_id(), 100, 3600)) {
            flash('error', 'Too many uploads this hour. Please wait and try again.');
            redirect('admin/products.php', ['id' => $id]);
        }
        $files = uploaded_files('photos');
        if (!$files && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            flash('error', 'The upload was larger than the server allows. Upload fewer or smaller photos at a time.');
        }
        $added = 0;
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        foreach (array_slice($files, 0, 12) as $f) {
            $label = mb_substr(basename($f['name']), 0, 60);
            if ($f['error'] === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $f['size'] > MAX_UPLOAD_BYTES) {
                flash('error', $label . ': file is too large (max 10 MB).');
                continue;
            }
            if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp'])) {
                flash('error', $label . ': upload failed.');
                continue;
            }
            if (count($imgs) >= MAX_PHOTOS) {
                flash('error', 'A product can have up to ' . MAX_PHOTOS . ' photos.');
                break;
            }
            $mime = (string)$finfo->file($f['tmp']);
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                flash('error', $label . ': only JPG, PNG or WebP images are allowed.');
                continue;
            }
            rate_hit('upload:' . session_id());
            $rel = 'uploads/' . date('Y/m') . '/' . substr(slugify((string)$p['slug']), 0, 60) . '-' . bin2hex(random_bytes(4)) . '.webp';
            $stored = image_store_webp((string)file_get_contents($f['tmp']), $rel);
            if ($stored === null) {
                flash('error', $label . ': this file could not be read as an image.');
                continue;
            }
            $imgs[] = $stored;
            $added++;
        }
        if ($added) {
            flash('success', plural($added, 'photo', 'photos') . ' uploaded.');
        }
    } elseif ($action === 'photo_main' && isset($imgs[$k])) {
        $main = $imgs[$k];
        unset($imgs[$k]);
        array_unshift($imgs, $main);
        flash('success', 'Main photo updated.');
    } elseif ($action === 'photo_move' && isset($imgs[$k])) {
        $to = $k + ((int)($_POST['dir'] ?? 0) < 0 ? -1 : 1);
        if (isset($imgs[$to])) {
            [$imgs[$k], $imgs[$to]] = [$imgs[$to], $imgs[$k]];
        }
    } elseif ($action === 'photo_remove' && isset($imgs[$k])) {
        $gone = $imgs[$k];
        unset($imgs[$k]);
        // Delete the file only if no other product uses it.
        $usedElsewhere = db_value('SELECT 1 FROM products WHERE id <> ? AND (image = ? OR gallery LIKE ?)',
            [$id, $gone, '%' . json_encode($gone) . '%']);
        if (!$usedElsewhere) {
            image_delete($gone);
        }
        flash('success', 'Photo removed.');
    }

    $imgs = array_values($imgs);
    db_exec('UPDATE products SET image = ?, image_back = NULL, gallery = ? WHERE id = ?',
        [$imgs[0] ?? null, $imgs ? json_encode($imgs) : null, $id]);
    redirect('admin/products.php', ['id' => $id]);
}

// ---------------------------------------------------------------- Save product details
if (is_post()) {
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $in = [
        'name'         => post_str('name', 190),
        'category_id'  => (int)($_POST['category_id'] ?? 0),
        'description'  => post_str('description', 4000),
        'color_name'   => post_str('color_name', 60),
        'color_hex'    => strtolower(post_str('color_hex', 7)),
        'color_family' => post_str('color_family', 30),
        'garment'      => post_str('garment', 20),
        'mrp'          => to_paise(post_str('mrp', 12)),
        'price'        => to_paise(post_str('price', 12)),
        'moq'          => max(1, min(10000, (int)($_POST['moq'] ?? 1))),
        'is_new'       => empty($_POST['is_new']) ? 0 : 1,
        'is_active'    => empty($_POST['is_active']) ? 0 : 1,
    ];
    $errors = [];
    if (mb_strlen($in['name']) < 3) $errors[] = 'Name is too short.';
    if (!isset($cats[$in['category_id']])) $errors[] = 'Choose a category.';
    if (!preg_match('/^#[0-9a-f]{6}$/', $in['color_hex'])) $in['color_hex'] = '#888888';
    if (!in_array($in['color_family'], $families, true)) $in['color_family'] = '';
    if (!isset($garments[$in['garment']])) $in['garment'] = 'tee';
    if ($in['mrp'] === null || $in['price'] === null || $in['price'] <= 0) $errors[] = 'Enter valid prices.';
    elseif ($in['price'] > $in['mrp']) $errors[] = 'Sale price cannot exceed regular price.';

    // Size stock rows: stock[SIZE] = n, plus optional new_size/new_stock
    $stock = [];
    foreach ((array)($_POST['stock'] ?? []) as $size => $n) {
        if (preg_match('/^[A-Za-z0-9 ]{1,10}$/', (string)$size)) {
            $stock[(string)$size] = max(0, min(1000000, (int)$n));
        }
    }
    $newSize = post_str('new_size', 10);
    if ($newSize !== '') {
        if (preg_match('/^[A-Za-z0-9 ]{1,10}$/', $newSize)) {
            $stock[$newSize] = max(0, (int)($_POST['new_stock'] ?? 0));
        } else {
            $errors[] = 'Size labels may only contain letters, numbers and spaces.';
        }
    }
    if (!$stock) $errors[] = 'Add at least one size.';

    if ($errors) {
        foreach ($errors as $er) flash('error', $er);
        redirect('admin/products.php', $id ? ['id' => $id] : ['new' => 1]);
    }

    $pdo = db();
    $pdo->beginTransaction();
    $vals = [$in['category_id'], $in['name'], $in['description'], $in['color_name'], $in['color_hex'], $in['color_family'], $in['garment'],
             $in['mrp'], $in['price'], $in['moq'], $in['is_new'], $in['is_active']];
    if ($id) {
        db_exec('UPDATE products SET category_id = ?, name = ?, description = ?, color_name = ?, color_hex = ?, color_family = ?, garment = ?,
                 mrp = ?, price = ?, moq = ?, is_new = ?, is_active = ? WHERE id = ?', array_merge($vals, [$id]));
    } else {
        $slug = slugify($in['name']);
        $base = $slug;
        $n = 2;
        while (db_value('SELECT 1 FROM products WHERE slug = ?', [$slug])) {
            $slug = $base . '-' . $n++;
        }
        $attrs = json_encode(['Color' => $in['color_name']], JSON_UNESCAPED_UNICODE);
        db_exec('INSERT INTO products (category_id, name, description, color_name, color_hex, color_family, garment, mrp, price, moq,
                 is_new, is_active, slug, attributes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', array_merge($vals, [$slug, $attrs]));
        $id = db_insert_id();
    }
    $order = 0;
    foreach ($stock as $size => $n) {
        if (db_value('SELECT 1 FROM product_sizes WHERE product_id = ? AND size = ?', [$id, $size])) {
            db_exec('UPDATE product_sizes SET stock = ? WHERE product_id = ? AND size = ?', [$n, $id, $size]);
        } else {
            db_exec('INSERT INTO product_sizes (product_id, size, stock, sort_order) VALUES (?, ?, ?, ?)', [$id, $size, $n, 100 + $order]);
        }
        $order++;
    }
    $pdo->commit();
    flash('success', 'Product saved.');
    redirect('admin/products.php', ['id' => $id]);
}

$id = get_int('id');
$isNew = get_str('new') === '1';

if ($id || $isNew) {
    $p = $id ? db_one('SELECT * FROM products WHERE id = ?', [$id]) : null;
    if ($id && !$p) {
        flash('error', 'Product not found.');
        redirect('admin/products.php');
    }
    $p = $p ?? ['id' => 0, 'name' => '', 'category_id' => 0, 'description' => '', 'color_name' => '', 'color_hex' => '#1c1c1c', 'color_family' => 'Black',
                'garment' => 'tee', 'mrp' => 0, 'price' => 0, 'moq' => 1, 'image' => '', 'image_back' => '', 'gallery' => null, 'is_new' => 0, 'is_active' => 1, 'slug' => ''];
    $sizes = $id ? product_sizes($id) : array_map(fn($s) => ['size' => $s, 'stock' => 0], ['S', 'M', 'L', 'XL', 'XXL']);
    $photos = product_images($p);
    admin_header($id ? 'Edit product' : 'New product');
    ?>
    <p><a class="link-arrow" href="<?= e(url('admin/products.php')) ?>"><?= icon('chev-left') ?> All products</a>
      <?php if ($id && $p['is_active']): ?> · <a href="<?= e(url('product.php', ['slug' => $p['slug']])) ?>" target="_blank" rel="noopener">View in store</a><?php endif; ?></p>

    <section class="card" id="photos">
      <div class="row-between"><h2>Photos</h2><span class="muted"><?= count($photos) ?> / <?= MAX_PHOTOS ?></span></div>
      <?php if (!$id): ?>
        <p class="muted">Save the product first, then add photos here.</p>
      <?php else: ?>
        <?php if ($photos): ?>
        <div class="photo-grid">
          <?php foreach ($photos as $k => $ph): ?>
            <figure class="photo-tile<?= $k === 0 ? ' is-main' : '' ?>">
              <img src="<?= e(product_image_url($ph, true)) ?>" alt="Photo <?= $k + 1 ?>" loading="lazy">
              <?php if ($k === 0): ?><span class="photo-badge">Main</span><?php endif; ?>
              <figcaption>
                <?php if ($k > 0): ?>
                  <form method="post" action="<?= e(url('admin/products.php')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="action" value="photo_move"><input type="hidden" name="dir" value="-1"><button type="submit" title="Move left" aria-label="Move photo <?= $k + 1 ?> left"><?= icon('chev-left') ?></button></form>
                <?php endif; ?>
                <?php if ($k < count($photos) - 1): ?>
                  <form method="post" action="<?= e(url('admin/products.php')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="action" value="photo_move"><input type="hidden" name="dir" value="1"><button type="submit" title="Move right" aria-label="Move photo <?= $k + 1 ?> right"><?= icon('chev-right') ?></button></form>
                <?php endif; ?>
                <?php if ($k > 0): ?>
                  <form method="post" action="<?= e(url('admin/products.php')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="action" value="photo_main"><button type="submit" title="Make main photo" aria-label="Make photo <?= $k + 1 ?> the main photo"><?= icon('star') ?></button></form>
                <?php endif; ?>
                <form method="post" action="<?= e(url('admin/products.php')) ?>" data-confirm="Remove this photo?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="k" value="<?= $k ?>"><input type="hidden" name="action" value="photo_remove"><button type="submit" class="danger" title="Remove" aria-label="Remove photo <?= $k + 1 ?>"><?= icon('trash') ?></button></form>
              </figcaption>
            </figure>
          <?php endforeach; ?>
        </div>
        <?php else: ?>
          <p class="muted">No photos yet — the store shows a drawing until you upload one.</p>
        <?php endif; ?>
        <form class="upload-form" method="post" action="<?= e(url('admin/products.php')) ?>" enctype="multipart/form-data">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="action" value="photos_upload">
          <label class="upload-drop">
            <?= icon('plus') ?>
            <span><strong>Choose photos</strong> or drop them here<small>JPG, PNG or WebP · up to 10 MB each · converted to WebP automatically</small></span>
            <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required data-upload-input>
          </label>
          <button class="btn btn-primary" type="submit" data-once>Upload</button>
        </form>
      <?php endif; ?>
    </section>

    <form class="admin-cols" method="post" action="<?= e(url('admin/products.php')) ?>">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
      <section class="card">
        <h2>Details</h2>
        <div class="field"><label for="a-name">Name *</label><input id="a-name" name="name" value="<?= e($p['name']) ?>" required maxlength="190"></div>
        <div class="grid-2">
          <div class="field"><label for="a-cat">Category *</label><select id="a-cat" name="category_id" required>
            <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (int)$p['category_id'] === (int)$c['id'] ? ' selected' : '' ?>><?= $c['parent_id'] ? '— ' : '' ?><?= e($c['name']) ?></option><?php endforeach; ?>
          </select></div>
          <div class="field"><label for="a-cn">Colour name</label><input id="a-cn" name="color_name" value="<?= e($p['color_name']) ?>" maxlength="60"></div>
        </div>
        <div class="field"><label for="a-desc">Description</label><textarea id="a-desc" name="description" rows="4" maxlength="4000"><?= e((string)$p['description']) ?></textarea></div>
        <div class="grid-3">
          <div class="field"><label for="a-mrp">Regular price (₹) *</label><input id="a-mrp" name="mrp" inputmode="decimal" value="<?= e(rtrim(rtrim(number_format($p['mrp'] / 100, 2, '.', ''), '0'), '.')) ?>" required></div>
          <div class="field"><label for="a-price">Sale price (₹) *</label><input id="a-price" name="price" inputmode="decimal" value="<?= e(rtrim(rtrim(number_format($p['price'] / 100, 2, '.', ''), '0'), '.')) ?>" required></div>
          <div class="field"><label for="a-moq">Minimum order (pcs)</label><input id="a-moq" type="number" name="moq" min="1" value="<?= (int)$p['moq'] ?>"></div>
        </div>
        <details class="advanced">
          <summary>Drawing shown when there's no photo</summary>
          <div class="grid-3">
            <div class="field"><label for="a-g">Garment type</label><select id="a-g" name="garment">
              <?php foreach ($garments as $k => $label): ?><option value="<?= e($k) ?>"<?= $p['garment'] === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select></div>
            <div class="field"><label for="a-hex">Colour</label><input id="a-hex" type="color" name="color_hex" value="<?= e($p['color_hex']) ?>"></div>
            <div class="field"><label for="a-fam">Colour family</label><select id="a-fam" name="color_family">
              <?php foreach ($families as $f): ?><option<?= $p['color_family'] === $f ? ' selected' : '' ?>><?= e($f) ?></option><?php endforeach; ?>
            </select></div>
          </div>
        </details>
        <label class="check"><input type="checkbox" name="is_active" value="1"<?= $p['is_active'] ? ' checked' : '' ?>> <span>Visible in store</span></label>
        <label class="check"><input type="checkbox" name="is_new" value="1"<?= $p['is_new'] ? ' checked' : '' ?>> <span>Mark as new arrival</span></label>
      </section>
      <section>
        <div class="card">
          <h2>Stock by size</h2>
          <table class="data-table">
            <thead><tr><th>Size</th><th>Stock</th></tr></thead>
            <tbody>
            <?php foreach ($sizes as $s): ?>
              <tr><td><?= e($s['size']) ?></td><td><input type="number" min="0" name="stock[<?= e($s['size']) ?>]" value="<?= (int)$s['stock'] ?>" aria-label="Stock for <?= e($s['size']) ?>"></td></tr>
            <?php endforeach; ?>
              <tr><td><input name="new_size" placeholder="New size" maxlength="10" aria-label="New size label"></td><td><input type="number" min="0" name="new_stock" placeholder="0" aria-label="Stock for new size"></td></tr>
            </tbody>
          </table>
        </div>
        <button class="btn btn-primary btn-block btn-lg" type="submit">Save product</button>
      </section>
    </form>
    <?php
    admin_footer();
    exit;
}

$q = get_str('q', 60);
$params = [];
$where = '';
if ($q !== '') {
    $where = " WHERE p.name LIKE ? ESCAPE '!'";
    $params[] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
}
$products = db_all('SELECT p.id, p.name, p.slug, p.price, p.mrp, p.moq, p.is_active, p.is_new, p.sold, p.color_hex, p.garment, p.image, p.image_back, p.gallery, c.name AS cat,
    (SELECT COALESCE(SUM(stock),0) FROM product_sizes s WHERE s.product_id = p.id) AS stock
    FROM products p JOIN categories c ON c.id = p.category_id' . $where . ' ORDER BY p.id DESC LIMIT 500', $params);

admin_header('Products');
?>
<form class="admin-filter" method="get" action="<?= e(url('admin/products.php')) ?>">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search products" aria-label="Search products">
  <button class="btn btn-ghost" type="submit">Search</button>
  <a class="btn btn-primary" href="<?= e(url('admin/products.php', ['new' => 1])) ?>"><?= icon('plus') ?> New product</a>
</form>
<section class="card">
  <div class="table-scroll"><table class="data-table">
    <thead><tr><th>Product</th><th>Category</th><th>Sale / Regular</th><th>Photos</th><th>Stock</th><th>Sold</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($products as $p): $imgs = product_images($p); ?>
      <tr>
        <td><a class="admin-prod" href="<?= e(url('admin/products.php', ['id' => $p['id']])) ?>"><span class="admin-thumb"><?= product_media($p) ?></span><?= e($p['name']) ?></a></td>
        <td><?= e($p['cat']) ?></td>
        <td><?= e(money((int)$p['price'])) ?> <small class="muted">/ <?= e(money((int)$p['mrp'])) ?></small></td>
        <td><?= count($imgs) ?></td>
        <td class="<?= (int)$p['stock'] === 0 ? 'neg' : '' ?>"><?= (int)$p['stock'] ?></td>
        <td><?= (int)$p['sold'] ?></td>
        <td><?= $p['is_active'] ? '<span class="status status-delivered">Live</span>' : '<span class="status status-cancelled">Hidden</span>' ?><?= $p['is_new'] ? ' <span class="status status-confirmed">New</span>' : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php admin_footer(); ?>
