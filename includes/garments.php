<?php
/**
 * Vector product illustrations, tinted per colourway.
 * If a product has a real photo (products.image / image_back), that is used instead.
 */
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

function garment_types(): array
{
    return [
        'tee' => 'Crew T-Shirt', 'polo' => 'Polo (half sleeve)', 'polo-fs' => 'Polo (full sleeve)',
        'jacket' => 'Jacket', 'shorts' => 'Shorts', 'cargo' => 'Cargo Pants', 'jogger' => 'Joggers',
        'socks' => 'Socks', 'scarf' => 'Scarf',
    ];
}

function hex_is_light(string $hex): bool
{
    $hex = ltrim($hex, '#');
    if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
        return false;
    }
    [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160;
}

function garment_svg(string $type, string $hex, string $view = 'front', string $label = ''): string
{
    $fill = preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? $hex : '#888888';
    $light = hex_is_light($fill);
    $line = $light ? 'rgba(0,0,0,.22)' : 'rgba(255,255,255,.22)';
    $shade = $light ? 'rgba(0,0,0,.07)' : 'rgba(0,0,0,.22)';
    $mark = $light ? 'rgba(0,0,0,.45)' : 'rgba(255,255,255,.75)';
    $back = $view === 'back';

    $body = '';
    switch ($type) {
        case 'polo':
        case 'tee':
            $body = '<path d="M72 38 L50 46 L24 76 L44 96 L58 86 L58 172 L142 172 L142 86 L156 96 L176 76 L150 46 L128 38 Q100 58 72 38 Z" fill="' . $fill . '"/>'
                  . '<path d="M58 86 L58 172 L84 172 L84 92 Z" fill="' . $shade . '"/>'
                  . '<path d="M44 96 L58 86 M156 96 L142 86" stroke="' . $line . '" stroke-width="2" fill="none"/>';
            if ($type === 'polo' && !$back) {
                $body .= '<path d="M72 38 L88 62 L100 50 L112 62 L128 38 Q100 50 72 38 Z" fill="' . $fill . '" stroke="' . $line . '" stroke-width="2"/>'
                       . '<path d="M100 50 L100 84" stroke="' . $line . '" stroke-width="2"/>'
                       . '<circle cx="100" cy="64" r="2.2" fill="' . $line . '"/><circle cx="100" cy="76" r="2.2" fill="' . $line . '"/>';
            } elseif (!$back) {
                $body .= '<path d="M76 40 Q100 62 124 40" stroke="' . $line . '" stroke-width="4" fill="none"/>';
            } else {
                $body .= '<path d="M78 40 Q100 48 122 40" stroke="' . $line . '" stroke-width="4" fill="none"/>';
            }
            break;

        case 'polo-fs':
        case 'jacket':
            $body = '<path d="M72 36 L50 44 L34 78 L26 160 L44 163 L58 98 L58 174 L142 174 L142 98 L156 163 L174 160 L166 78 L150 44 L128 36 Q100 54 72 36 Z" fill="' . $fill . '"/>'
                  . '<path d="M58 98 L58 174 L82 174 L82 100 Z" fill="' . $shade . '"/>'
                  . '<path d="M26 160 L44 163 M156 163 L174 160" stroke="' . $line . '" stroke-width="5"/>';
            if ($type === 'jacket') {
                $body .= '<path d="M58 168 L142 168" stroke="' . $line . '" stroke-width="7"/>'
                       . '<path d="M72 36 Q100 46 128 36 L124 26 Q100 34 76 26 Z" fill="' . $fill . '" stroke="' . $line . '" stroke-width="2"/>';
                if (!$back) {
                    $body .= '<path d="M100 40 L100 168" stroke="' . $line . '" stroke-width="2.5"/>'
                           . '<path d="M68 120 L84 120 M116 120 L132 120" stroke="' . $line . '" stroke-width="2"/>';
                } else {
                    $body .= '<path d="M58 70 Q100 84 142 70" stroke="' . $line . '" stroke-width="1.5" fill="none"/>';
                }
            } elseif (!$back) {
                $body .= '<path d="M72 36 L88 60 L100 48 L112 60 L128 36 Q100 48 72 36 Z" fill="' . $fill . '" stroke="' . $line . '" stroke-width="2"/>'
                       . '<path d="M100 48 L100 82" stroke="' . $line . '" stroke-width="2"/>';
            }
            break;

        case 'shorts':
            $body = '<rect x="54" y="44" width="92" height="14" rx="3" fill="' . $fill . '" stroke="' . $line . '" stroke-width="2"/>'
                  . '<path d="M54 58 L146 58 L156 146 L108 150 L100 100 L92 150 L44 146 Z" fill="' . $fill . '"/>'
                  . '<path d="M54 58 L44 146 L70 148 L74 64 Z" fill="' . $shade . '"/>';
            if (!$back) {
                $body .= '<path d="M96 58 Q94 70 100 76 Q106 70 104 58" stroke="' . $mark . '" stroke-width="1.6" fill="none"/>'
                       . '<path d="M64 62 Q72 80 62 92 M136 62 Q128 80 138 92" stroke="' . $line . '" stroke-width="2" fill="none"/>';
            } else {
                $body .= '<rect x="112" y="72" width="22" height="20" rx="2" stroke="' . $line . '" stroke-width="2" fill="none"/>';
            }
            break;

        case 'cargo':
        case 'jogger':
            $body = '<rect x="64" y="22" width="72" height="12" rx="3" fill="' . $fill . '" stroke="' . $line . '" stroke-width="2"/>'
                  . '<path d="M64 34 L136 34 L144 176 L110 178 L100 74 L90 178 L56 176 Z" fill="' . $fill . '"/>'
                  . '<path d="M64 34 L56 176 L74 177 L78 40 Z" fill="' . $shade . '"/>';
            if ($type === 'jogger') {
                $body .= '<path d="M57 168 L89 170 M111 170 L143 168" stroke="' . $line . '" stroke-width="6"/>';
            } else {
                $body .= '<rect x="58" y="104" width="22" height="26" rx="2" fill="' . $fill . '" stroke="' . $line . '" stroke-width="2"/>'
                       . '<rect x="120" y="104" width="22" height="26" rx="2" fill="' . $fill . '" stroke="' . $line . '" stroke-width="2"/>';
            }
            if (!$back) {
                $body .= '<path d="M96 34 Q94 46 100 52 Q106 46 104 34" stroke="' . $mark . '" stroke-width="1.6" fill="none"/>';
            }
            break;

        case 'socks':
            $one = 'M0 0 L32 0 L32 92 Q32 108 50 112 L76 118 Q90 122 86 138 L16 138 Q0 138 0 120 Z';
            $body = '<g transform="translate(46 30)"><path d="' . $one . '" fill="' . $fill . '" stroke="' . $line . '" stroke-width="2"/>'
                  . '<path d="M0 10 L32 10 M0 16 L32 16" stroke="' . $line . '" stroke-width="2"/></g>'
                  . '<g transform="translate(78 44)"><path d="' . $one . '" fill="' . $fill . '" stroke="' . $line . '" stroke-width="2"/>'
                  . '<path d="M0 10 L32 10 M0 16 L32 16" stroke="' . $line . '" stroke-width="2"/></g>';
            break;

        case 'scarf':
            $body = '<path d="M70 30 L106 30 L106 150 L70 150 Z" fill="' . $fill . '"/>'
                  . '<path d="M96 46 L132 46 L132 166 L96 166 Z" fill="' . $fill . '" stroke="' . $line . '" stroke-width="1.5"/>'
                  . '<path d="M70 30 Q100 20 132 46" stroke="' . $line . '" stroke-width="2" fill="none"/>'
                  . '<path d="M72 150 L72 162 M78 150 L78 162 M84 150 L84 162 M90 150 L90 162 M98 166 L98 178 M104 166 L104 178 M110 166 L110 178 M116 166 L116 178 M122 166 L122 178 M128 166 L128 178" stroke="' . $fill . '" stroke-width="2.5"/>'
                  . '<path d="M70 70 L106 70 M70 110 L106 110 M96 86 L132 86 M96 126 L132 126" stroke="' . $line . '" stroke-width="1.2"/>';
            break;
    }

    // Tiny brand tag on fronts
    if (!$back && in_array($type, ['tee', 'polo', 'polo-fs', 'jacket'], true)) {
        $body .= '<text x="122" y="80" font-family="Inter, system-ui, sans-serif" font-size="8" font-weight="600" fill="' . $mark . '">GP</text>';
    }
    if ($back && in_array($type, ['tee', 'polo', 'polo-fs', 'jacket'], true)) {
        $body .= '<text x="100" y="78" text-anchor="middle" font-family="Inter, system-ui, sans-serif" font-size="7" font-weight="600" letter-spacing="2" fill="' . $mark . '">GURAJO PARIS</text>';
    }

    $aria = $label !== '' ? ' role="img" aria-label="' . e($label) . '"' : ' aria-hidden="true"';
    return '<svg class="garment" viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg"' . $aria . '>'
         . '<ellipse cx="100" cy="186" rx="62" ry="5" fill="rgba(0,0,0,.06)"/>' . $body . '</svg>';
}

/** Safe image path? Letters, digits, dot, dash, underscore and folders only — no "..", no URLs. */
function valid_image_path(?string $path): bool
{
    return is_string($path) && $path !== '' && !str_contains($path, '..')
        && (bool)preg_match('#^[A-Za-z0-9_\-/.]+\.(jpe?g|png|webp)$#i', $path);
}

/**
 * Public URL for a product image path (relative to assets/images/products/).
 * Local files are always preferred (self-hosted). If a "YYYY/MM/..." file isn't on disk yet and
 * config image_base is set, it is loaded from the old WordPress uploads instead.
 * $thumb = true returns the small version ("-thumb.webp" locally, "-406x406" on WordPress).
 */
function product_image_url(string $path, bool $thumb = false): string
{
    $dir = APP_ROOT . '/assets/images/products/';
    $base = rtrim((string)config('image_base', ''), '/');
    if ($base !== '' && preg_match('#^\d{4}/\d{2}/#', $path) && !is_file($dir . $path)) {
        if ($thumb) {
            $path = (string)preg_replace('/\.(jpe?g|png|webp)$/i', '-406x406.$1', $path);
        }
        return $base . '/' . $path;
    }
    if ($thumb) {
        $t = (string)preg_replace('/\.(jpe?g|png|webp)$/i', '-thumb.webp', $path);
        if (is_file($dir . $t)) {
            $path = $t;
        }
    }
    return url('assets/images/products/' . $path);
}

/** All photos of a product (main image first, then the gallery), de-duplicated. */
function product_images(array $p): array
{
    $list = [];
    if (valid_image_path($p['image'] ?? null)) {
        $list[] = $p['image'];
    }
    foreach ((array)json_decode((string)($p['gallery'] ?? ''), true) as $g) {
        if (valid_image_path(is_string($g) ? $g : null)) {
            $list[] = $g;
        }
    }
    if (valid_image_path($p['image_back'] ?? null)) {
        $list[] = $p['image_back'];
    }
    return array_values(array_unique($list));
}

/** Product image: photo if present (index 0 = main, 1 = second view…), otherwise the illustration. */
function product_media(array $p, string $view = 'front', bool $thumb = true): string
{
    $imgs = product_images($p);
    $idx = $view === 'back' ? 1 : (is_int($view) ? $view : 0);
    $alt = $p['name'] . ($view === 'back' ? ' — alternate view' : '');
    if (isset($imgs[$idx])) {
        return '<img src="' . e(product_image_url($imgs[$idx], $thumb)) . '" alt="' . e($alt) . '" loading="lazy" decoding="async">';
    }
    if ($imgs) {
        return $view === 'back' ? '' : '<img src="' . e(product_image_url($imgs[0], $thumb)) . '" alt="' . e($alt) . '" loading="lazy" decoding="async">';
    }
    return garment_svg((string)$p['garment'], (string)$p['color_hex'], $view, $alt);
}

function swatch(string $hex, string $title = ''): string
{
    $fill = preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? $hex : '#888888';
    return '<svg class="swatch" viewBox="0 0 16 16" aria-hidden="true"><circle cx="8" cy="8" r="7" fill="' . $fill . '" stroke="rgba(0,0,0,.18)"/>'
         . ($title !== '' ? '<title>' . e($title) . '</title>' : '') . '</svg>';
}
