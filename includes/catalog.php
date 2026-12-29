<?php
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

const PRODUCT_SELECT = "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
    (SELECT COALESCE(SUM(s.stock), 0) FROM product_sizes s WHERE s.product_id = p.id) AS total_stock,
    (SELECT AVG(r.rating) FROM reviews r WHERE r.product_id = p.id) AS avg_rating,
    (SELECT COUNT(*) FROM reviews r WHERE r.product_id = p.id) AS review_count
    FROM products p JOIN categories c ON c.id = p.category_id";

function sort_options(): array
{
    return [
        ''           => 'Default sorting',
        'popularity' => 'Popularity',
        'rating'     => 'Average rating',
        'latest'     => 'Latest',
    ] + (current_user() ? [
        'price'      => 'Price: low to high',
        'price-desc' => 'Price: high to low',
    ] : []);
}

/** All categories with active-product counts (children roll up into parents). */
function categories_with_counts(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $rows = db_all('SELECT c.id, c.parent_id, c.name, c.slug, c.blurb,
        (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.is_active = 1) AS own_count
        FROM categories c ORDER BY c.sort_order, c.name');
    $byId = [];
    foreach ($rows as $r) {
        $r['count'] = (int)$r['own_count'];
        $r['children'] = [];
        $byId[(int)$r['id']] = $r;
    }
    foreach ($byId as $id => $r) {
        if ($r['parent_id'] && isset($byId[(int)$r['parent_id']])) {
            $byId[(int)$r['parent_id']]['children'][] = $id;
        }
    }
    // Counts include every descendant (Men → Accessories → Socks).
    foreach ($byId as $id => $r) {
        $total = 0;
        foreach (category_descendants($byId, $id) as $d) {
            $total += (int)$byId[$d]['own_count'];
        }
        $byId[$id]['count'] = $total;
    }
    return $cache = $byId;
}

/** Category id plus all descendant ids. */
function category_descendants(array $byId, int $id): array
{
    $out = [$id];
    foreach ($byId[$id]['children'] ?? [] as $child) {
        array_push($out, ...category_descendants($byId, (int)$child));
    }
    return $out;
}

function category_by_slug(string $slug): ?array
{
    foreach (categories_with_counts() as $c) {
        if ($c['slug'] === $slug) {
            return $c;
        }
    }
    return null;
}

function total_active_products(): int
{
    return (int)db_value('SELECT COUNT(*) FROM products WHERE is_active = 1');
}

function color_families(): array
{
    return db_all("SELECT color_family AS name, MIN(color_hex) AS hex, COUNT(*) AS n FROM products
        WHERE is_active = 1 AND color_family <> '' GROUP BY color_family ORDER BY color_family");
}

function all_sizes(): array
{
    $order = ['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL', '5XL', 'Free Size', 'One Size'];
    $sizes = array_column(db_all('SELECT DISTINCT size FROM product_sizes'), 'size');
    $rank = function (string $s) use ($order): int {
        $i = array_search($s, $order, true);
        return $i === false ? 99 : $i;
    };
    usort($sizes, fn($a, $b) => $rank($a) <=> $rank($b));
    return $sizes;
}

/**
 * Filtered, sorted, paginated catalogue.
 * $f keys: cat, q, sizes[], colors[], min, max (rupees), stock (bool), sort, page, per_page
 */
function catalog_search(array $f): array
{
    $where = ['p.is_active = 1'];
    $params = [];

    if (!empty($f['cat'])) {
        $cat = category_by_slug($f['cat']);
        if ($cat) {
            $ids = category_descendants(categories_with_counts(), (int)$cat['id']);
            $where[] = 'p.category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        } else {
            $where[] = '1 = 0';
        }
    }
    if (!empty($f['q'])) {
        // '!' as the LIKE escape character behaves the same on SQLite and MySQL
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $f['q']) . '%';
        $where[] = "(p.name LIKE ? ESCAPE '!' OR p.color_name LIKE ? ESCAPE '!' OR c.name LIKE ? ESCAPE '!')";
        array_push($params, $like, $like, $like);
    }
    if (!empty($f['sizes'])) {
        $where[] = 'EXISTS (SELECT 1 FROM product_sizes s WHERE s.product_id = p.id AND s.stock > 0 AND s.size IN ('
                 . implode(',', array_fill(0, count($f['sizes']), '?')) . '))';
        array_push($params, ...$f['sizes']);
    }
    if (!empty($f['colors'])) {
        $where[] = 'p.color_family IN (' . implode(',', array_fill(0, count($f['colors']), '?')) . ')';
        array_push($params, ...$f['colors']);
    }
    if (!empty($f['min'])) {
        $where[] = 'p.price >= ?';
        $params[] = (int)$f['min'] * 100;
    }
    if (!empty($f['max'])) {
        $where[] = 'p.price <= ?';
        $params[] = (int)$f['max'] * 100;
    }
    if (!empty($f['stock'])) {
        $where[] = 'EXISTS (SELECT 1 FROM product_sizes s WHERE s.product_id = p.id AND s.stock > 0)';
    }

    $orderBy = match ($f['sort'] ?? '') {
        'popularity' => 'p.sold DESC, p.id DESC',
        'rating'     => 'avg_rating DESC, review_count DESC, p.sold DESC',
        'latest'     => 'p.created_at DESC, p.id DESC',
        'price'      => 'p.price ASC, p.id ASC',
        'price-desc' => 'p.price DESC, p.id DESC',
        default      => default_shop_order_sql(),
    };

    $whereSql = ' WHERE ' . implode(' AND ', $where);
    $total = (int)db_value('SELECT COUNT(*) FROM products p JOIN categories c ON c.id = p.category_id' . $whereSql, $params);

    $per = max(1, min(48, (int)($f['per_page'] ?? config('per_page', 12))));
    $pages = max(1, (int)ceil($total / $per));
    $page = max(1, min($pages, (int)($f['page'] ?? 1)));
    $offset = ($page - 1) * $per;

    $items = db_all(PRODUCT_SELECT . $whereSql . " ORDER BY $orderBy LIMIT " . (int)$per . ' OFFSET ' . (int)$offset, $params);

    return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per' => $per, 'offset' => $offset];
}

/**
 * ORDER BY for "Default sorting", driven by config('shop_order').
 * Groups come in order; inside a group, categories are interleaved one product at a time
 * (1st T-shirt, 1st lower, 2nd T-shirt, 2nd lower…). Unlisted categories follow.
 * Only integer category ids are written into the SQL (no user input).
 */
function default_shop_order_sql(): string
{
    $cats = categories_with_counts();
    $groupCase = '';
    $posCase = '';
    foreach ((array)config('shop_order', []) as $g => $slugs) {
        foreach (array_values((array)$slugs) as $pos => $slug) {
            $cat = category_by_slug((string)$slug);
            if (!$cat) {
                continue;
            }
            foreach (category_descendants($cats, (int)$cat['id']) as $cid) {
                $groupCase .= ' WHEN ' . (int)$cid . ' THEN ' . (int)$g;
                $posCase .= ' WHEN ' . (int)$cid . ' THEN ' . (int)$pos;
            }
        }
    }
    if ($groupCase === '') {
        return 'p.id ASC';
    }
    $last = count((array)config('shop_order', []));
    // Position of the product inside its own category (0, 1, 2…) — portable, no window functions.
    $rank = '(SELECT COUNT(*) FROM products p2 WHERE p2.category_id = p.category_id AND p2.is_active = 1 AND p2.id < p.id)';
    return "CASE p.category_id$groupCase ELSE $last END ASC, $rank ASC, CASE p.category_id$posCase ELSE 0 END ASC, p.id ASC";
}

function product_by_slug(string $slug): ?array
{
    return db_one(PRODUCT_SELECT . ' WHERE p.slug = ? AND p.is_active = 1', [$slug]);
}

function products_by_ids(array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $rows = db_all(PRODUCT_SELECT . ' WHERE p.is_active = 1 AND p.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
    // keep requested order
    $byId = array_column($rows, null, 'id');
    $out = [];
    foreach ($ids as $id) {
        if (isset($byId[$id])) {
            $out[] = $byId[$id];
        }
    }
    return $out;
}

function product_sizes(int $productId): array
{
    return db_all('SELECT size, stock FROM product_sizes WHERE product_id = ? ORDER BY sort_order, id', [$productId]);
}

function featured_products(string $kind, int $limit = 8): array
{
    $order = match ($kind) {
        'new'  => 'p.created_at DESC',
        'best' => 'p.sold DESC',
        default => 'p.id ASC',
    };
    return db_all(PRODUCT_SELECT . " WHERE p.is_active = 1 ORDER BY $order LIMIT " . (int)$limit);
}

function related_products(array $p, int $limit = 4): array
{
    return db_all(PRODUCT_SELECT . ' WHERE p.is_active = 1 AND p.category_id = ? AND p.id <> ? ORDER BY p.sold DESC LIMIT ' . (int)$limit,
        [(int)$p['category_id'], (int)$p['id']]);
}

/** Previous/next product inside the same category (for the product page arrows). */
function sibling_products(array $p): array
{
    $prev = db_one('SELECT name, slug FROM products WHERE is_active = 1 AND category_id = ? AND id < ? ORDER BY id DESC LIMIT 1', [(int)$p['category_id'], (int)$p['id']]);
    $next = db_one('SELECT name, slug FROM products WHERE is_active = 1 AND category_id = ? AND id > ? ORDER BY id ASC LIMIT 1', [(int)$p['category_id'], (int)$p['id']]);
    return [$prev, $next];
}

function product_url(array $p): string
{
    return url('product.php', ['slug' => $p['slug']]);
}

function price_enquiry(array $p): string
{
    $link = whatsapp_link("Hello Gurajo Paris, please share the wholesale price and minimum order quantity for "
        . $p['name'] . ".
" . absolute_url('product.php', ['slug' => $p['slug']]));
    return '<div class="price-actions">'
        . '<a class="price-login" href="' . e(url('login.php')) . '" data-view-price>' . icon('user') . '<span>Login to View Price</span></a>'
        . ($link ? '<a class="price-whatsapp" href="' . e($link) . '" target="_blank" rel="noopener noreferrer">'
            . icon('whatsapp') . '<span>Enquire on WhatsApp</span></a>' : '')
        . '</div>';
}

/** Card used on shop, wishlist, related and recently viewed. */
function product_card(array $p, array $wishIds = []): string
{
    $off = current_user() ? discount_pct((int)$p['mrp'], (int)$p['price']) : 0;
    $inStock = (int)$p['total_stock'] > 0;
    $wished = in_array((int)$p['id'], $wishIds, true);
    $href = e(product_url($p));
    $back = product_media($p, 'back');

    $badges = '';
    if (!$inStock) {
        $badges .= '<span class="badge badge-dark">Out of stock</span>';
    } elseif ($off > 0) {
        $badges .= '<span class="badge badge-sale">−' . $off . '%</span>';
    }

    $rating = $p['review_count'] > 0
        ? '<div class="card-rating">' . stars((float)$p['avg_rating']) . '<span>(' . (int)$p['review_count'] . ')</span></div>'
        : '';

    return '<article class="product-card' . ($inStock ? '' : ' is-oos') . ($back !== '' ? ' has-back' : '') . '">'
        . '<div class="card-media">'
        .   '<a href="' . $href . '" class="card-img" tabindex="-1" aria-hidden="true">'
        .     '<span class="img-front">' . product_media($p, 'front') . '</span>'
        .     ($back !== '' ? '<span class="img-back">' . $back . '</span>' : '')
        .   '</a>'
        .   '<div class="card-badges">' . $badges . '</div>'
        .   '<button type="button" class="wish-btn' . ($wished ? ' is-on' : '') . '" data-wish="' . (int)$p['id'] . '" aria-pressed="' . ($wished ? 'true' : 'false') . '" aria-label="Add to wishlist">' . icon('heart') . '</button>'
        .   '<a class="card-cta" href="' . $href . '">' . ($inStock ? 'Select options' : 'Read more') . icon('arrow-right') . '</a>'
        . '</div>'
        . '<div class="card-body">'
        .   '<p class="card-cat">' . e($p['category_name']) . '</p>'
        .   '<h3 class="card-title"><a href="' . $href . '">' . e($p['name']) . '</a></h3>'
        .   $rating
        .   ((string)$p['description'] !== '' ? '<p class="card-desc">' . e(mb_strimwidth(str_replace("\n", ' · ', (string)$p['description']), 0, 150, '…')) . '</p>' : '')
        .   '<div class="card-meta">'
        .     (current_user() ? '<div class="price">' . ($off > 0 ? '<del>' . e(money((int)$p['mrp'], true)) . '</del>' : '')
        .       '<strong>' . e(money((int)$p['price'], true)) . '</strong></div>' : price_enquiry($p))
        .   '</div>'
        .   (!$inStock ? '<p class="card-stock">Out of stock</p>' : '')
        . '</div>'
        . '</article>';
}

/**
 * Size chart text → ['head' => [...], 'rows' => [[...], ...]].
 * Format: one line per row, cells separated by commas; first line is the header.
 */
function size_chart_parse(string $text): array
{
    $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: []), fn($l) => $l !== ''));
    $rows = [];
    foreach (array_slice($lines, 0, 31) as $line) {
        $rows[] = array_map(fn($c) => mb_substr(trim($c), 0, 30), array_slice(explode(',', $line), 0, 8));
    }
    $head = array_shift($rows) ?? [];
    return ['head' => $head, 'rows' => $rows];
}

/** Published size chart for a product (its category, else the nearest parent category). */
function size_chart_for(array $p): ?array
{
    $cats = categories_with_counts();
    for ($c = $cats[(int)$p['category_id']] ?? null; $c; $c = $c['parent_id'] ? ($cats[(int)$c['parent_id']] ?? null) : null) {
        $chart = db_one('SELECT title, chart, note FROM size_charts WHERE category_id = ? AND is_active = 1', [(int)$c['id']]);
        if ($chart) {
            return $chart + size_chart_parse((string)$chart['chart']);
        }
    }
    return null;
}

/** Render a parsed chart as an HTML table (all cells escaped). */
function size_chart_table(array $parsed): string
{
    $h = '<div class="table-scroll"><table class="size-table"><thead><tr>';
    foreach ($parsed['head'] as $cell) {
        $h .= '<th scope="col">' . e($cell) . '</th>';
    }
    $h .= '</tr></thead><tbody>';
    foreach ($parsed['rows'] as $row) {
        $h .= '<tr>';
        foreach ($row as $i => $cell) {
            $h .= $i === 0 ? '<th scope="row">' . e($cell) . '</th>' : '<td>' . e($cell) . '</td>';
        }
        $h .= '</tr>';
    }
    return $h . '</tbody></table></div>';
}

/** Colour label of a product: text after " – " in the name, else its colour name. */
function colour_label(array $p): string
{
    $name = (string)$p['name'];
    if (preg_match('/\s+–\s+(.+)$/u', $name, $m)) {
        return trim($m[1]);
    }
    return trim((string)$p['color_name']);
}

/** Style key: the product name with its colour removed ("men’s cotton matty half sleeve polo t-shirt"). */
function style_key(array $p): string
{
    $name = (string)$p['name'];
    if (preg_match('/^(.*?)\s+–\s+.+$/u', $name, $m)) {
        $name = $m[1];
    } else {
        $col = trim((string)$p['color_name']);
        if ($col !== '') {
            $name = (string)preg_replace('/\b' . preg_quote($col, '/') . '\b/iu', ' ', $name);
        }
    }
    return trim((string)preg_replace('/\s+/u', ' ', mb_strtolower($name)));
}

/** Same style in other colours (including $p itself), or [] when there's only one colour. */
function colour_variants(array $p): array
{
    $key = style_key($p);
    $all = db_all(PRODUCT_SELECT . ' WHERE p.is_active = 1 AND p.category_id = ? ORDER BY p.id', [(int)$p['category_id']]);
    $same = array_values(array_filter($all, fn($x) => style_key($x) === $key));
    if (count($same) < 2) {
        return [];
    }
    // Disambiguate duplicate colour names ("Black", "Black (2)")
    $seen = [];
    foreach ($same as &$x) {
        $label = colour_label($x);
        $seen[$label] = ($seen[$label] ?? 0) + 1;
        $x['_colour'] = $seen[$label] > 1 ? $label . ' (' . $seen[$label] . ')' : $label;
    }
    return $same;
}
