<?php
/**
 * Session cart. Only product id, size and quantity are stored client-side-of-server;
 * prices, stock and discounts are ALWAYS recalculated from the database.
 */
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

const CART_MAX_QTY = 5000;
const CART_MAX_LINES = 200;

function cart_raw(): array
{
    $c = $_SESSION['cart'] ?? [];
    return is_array($c) ? $c : [];
}

function cart_key(int $productId, string $size): string
{
    return $productId . '|' . $size;
}

/** Validate product+size and set quantity (0 removes). Returns [ok, message, finalQty]. */
function cart_set(int $productId, string $size, int $qty, bool $add = false): array
{
    $row = db_one('SELECT p.id, p.name, s.stock FROM products p JOIN product_sizes s ON s.product_id = p.id
                   WHERE p.id = ? AND s.size = ? AND p.is_active = 1', [$productId, $size]);
    if (!$row) {
        return [false, 'That product or size is no longer available.', 0];
    }
    $cart = cart_raw();
    $key = cart_key($productId, $size);
    $current = (int)($cart[$key] ?? 0);
    $target = $add ? $current + $qty : $qty;
    $target = max(0, min(CART_MAX_QTY, $target));

    if ($target === 0) {
        unset($cart[$key]);
        $_SESSION['cart'] = $cart;
        return [true, 'Removed from your order.', 0];
    }
    $stock = (int)$row['stock'];
    if ($stock <= 0) {
        return [false, $row['name'] . ' (' . $size . ') is out of stock.', $current];
    }
    $msg = '';
    if ($target > $stock) {
        $target = $stock;
        $msg = 'Only ' . $stock . ' available in size ' . $size . ' — quantity adjusted.';
    }
    if (!isset($cart[$key]) && count($cart) >= CART_MAX_LINES) {
        return [false, 'Your order has too many lines. Please check out or contact us for very large orders.', $current];
    }
    $cart[$key] = $target;
    $_SESSION['cart'] = $cart;
    return [true, $msg, $target];
}

function cart_clear(): void
{
    unset($_SESSION['cart']);
}

function cart_units(): int
{
    return array_sum(array_map('intval', cart_raw()));
}

/** Volume tier for a number of units: ['pct'=>int, 'next'=>?[units, pct]] */
function volume_tier(int $units): array
{
    $tiers = config('tiers', []);
    usort($tiers, fn($a, $b) => $a[0] <=> $b[0]);
    $pct = 0;
    $next = null;
    foreach ($tiers as [$min, $p]) {
        if ($units >= $min) {
            $pct = $p;
        } elseif ($next === null) {
            $next = [$min, $p];
        }
    }
    return ['pct' => $pct, 'next' => $next];
}

/** Order-value tiers from config, lowest first: [[min paise, pct], ...]. */
function value_tiers(): array
{
    $tiers = [];
    foreach ((array)config('value_tiers', []) as $t) {
        if (is_array($t) && count($t) === 2 && (int)$t[0] > 0 && (int)$t[1] > 0 && (int)$t[1] <= 90) {
            $tiers[] = [(int)$t[0] * 100, (int)$t[1]];
        }
    }
    usort($tiers, fn($a, $b) => $a[0] <=> $b[0]);
    return $tiers;
}

/** Discount for a cart value (paise): ['pct'=>int, 'next'=>?[paise still needed, pct]] */
function value_tier(int $subtotal): array
{
    $pct = 0;
    $next = null;
    foreach (value_tiers() as [$min, $p]) {
        if ($subtotal >= $min) {
            $pct = max($pct, $p);
        } elseif ($next === null && $p > $pct) {
            $next = [$min - $subtotal, $p];
        }
    }
    return ['pct' => $pct, 'next' => $next];
}

/** "2% off on orders above ₹50,000 · 3% off above ₹1,00,000" */
function value_tiers_text(): string
{
    $parts = [];
    foreach (value_tiers() as $i => [$min, $p]) {
        $parts[] = $p . '% off' . ($i === 0 ? ' on orders' : '') . ' above ' . money($min);
    }
    return implode(' · ', $parts);
}

/** Full cart, priced from DB. Silently drops lines whose product disappeared. */
function cart_lines(): array
{
    $raw = cart_raw();
    if (!$raw) {
        return [];
    }
    $ids = [];
    foreach (array_keys($raw) as $k) {
        $ids[] = (int)explode('|', (string)$k, 2)[0];
    }
    $ids = array_values(array_unique($ids));
    $products = array_column(products_by_ids($ids), null, 'id');

    $stockRows = db_all('SELECT product_id, size, stock FROM product_sizes WHERE product_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
    $stock = [];
    foreach ($stockRows as $r) {
        $stock[$r['product_id'] . '|' . $r['size']] = (int)$r['stock'];
    }

    $lines = [];
    $clean = [];
    foreach ($raw as $key => $qty) {
        [$pid, $size] = array_pad(explode('|', (string)$key, 2), 2, '');
        $pid = (int)$pid;
        $qty = (int)$qty;
        if (!isset($products[$pid], $stock[$key]) || $qty <= 0) {
            continue;
        }
        $p = $products[$pid];
        $clean[$key] = $qty;
        $lines[] = [
            'key'        => $key,
            'product'    => $p,
            'size'       => $size,
            'qty'        => $qty,
            'stock'      => $stock[$key],
            'unit_price' => (int)$p['price'],
            'line_total' => (int)$p['price'] * $qty,
        ];
    }
    $_SESSION['cart'] = $clean;
    return $lines;
}

/** Totals + validation issues (MOQ, stock) for a set of lines. */
function cart_totals(array $lines): array
{
    $subtotal = 0;
    $units = 0;
    $perProduct = [];
    $issues = [];

    foreach ($lines as $l) {
        $subtotal += $l['line_total'];
        $units += $l['qty'];
        $pid = (int)$l['product']['id'];
        $perProduct[$pid]['units'] = ($perProduct[$pid]['units'] ?? 0) + $l['qty'];
        $perProduct[$pid]['product'] = $l['product'];
        if ($l['qty'] > $l['stock']) {
            $issues[] = $l['product']['name'] . ' (' . $l['size'] . '): only ' . $l['stock'] . ' left in stock.';
        }
    }
    foreach ($perProduct as $pp) {
        $moq = (int)$pp['product']['moq'];
        if ($pp['units'] < $moq) {
            $issues[] = $pp['product']['name'] . ': minimum order is ' . $moq . ' pcs (you have ' . $pp['units'] . ').';
        }
    }

    // Best of: unit-count tiers and order-value tiers (they don't stack).
    $tier = volume_tier($units);
    $vt = value_tier($subtotal);
    $pct = max($tier['pct'], $vt['pct']);
    $hint = '';
    if ($units > 0 && $tier['next'] && $tier['next'][1] > $pct) {
        $hint = 'Add ' . ($tier['next'][0] - $units) . ' more pcs to get ' . $tier['next'][1] . '% off.';
    } elseif ($units > 0 && $vt['next'] && $vt['next'][1] > $pct) {
        $hint = 'Add ' . money($vt['next'][0], true) . ' more to get ' . $vt['next'][1] . '% off your order.';
    }
    $tier = ['pct' => $pct, 'next' => $tier['next']];
    $discount = (int)round($subtotal * $pct / 100);
    $afterDiscount = $subtotal - $discount;

    // Coupon (code in session; validity and amount always re-checked here)
    $coupon = null;
    $couponDiscount = 0;
    $couponError = '';
    $code = (string)($_SESSION['coupon'] ?? '');
    if ($code !== '' && $units > 0) {
        $c = coupon_find($code);
        $problem = $c ? coupon_problem($c, $afterDiscount, current_user()) : 'This coupon is no longer valid.';
        if ($problem === null) {
            $coupon = $c;
            $couponDiscount = coupon_amount($c, $afterDiscount);
        } else {
            $couponError = $problem;
        }
    }
    $afterCoupon = $afterDiscount - $couponDiscount;

    $freeAt = (int)config('free_shipping_threshold') * 100;
    $shipping = ($units === 0 || $afterCoupon >= $freeAt) ? 0 : (int)config('shipping_flat') * 100;
    $tax = (int)round(($afterCoupon + $shipping) * (float)config('gst_rate') / 100);

    return [
        'units'           => $units,
        'subtotal'        => $subtotal,
        'discount_pct'    => $tier['pct'],
        'discount'        => $discount,
        'next_tier'       => $tier['next'],
        'discount_hint'   => $hint,
        'coupon'          => $coupon,
        'coupon_code'     => $code,
        'coupon_discount' => $couponDiscount,
        'coupon_error'    => $couponError,
        'shipping'        => $shipping,
        'free_ship_at'    => $freeAt,
        'tax'             => $tax,
        'total'           => $afterCoupon + $shipping + $tax,
        'issues'          => $issues,
    ];
}

/** JSON-safe summary for the mini-cart drawer. */
function cart_summary(): array
{
    if (!current_user()) return ['units' => 0, 'lines' => []];
    $lines = cart_lines();
    $t = cart_totals($lines);
    return [
        'units'    => $t['units'],
        'subtotal' => money($t['subtotal'], true),
        'discount' => ($t['discount'] + $t['coupon_discount']) > 0
            ? ('−' . money($t['discount'] + $t['coupon_discount'], true) . ($t['coupon'] ? ' (' . $t['coupon']['code'] . ')' : ' (' . $t['discount_pct'] . '%)'))
            : '',
        'total'    => money($t['subtotal'] - $t['discount'] - $t['coupon_discount'], true),
        'hint'     => $t['discount_hint'],
        'lines'    => array_map(fn($l) => [
            'key'   => $l['key'],
            'name'  => $l['product']['name'],
            'url'   => product_url($l['product']),
            'size'  => $l['size'],
            'qty'   => $l['qty'],
            'price' => money($l['unit_price'], true),
            'total' => money($l['line_total'], true),
            'hex'   => preg_match('/^#[0-9a-fA-F]{6}$/', $l['product']['color_hex']) ? $l['product']['color_hex'] : '#888888',
            'img'   => ($im = product_images($l['product'])) ? product_image_url($im[0], true) : '',
        ], $lines),
    ];
}
