<?php
declare(strict_types=1);
require dirname(__DIR__) . '/includes/bootstrap.php';

$q = get_str('q', 80);
if (mb_strlen($q) < 2) {
    json_response(['ok' => true, 'items' => []]);
}
if (rate_limited('search:' . client_ip(), 120, 60)) {
    json_response(['ok' => false, 'items' => []], 429);
}
rate_hit('search:' . client_ip());

$res = catalog_search(['q' => $q, 'per_page' => 6, 'page' => 1, 'sort' => 'popularity']);
json_response([
    'ok'    => true,
    'total' => $res['total'],
    'more'  => url('shop.php', ['q' => $q]),
    'items' => array_map(fn($p) => [
        'name'  => $p['name'],
        'cat'   => $p['category_name'],
        ...(current_user() ? ['price' => money((int)$p['price'])] : []),
        'url'   => product_url($p),
        'hex'   => $p['color_hex'],
        'img'   => ($im = product_images($p)) ? product_image_url($im[0], true) : '',
    ], $res['items']),
]);
