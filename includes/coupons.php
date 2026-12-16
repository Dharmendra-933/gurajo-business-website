<?php
/**
 * Coupon codes. Only the code is kept in the session; the discount is always
 * recalculated server-side from the database and re-validated inside the checkout transaction.
 */
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

function coupon_normalize(string $code): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9_\-]/', '', $code) ?? '');
}

function coupon_find(string $code): ?array
{
    $code = coupon_normalize($code);
    return ($code !== '' && strlen($code) <= 40) ? db_one('SELECT * FROM coupons WHERE code = ?', [$code]) : null;
}

/** Discount in paise for a base amount (after any volume discount). */
function coupon_amount(array $c, int $base): int
{
    if ($base <= 0) {
        return 0;
    }
    $amount = $c['type'] === 'fixed'
        ? (int)$c['value']
        : (int)round($base * min(100, max(0, (int)$c['value'])) / 100);
    return max(0, min($base, $amount));
}

/** Returns a customer-facing reason the coupon can't be used, or null if it's valid. */
function coupon_problem(array $c, int $base, ?array $user): ?string
{
    $now = time();
    if ((int)$c['is_active'] !== 1) {
        return 'This coupon is not active.';
    }
    if ($c['starts_at'] && strtotime((string)$c['starts_at']) > $now) {
        return 'This coupon is not valid yet.';
    }
    if ($c['ends_at'] && strtotime((string)$c['ends_at']) < $now) {
        return 'This coupon has expired.';
    }
    if ($c['max_uses'] !== null && (int)$c['used_count'] >= (int)$c['max_uses']) {
        return 'This coupon has reached its usage limit.';
    }
    if ((int)$c['min_subtotal'] > 0 && $base < (int)$c['min_subtotal']) {
        return 'Add ' . money((int)$c['min_subtotal'] - $base, true) . ' more to use ' . $c['code'] . ' (minimum order ' . money((int)$c['min_subtotal']) . ').';
    }
    if ($user && $c['per_user'] !== null) {
        $used = (int)db_value('SELECT COUNT(*) FROM coupon_redemptions WHERE coupon_id = ? AND user_id = ?', [(int)$c['id'], (int)$user['id']]);
        if ($used >= (int)$c['per_user']) {
            return 'You have already used this coupon.';
        }
    }
    return null;
}

function coupon_label(array $c): string
{
    return $c['type'] === 'fixed' ? money((int)$c['value']) . ' off' : (int)$c['value'] . '% off';
}
