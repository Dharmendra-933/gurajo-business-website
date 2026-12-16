<?php
/**
 * Schema + catalogue. Runs automatically on first request with SQLite,
 * or via `php bin/install.php` for MySQL.
 *
 * Catalogue = the 78 products listed on https://business.gurajoparis.com/ (names, prices,
 * stock status, sizes, attributes and photos as published there).
 */
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

function db_install(PDO $pdo): void
{
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $pk  = $mysql ? 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ref = $mysql ? 'INT UNSIGNED' : 'INTEGER';
    $eng = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $schema = [
        "CREATE TABLE IF NOT EXISTS users (
            id $pk,
            name VARCHAR(120) NOT NULL,
            company VARCHAR(160) NULL,
            gstin VARCHAR(15) NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            phone VARCHAR(20) NULL,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'customer',
            address VARCHAR(255) NULL,
            city VARCHAR(80) NULL,
            state VARCHAR(80) NULL,
            pincode VARCHAR(10) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )$eng",
        "CREATE TABLE IF NOT EXISTS categories (
            id $pk,
            parent_id $ref NULL,
            name VARCHAR(80) NOT NULL,
            slug VARCHAR(80) NOT NULL UNIQUE,
            blurb VARCHAR(255) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
        )$eng",
        "CREATE TABLE IF NOT EXISTS products (
            id $pk,
            category_id $ref NOT NULL,
            name VARCHAR(190) NOT NULL,
            slug VARCHAR(190) NOT NULL UNIQUE,
            description TEXT NULL,
            color_name VARCHAR(60) NOT NULL DEFAULT '',
            color_hex VARCHAR(7) NOT NULL DEFAULT '#888888',
            color_family VARCHAR(30) NOT NULL DEFAULT '',
            garment VARCHAR(20) NOT NULL DEFAULT 'tee',
            mrp INT NOT NULL,
            price INT NOT NULL,
            moq INT NOT NULL DEFAULT 1,
            attributes TEXT NULL,
            image VARCHAR(255) NULL,
            image_back VARCHAR(255) NULL,
            gallery TEXT NULL,
            is_new SMALLINT NOT NULL DEFAULT 0,
            is_active SMALLINT NOT NULL DEFAULT 1,
            sold INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (category_id) REFERENCES categories(id)
        )$eng",
        "CREATE TABLE IF NOT EXISTS product_sizes (
            id $pk,
            product_id $ref NOT NULL,
            size VARCHAR(10) NOT NULL,
            stock INT NOT NULL DEFAULT 0,
            sort_order INT NOT NULL DEFAULT 0,
            UNIQUE (product_id, size),
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        )$eng",
        "CREATE TABLE IF NOT EXISTS reviews (
            id $pk,
            product_id $ref NOT NULL,
            user_id $ref NOT NULL,
            rating SMALLINT NOT NULL,
            title VARCHAR(120) NULL,
            body TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (product_id, user_id),
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$eng",
        "CREATE TABLE IF NOT EXISTS orders (
            id $pk,
            order_no VARCHAR(24) NOT NULL UNIQUE,
            user_id $ref NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            units INT NOT NULL DEFAULT 0,
            subtotal INT NOT NULL,
            discount INT NOT NULL DEFAULT 0,
            discount_pct INT NOT NULL DEFAULT 0,
            shipping INT NOT NULL DEFAULT 0,
            tax INT NOT NULL DEFAULT 0,
            total INT NOT NULL,
            payment_method VARCHAR(30) NOT NULL,
            name VARCHAR(120) NOT NULL,
            company VARCHAR(160) NULL,
            gstin VARCHAR(15) NULL,
            email VARCHAR(190) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            address VARCHAR(255) NOT NULL,
            city VARCHAR(80) NOT NULL,
            state VARCHAR(80) NOT NULL,
            pincode VARCHAR(10) NOT NULL,
            notes TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id)
        )$eng",
        "CREATE TABLE IF NOT EXISTS order_items (
            id $pk,
            order_id $ref NOT NULL,
            product_id $ref NULL,
            name VARCHAR(190) NOT NULL,
            color_name VARCHAR(60) NULL,
            size VARCHAR(10) NOT NULL,
            qty INT NOT NULL,
            unit_price INT NOT NULL,
            line_total INT NOT NULL,
            FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
        )$eng",
        "CREATE TABLE IF NOT EXISTS wishlists (
            user_id $ref NOT NULL,
            product_id $ref NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, product_id),
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        )$eng",
        "CREATE TABLE IF NOT EXISTS messages (
            id $pk,
            name VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL,
            phone VARCHAR(20) NULL,
            company VARCHAR(160) NULL,
            subject VARCHAR(60) NOT NULL,
            message TEXT NOT NULL,
            ip VARCHAR(45) NOT NULL,
            is_read SMALLINT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )$eng",
        "CREATE TABLE IF NOT EXISTS subscribers (
            id $pk,
            email VARCHAR(190) NOT NULL UNIQUE,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )$eng",
        "CREATE TABLE IF NOT EXISTS rate_limits (
            id $pk,
            bucket VARCHAR(190) NOT NULL,
            created_at INT NOT NULL
        )$eng",
        "CREATE TABLE IF NOT EXISTS password_resets (
            id $pk,
            user_id $ref NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at INT NOT NULL,
            used SMALLINT NOT NULL DEFAULT 0,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )$eng",
        "CREATE INDEX idx_products_cat ON products (category_id)",
        "CREATE INDEX idx_products_active ON products (is_active)",
        "CREATE INDEX idx_orders_user ON orders (user_id)",
        "CREATE INDEX idx_rate_bucket ON rate_limits (bucket, created_at)",
        "CREATE INDEX idx_resets_hash ON password_resets (token_hash)",
    ];
    foreach ($schema as $sql) {
        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            // Re-running the installer: indexes may already exist.
            if (!str_starts_with($sql, 'CREATE INDEX')) {
                throw $e;
            }
        }
    }

    if ((int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn() === 0) {
        seed_catalog($pdo);
    }
}

function seed_catalog(PDO $pdo): void
{
    $pdo->beginTransaction();

    // Category tree exactly as on the live site's menu.
    $cats = [
        // slug => [name, parent slug]
        'men'               => ['Men', null],
        't-shirts'          => ['T-Shirts', 'men'],
        'jackets'           => ['Jackets', 'men'],
        'shorts'            => ['Shorts', 'men'],
        'accessories'       => ['Accessories', 'men'],
        'mufflers'          => ['Mufflers', 'accessories'],
        'socks'             => ['Socks', 'accessories'],
        'track-pants-lower' => ['Track Pants (Lower)', 'men'],
    ];
    $catIds = [];
    $order = 0;
    $ins = $pdo->prepare('INSERT INTO categories (parent_id, name, slug, blurb, sort_order) VALUES (?, ?, ?, NULL, ?)');
    foreach ($cats as $slug => [$name, $parent]) {
        $ins->execute([$parent ? $catIds[$parent] : null, $name, $slug, $order++]);
        $catIds[$slug] = (int)$pdo->lastInsertId();
    }

    // Product lines: category, sizes, default stock per size, attribute table, description.
    // Default stock (null) = not published on the live listing → placeholder of 20; adjust in Admin → Products.
    $sock = fn(string $colour) => ['Color' => $colour, 'Size' => 'Free Size', 'Fit' => 'Ankle', 'Season' => 'All Season', 'Care instructions' => 'Machine wash cold'];
    $lines = [
        'scarf' => ['mufflers', 'scarf', ['One Size'],
            ['Color' => 'Charcoal Grey', 'Material' => '100% Cashmere', 'Pattern' => 'Solid', 'Season' => 'Winter', 'Care instructions' => 'Dry clean only'],
            "100% Premium Cashmere\nSoft and smooth feel\nLightweight and warm\nSmooth natural fall\nClassic fringe edges\n\nA winter essential in 100% cashmere. The charcoal grey shade pairs easily with coats and blazers, finished with classic fringe edges and subtle Gurajo Paris detailing."],
        'shorts' => ['shorts', 'shorts', ['M', 'L', 'XL', 'XXL'],
            ['Fabric' => 'NS', 'Fit type' => 'Relaxed Fit', 'Length' => 'Standard Length', 'Number Of Pockets' => '2', 'Care instructions' => 'Machine Wash'], ''],
        'ankle' => ['socks', 'socks', ['Free Size'], null,
            'Soft socks in a breathable cotton blend with a contrast band at the top, a snug band at mid-foot and reinforced heel and toe.'],
        'crew' => ['socks', 'socks', ['Free Size'], null,
            'Classic crew-length socks in a soft, breathable cotton blend with a ribbed cuff and reinforced heels and toes.'],
        'loafer' => ['socks', 'socks', ['Free Size'], null,
            'Low-cut no-show socks in soft, breathable fabric with a stretchy fit and clean edges.'],
        'cotton-polo' => ['t-shirts', 'polo', ['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL'],
            ['Fabric' => 'Cotton Matty', 'Fit type' => 'Regular Fit', 'Sleeve type' => 'Half Sleeve', 'Collar style' => 'Polo Collar', 'Length' => 'Regular Length'], ''],
        'poly-polo-hs' => ['t-shirts', 'polo', ['XS', 'S', 'M', 'L', 'XL'],
            ['Fabric' => 'Polyester Matty', 'Fit type' => 'Regular Fit', 'Sleeve type' => 'Half Sleeve', 'Collar style' => 'Polo Collar', 'Length' => 'Regular Length'], ''],
        'poly-polo-fs' => ['t-shirts', 'polo-fs', ['XS', 'S', 'M', 'L', 'XL'],
            ['Fabric' => 'Polyester Matty', 'Fit type' => 'Regular Fit', 'Sleeve type' => 'Full Sleeve', 'Collar style' => 'Polo Collar', 'Length' => 'Regular Length'], ''],
        'check-terry' => ['track-pants-lower', 'jogger', ['M', 'L', 'XL', 'XXL'],
            ['Fabric' => 'Check Terry', 'Length' => 'Full Length', 'Fit type' => 'Regular Fit', 'Care instructions' => 'Machine Wash'], ''],
        'ns-plain' => ['track-pants-lower', 'jogger', ['M', 'L', 'XL', 'XXL'],
            ['Fabric' => 'NS', 'Length' => 'Full Length', 'Fit type' => 'Regular Fit', 'Care instructions' => 'Machine Wash'], ''],
        'ns-cargo' => ['track-pants-lower', 'cargo', ['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL', '5XL'],
            ['Fabric' => 'NS', 'Length' => 'Full Length', 'Fit type' => 'Regular Fit', 'Care instructions' => 'Machine Wash'], ''],
        'ns-check-cargo' => ['track-pants-lower', 'cargo', ['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL', '5XL'],
            ['Fabric' => 'NS Check', 'Length' => 'Full Length', 'Fit type' => 'Regular Fit', 'Care instructions' => 'Machine Wash'], ''],
        'terry-jogger' => ['track-pants-lower', 'cargo', ['M', 'L', 'XL', 'XXL'],
            ['Fabric' => 'Terry', 'Length' => 'Full Length', 'Fit type' => 'Regular Fit', 'Care instructions' => 'Machine Wash'], ''],
        'nylon-terry' => ['track-pants-lower', 'jogger', ['M', 'L', 'XL', 'XXL'],
            ['Fabric' => 'Nylon Terry', 'Length' => 'Full Length', 'Fit type' => 'Regular Fit', 'Care instructions' => 'Machine Wash'], ''],
    ];

    // [slug, name, line, colour, regular ₹, sale ₹, image (wp-content/uploads path, full size), oos, per-size stock|null, gallery|null]
    $S = "Men’s Relaxed Fit Sports Shorts – ";
    $products = [
        ['gurajo-paris-mens-cashmere-scarf-charcoal-grey', 'Gurajo Paris Men’s Cashmere Scarf – Charcoal Grey', 'scarf', 'Charcoal Grey', 1199, 719.40, '2026/09/1-scaled-1.png', false, null, null],
        ['mens-relaxed-fit-sports-shorts-beige', $S . 'Beige', 'shorts', 'Beige', 899, 269, '2026/09/Beige-1.png', false, ['M' => 29, 'L' => 29, 'XL' => 29, 'XXL' => 14],
            ['2026/09/Beige-1.png', '2026/09/FInal-Updated-Shorts-with-logo-June-26-7.png', '2026/09/FInal-Updated-Shorts-with-logo-June-26-26.png']],
        ['mens-relaxed-fit-sports-shorts-black', $S . 'Black', 'shorts', 'Black', 899, 269, '2026/09/Black-3.png', false, null, null],
        ['mens-relaxed-fit-sports-shorts-charcoal-grey', $S . 'Charcoal Grey', 'shorts', 'Charcoal Grey', 899, 269, '2026/09/Light-Black-3.png', false, null, null],
        ['mens-relaxed-fit-sports-shorts-dark-grey', $S . 'Dark Grey', 'shorts', 'Dark Grey', 899, 269, '2026/09/Dark-Grey-5.png', false, null, null],
        ['mens-relaxed-fit-sports-shorts-dusty-green', $S . 'Dusty Green', 'shorts', 'Dusty Green', 899, 269, '2026/09/Dusty-Green-2.png', false, null, null],
        ['mens-relaxed-fit-sports-shorts-light-grey', $S . 'Light Grey', 'shorts', 'Light Grey', 899, 269, '2026/09/Light-Grey-9.png', false, null, null],
        ['mens-relaxed-fit-sports-shorts-mouse', $S . 'Mouse', 'shorts', 'Mouse', 899, 269, '2026/09/MOUSE-2.png', false, null, null],
        ['gurajo-paris-mens-ankle-socks-black', 'Gurajo Paris Men’s Ankle Socks – Black', 'ankle', 'Black with White', 199, 59, '2026/09/5-1.png', true, null,
            ['2026/09/5-1.png', '2026/09/8-1-1.png', '2026/09/7-1-1.png', '2026/09/6-1-1.png']],
        ['gurajo-paris-mens-ankle-socks-white', 'Gurajo Paris Men’s Ankle Socks – White', 'ankle', 'White', 199, 59, '2026/09/1-1.png', true, null, null],
        ['gurajo-paris-mens-crew-socks-white', 'Gurajo Paris Men’s Crew Socks – White', 'crew', 'White', 199, 59, '2026/09/1-4-800x1200-1.webp', true, null, null],
        ['gurajo-paris-mens-invisible-loafer-socks-black', 'Gurajo Paris Men’s Invisible Loafer Socks – Black', 'loafer', 'Black', 199, 59, '2026/09/5-2-800x1200-1.webp', true, null,
            ['2026/09/5-2-800x1200-1.webp', '2026/09/7-2-1.webp', '2026/09/8-2-1.webp', '2026/09/5-2-800x1200-1-1.webp']],
        ['gurajo-paris-mens-invisible-loafer-socks-grey', 'Gurajo Paris Men’s Invisible Loafer Socks – Grey', 'loafer', 'Grey', 199, 59, '2026/09/14-800x1200-1.webp', true, null, null],
        ['gurajo-paris-mens-invisible-loafer-socks-navy', 'Gurajo Paris Men’s Invisible Loafer Socks – Navy', 'loafer', 'Navy', 199, 59, '2026/09/13.webp', true, null, null],
        ['gurajo-paris-mens-invisible-loafer-socks-white', 'Gurajo Paris Men’s Invisible Loafer Socks – White', 'loafer', 'White', 199, 59, '2026/09/1-2-800x1200-1.webp', true, null, null],
        ['gurajo-paris-mens-crew-socks-black', 'Gurajo Paris Men’s Crew Socks – Black', 'crew', 'Black', 199, 59, '2026/09/12-3-1.png', true, null,
            ['2026/09/12-3-1.png', '2026/09/11-3-1-1.png', '2026/09/10-3-1.png', '2026/09/9-3-800x1200-1.png']],
        ['gurajo-paris-mens-crew-socks-grey', 'Gurajo Paris Men’s Crew Socks – Grey', 'crew', 'Grey', 199, 59, '2026/09/5-3-800x1200-1.png', true, null, null],
        ['gurajo-paris-mens-crew-socks-navy-blue', 'Gurajo Paris Men’s Crew Socks – Navy Blue', 'crew', 'Navy Blue', 199, 59, '2026/09/13-1-800x1200-1.png', true, null, null],
        ['mens-black-check-terry-plain-lower', 'Men’s Black Check Terry Plain Lower', 'check-terry', 'Black', 1399, 419, '2026/10/black2.png', false, ['M' => 3, 'L' => 3, 'XL' => 3, 'XXL' => 2],
            ['2026/10/black2.png', '2026/10/Updated-Lower-June-26-new-Pattern-20.png', '2026/10/Updated-Lower-June-26-new-Pattern-21.png', '2026/10/Updated-Lower-June-26-new-Pattern-22.png']],
        ['mens-black-cotton-matty-half-sleeve-polo-t-shirt', 'Men’s Black Cotton Matty Half Sleeve Polo T-Shirt', 'cotton-polo', 'Black', 1199, 359, '2026/09/Black-2.png', false,
            ['XS' => 27, 'S' => 91, 'M' => 187, 'L' => 187, 'XL' => 59, 'XXL' => 23, '3XL' => 11], ['2026/09/Black-2.png', '2026/09/25.png', '2026/09/26.png']],
        ['mens-black-ns-cargo-pant', 'Men’s Black NS Cargo Pant', 'ns-cargo', 'Black', 1399, 419, '2026/10/Updated-Lower-June-26-new-Pattern-57.png', false, null,
            ['2026/10/Updated-Lower-June-26-new-Pattern-57.png', '2026/10/Updated-Lower-June-26-new-Pattern-58.png', '2026/10/Updated-Lower-June-26-new-Pattern-59.png', '2026/10/Updated-Lower-June-26-new-Pattern-60.png']],
        ['mens-black-ns-check-cargo', 'Men’s Black NS Check Cargo', 'ns-check-cargo', 'Black', 1449, 434, '2026/10/black-7.png', false, null,
            ['2026/10/black-7.png', '2026/10/Updated-Lower-June-26-new-Pattern-2026-09-17T122558.118.png', '2026/10/Updated-Lower-June-26-new-Pattern-2026-09-17T122610.349.png', '2026/10/Updated-Lower-June-26-new-Pattern-2026-09-17T122626.321.png']],
        ['mens-black-ns-plain-lower', 'Men’s Black NS Plain Lower', 'ns-plain', 'Black', 1399, 419, '2026/10/Updated-Lower-June-26-new-Pattern-65.png', false, ['M' => 3, 'L' => 3, 'XL' => 3, 'XXL' => 2],
            ['2026/10/Updated-Lower-June-26-new-Pattern-65.png', '2026/10/Updated-Lower-June-26-new-Pattern-66.png', '2026/10/Updated-Lower-June-26-new-Pattern-67.png', '2026/10/Updated-Lower-June-26-new-Pattern-68.png']],
        ['mens-black-polyester-matty-full-sleeve-polo-t-shirt', 'Men’s Black Polyester Matty Full Sleeve Polo T-Shirt', 'poly-polo-fs', 'Black', 1049, 314, '2026/09/Black.png', false,
            ['XS' => 1, 'S' => 3, 'M' => 3, 'L' => 3, 'XL' => 1], ['2026/09/Black.png', '2026/09/40.png', '2026/09/41.png', '2026/09/42.png']],
        ['mens-black-polyester-matty-half-sleeve-polo-t-shirt-2', 'Men’s Black Polyester Matty Half Sleeve Polo T-Shirt', 'poly-polo-hs', 'Black', 999, 299, '2026/09/Black-8-1.png', false, null, null],
        ['mens-black-polyester-matty-half-sleeve-polo-t-shirt', 'Men’s Black Polyester Matty Half Sleeve Polo T-Shirt', 'poly-polo-hs', 'Black', 999, 299, '2026/09/Black-2-1.png', false,
            ['XS' => 11, 'S' => 49, 'M' => 49, 'L' => 49, 'XL' => 11], ['2026/09/Black-2-1.png', '2026/09/87.png', '2026/09/88.png']],
        ['mens-camel-polyester-matty-half-sleeve-polo-t-shirt', 'Men’s Camel Polyester Matty Half Sleeve Polo T-Shirt', 'poly-polo-hs', 'Camel', 999, 299, '2026/09/Camel.png', false, null, null],
        ['mens-black-terry-cargo-joggers', 'Men’s Black Terry Cargo Joggers', 'terry-jogger', 'Black', 1449, 434, '2026/10/Updated-Lower-June-26-new-Pattern-33.png', false, ['M' => 5, 'L' => 5, 'XL' => 5, 'XXL' => 2],
            ['2026/10/Updated-Lower-June-26-new-Pattern-33.png', '2026/10/Updated-Lower-June-26-new-Pattern-30.png', '2026/10/Updated-Lower-June-26-new-Pattern-31.png', '2026/10/Updated-Lower-June-26-new-Pattern-32.png']],
        ['mens-charcoal-grey-ns-plain-lower', 'Men’s Charcoal Grey NS Plain Lower', 'ns-plain', 'Charcoal Grey', 1399, 419, '2026/10/Charchol-Grey.png', false, null, null],
        ['mens-cool-brown-cotton-matty-half-sleeve-polo-t-shirt', 'Men’s Cool Brown Cotton Matty Half Sleeve Polo T-Shirt', 'cotton-polo', 'Cool Brown', 1199, 359, '2026/09/Cool-Brown-COTTON-Matty.png', false, null, null],
        ['mens-cool-brown-cotton-matty-half-sleeve-polo-t-shirt-2', 'Men’s Cool Brown Cotton Matty Half Sleeve Polo T-Shirt', 'cotton-polo', 'Cool Brown', 1199, 359, '2026/09/Cool-Brown.png', false, null, null],
        ['mens-creamish-white-cotton-matty-half-sleeve-polo-t-shirt', 'Men’s Creamish White Cotton Matty Half Sleeve Polo T-Shirt', 'cotton-polo', 'Creamish White', 1199, 359, '2026/09/White-Creamish.png', false, null, null],
        ['mens-dark-beige-ns-plain-lower', 'Men’s Dark Beige NS Plain Lower', 'ns-plain', 'Dark Beige', 1399, 419, '2026/10/Dark-Beidge.png', false, null, null],
        ['mens-dark-charcoal-grey-check-terry-plain-lower', 'Men’s Dark Charcoal Grey Check Terry Plain Lower', 'check-terry', 'Dark Charcoal Grey', 1399, 419, '2026/10/black-6-1.png', false, null, null],
        ['mens-dark-grey-polyester-matty-full-sleeve-polo-t-shirt', 'Men’s Dark Grey Polyester Matty Full Sleeve Polo T-Shirt', 'poly-polo-fs', 'Dark Grey', 1049, 314, '2026/09/Dark-Grey.png', false, null, null],
        ['mens-dark-grey-polyester-matty-half-sleeve-polo-t-shirt', 'Men’s Dark Grey Polyester Matty Half Sleeve Polo T-Shirt', 'poly-polo-hs', 'Dark Grey', 999, 299, '2026/09/Dark-Grey-2.png', false, null, null],
        ['mens-dark-red-cotton-matty-half-sleeve-polo-t-shirt', 'Men’s Dark Red Cotton Matty Half Sleeve Polo T-Shirt', 'cotton-polo', 'Dark Red', 1199, 359, '2026/09/Final-T-shirt-June-with-logo-2026-79.png', false, null, null],
        ['mens-dark-teal-blue-cotton-matty-half-sleeve-polo-t-shirt', 'Men’s Dark Teal Blue Cotton Matty Half Sleeve Polo T-Shirt', 'cotton-polo', 'Dark Teal Blue', 1199, 359, '2026/09/Dark-Teal-Blue.png', false, null, null],
        ['mens-grey-check-terry-plain-lower', 'Men’s Grey Check Terry Plain Lower', 'check-terry', 'Grey', 1399, 419, '2026/10/Grey-1.png', false, null, null],
        ['mens-grey-ns-plain-lower', 'Men’s Grey NS Plain Lower', 'ns-plain', 'Grey', 1399, 419, '2026/10/Grey-3.png', false, null, null],
        ['mens-grey-khaki-ns-plain-lower-2', 'Men’s Grey Khaki NS Plain Lower', 'ns-plain', 'Grey Khaki', 1399, 419, '2026/10/grey-khaki-1.png', false, null, null],
        ['mens-grey-khaki-ns-plain-lower', 'Men’s Grey Khaki NS Plain Lower', 'ns-plain', 'Grey Khaki', 1399, 419, '2026/10/grey-khaki.png', false, null, null],
        ['mens-grey-ns-check-cargo', 'Men’s Grey NS Check Cargo', 'ns-check-cargo', 'Grey', 1449, 434, '2026/10/grey-4.png', false, null, null],
        ['mens-charcoal-grey-nylon-terry-plain-lower', 'Men’s Charcoal Grey Nylon Terry Plain Lower', 'nylon-terry', 'Charcoal Grey', 1599, 479, '2026/10/Grey-2.png', false, ['M' => 3, 'L' => 3, 'XL' => 3, 'XXL' => 2],
            ['2026/10/Grey-2.png', '2026/10/Updated-Lower-June-26-new-Pattern-47.png', '2026/10/Updated-Lower-June-26-new-Pattern-48.png']],
        ['mens-grey-terry-cargo-joggers', 'Men’s Grey Terry Cargo Joggers', 'terry-jogger', 'Grey', 1449, 434, '2026/10/Updated-Lower-June-26-new-Pattern-38.png', false, null, null],
        ['mens-khaki-check-terry-plain-lower', 'Men’s Khaki Check Terry Plain Lower', 'check-terry', 'Khaki', 1399, 419, '2026/10/Khaki.png', false, null, null],
        ['mens-khaki-ns-cargo-pant', 'Men’s Khaki NS Cargo Pant', 'ns-cargo', 'Khaki', 1399, 419, '2026/10/Updated-Lower-June-26-new-Pattern-53.png', false, null, null],
        ['mens-khaki-terry-cargo-joggers', 'Men’s Khaki Terry Cargo Joggers', 'terry-jogger', 'Khaki', 1449, 434, '2026/10/Updated-Lower-June-26-new-Pattern-34.png', false, null, null],
        ['mens-light-beige-check-terry-plain-lower', 'Men’s Light Beige Check Terry Plain Lower', 'check-terry', 'Light Beige', 1399, 419, '2026/10/Light-Begide.png', false, null, null],
        ['mens-charcoal-grey-ns-cargo-pant', 'Men’s Charcoal Grey NS Cargo Pant', 'ns-cargo', 'Charcoal Grey', 1399, 419, '2026/10/Updated-Lower-June-26-new-Pattern-61.png', false, null, null],
        ['mens-light-grey-ns-plain-lower-2', 'Men’s Light Grey NS Plain Lower', 'ns-plain', 'Light Grey', 1399, 419, '2026/10/Light-Grey-7.png', false, null, null],
        ['mens-light-grey-ns-plain-lower', 'Men’s Light Grey NS Plain Lower', 'ns-plain', 'Light Grey', 1399, 419, '2026/10/Light-Grey-6.png', false, null, null],
        ['mens-light-grey-ns-check-cargo', 'Men’s Light Grey NS Check Cargo', 'ns-check-cargo', 'Light Grey', 1449, 434, '2026/10/Light-Grey-8.png', false, null, null],
        ['mens-light-grey-polyester-matty-full-sleeve-polo-t-shirt', 'Men’s Light Grey Polyester Matty Full Sleeve Polo T-Shirt', 'poly-polo-fs', 'Light Grey', 1049, 314, '2026/09/Light-Grey.png', false, null, null],
        ['mens-light-grey-polyester-matty-half-sleeve-polo-t-shirt', 'Men’s Light Grey Polyester Matty Half Sleeve Polo T-Shirt', 'poly-polo-hs', 'Light Grey', 999, 299, '2026/09/Light-Grey-2.png', false, null, null],
        ['mens-light-grey-polyester-matty-half-sleeve-polo-t-shirt-2', 'Men’s Light Grey Polyester Matty Half Sleeve Polo T-Shirt', 'poly-polo-hs', 'Light Grey', 999, 299, '2026/09/Light-Grey-3.png', false, null, null],
        ['mens-light-khaki-check-terry-plain-lower', 'Men’s Light Khaki Check Terry Plain Lower', 'check-terry', 'Light Khaki', 1399, 419, '2026/10/Light-Khakhi.png', false, null, null],
        ['mens-light-navy-blue-ns-check-cargo', 'Men’s Light Navy Blue NS Check Cargo', 'ns-check-cargo', 'Light Navy Blue', 1449, 434, '2026/10/Dark-Gray-2.png', false, null, null],
        ['mens-light-olive-grey-ns-cargo-pant', 'Men’s Light Olive Grey NS Cargo Pant', 'ns-cargo', 'Light Olive Grey', 1399, 419, '2026/10/Updated-Lower-June-26-new-Pattern-49.png', false, null, null],
        ['mens-light-olive-grey-ns-check-cargo', 'Men’s Light Olive Grey NS Check Cargo', 'ns-check-cargo', 'Light Olive Grey', 1449, 434, '2026/10/Light-Olive-Grey-1.png', false, null, null],
        ['mens-light-olive-ns-check-cargo', 'Men’s Light Olive NS Check Cargo', 'ns-check-cargo', 'Light Olive', 1449, 434, '2026/10/Light-Olive-1.png', false, null, null],
        ['mens-light-olive-terry-cargo-joggers', 'Men’s Light Olive Terry Cargo Joggers', 'terry-jogger', 'Light Olive', 1449, 434, '2026/10/Updated-Lower-June-26-new-Pattern-26.png', false, null, null],
        ['mens-light-sky-blue-cotton-matty-half-sleeve-polo-t-shirt', 'Men’s Light Sky Blue Cotton Matty Half Sleeve Polo T-Shirt', 'cotton-polo', 'Light Sky Blue', 1199, 359, '2026/09/Light-Sky.png', false, null, null],
        ['mens-maroon-cotton-matty-half-sleeve-polo-t-shirt', 'Men’s Maroon Cotton Matty Half Sleeve Polo T-Shirt', 'cotton-polo', 'Maroon', 1199, 359, '2026/09/Maroon-100-COTTON-Matty-1.png', false, null, null],
        ['mens-maroon-polyester-matty-full-sleeve-polo-t-shirt', 'Men’s Maroon Polyester Matty Full Sleeve Polo T-Shirt', 'poly-polo-fs', 'Maroon', 1049, 314, '2026/09/Maroon.png', false, null, null],
        ['mens-maroon-polyester-matty-half-sleeve-polo-t-shirt', 'Men’s Maroon Polyester Matty Half Sleeve Polo T-Shirt', 'poly-polo-hs', 'Maroon', 999, 299, '2026/09/Maroon-2.png', false, null, null],
        ['mens-mustard-polyester-matty-half-sleeve-polo-t-shirt', 'Men’s Mustard Polyester Matty Half Sleeve Polo T-Shirt', 'poly-polo-hs', 'Mustard', 999, 299, '2026/09/Mustard.png', false, null, null],
        ['mens-navy-blue-ns-check-cargo', 'Men’s Navy Blue NS Check Cargo', 'ns-check-cargo', 'Navy Blue', 1449, 434, '2026/10/Updated-Lower-June-26-new-Pattern-2026-09-17T123809.666.png', false, null, null],
        ['mens-olive-green-ns-check-cargo', 'Men’s Olive Green NS Check Cargo', 'ns-check-cargo', 'Olive Green', 1449, 434, '2026/10/Olive-Green-1.png', false, null, null],
        ['mens-olive-green-terry-cargo-joggers', 'Men’s Olive Green Terry Cargo Joggers', 'terry-jogger', 'Olive Green', 1449, 434, '2026/10/Updated-Lower-June-26-new-Pattern-41.png', false, null, null],
        ['mens-black-ns-plain-lower-2', 'Men’s Black NS Plain Lower', 'ns-plain', 'Black', 1399, 419, '2026/10/dark-grey-4.png', false, null, null],
        ['mens-charcoal-grey-ns-plain-lower-2', 'Men’s Charcoal Grey NS Plain Lower', 'ns-plain', 'Charcoal Grey', 1399, 419, '2026/10/oilive-grey.png', false, null, null],
        ['mens-red-cotton-matty-half-sleeve-polo-t-shirt', 'Men’s Red Cotton Matty Half Sleeve Polo T-Shirt', 'cotton-polo', 'Red', 1199, 359, '2026/09/Red-COTTON-Matty.png', false, null, null],
        ['mens-rust-orange-polyester-matty-full-sleeve-polo-t-shirt', 'Men’s Rust Orange Polyester Matty Full Sleeve Polo T-Shirt', 'poly-polo-fs', 'Rust Orange', 999, 299, '2026/09/Rust-Orange.png', false, null, null],
        ['mens-rust-orange-polyester-matty-half-sleeve-polo-t-shirt', 'Men’s Rust Orange Polyester Matty Half Sleeve Polo T-Shirt', 'poly-polo-hs', 'Rust Orange', 999, 299, '2026/09/Rust-Orange-2.png', false, null, null],
        ['mens-white-polyester-matty-full-sleeve-polo-t-shirt', 'Men’s White Polyester Matty Full Sleeve Polo T-Shirt', 'poly-polo-fs', 'White', 1049, 314, '2026/09/White-2.png', false, null, null],
        ['mens-white-polyester-matty-half-sleeve-polo-t-shirt', 'Men’s White Polyester Matty Half Sleeve Polo T-Shirt', 'poly-polo-hs', 'White', 999, 299, '2026/09/White-3.png', false, null, null],
        ['mens-yellow-polyester-matty-full-sleeve-polo-t-shirt', 'Men’s Yellow Polyester Matty Full Sleeve Polo T-Shirt', 'poly-polo-fs', 'Yellow', 1049, 314, '2026/09/Yellow.png', false, null, null],
    ];

    $insP = $pdo->prepare('INSERT INTO products (category_id, name, slug, description, color_name, color_hex, color_family, garment,
        mrp, price, moq, attributes, image, gallery, is_new, sold, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, 0, 0, ?)');
    $insS = $pdo->prepare('INSERT INTO product_sizes (product_id, size, stock, sort_order) VALUES (?, ?, ?, ?)');

    // Full photo sets from each live product page (main photo first).
    $galleries = is_file(APP_ROOT . '/includes/galleries.php') ? require APP_ROOT . '/includes/galleries.php' : [];

    $count = count($products);
    foreach ($products as $i => [$slug, $name, $lineKey, $colour, $mrp, $sale, $image, $oos, $stock, $gallery]) {
        if (!empty($galleries[$slug])) {
            $gallery = $galleries[$slug];
            $image = $gallery[0];
        }
        [$cat, $garment, $sizes, $attrs, $desc] = $lines[$lineKey];
        $attrs = $attrs ?? $sock($colour);
        if (!isset($attrs['Color'])) {
            $attrs = ['Color' => $colour] + $attrs;
        }
        if (!isset($attrs['Size']) && $sizes !== ['One Size']) {
            $attrs['Size'] = implode(', ', $sizes);
        }
        $insP->execute([
            $catIds[$cat], $name, $slug, $desc, $colour, '#888888', '', $garment,
            (int)round($mrp * 100), (int)round($sale * 100), json_encode($attrs, JSON_UNESCAPED_UNICODE),
            $image, $gallery ? json_encode($gallery) : null,
            date('Y-m-d H:i:s', time() - $i * 3600),   // keeps the live site's listing order for "Sort by latest"
        ]);
        $pid = (int)$pdo->lastInsertId();
        foreach ($sizes as $k => $size) {
            $qty = $oos ? 0 : ($stock[$size] ?? 20);
            $insS->execute([$pid, $size, $qty, $k]);
        }
    }

    $pdo->commit();
}
