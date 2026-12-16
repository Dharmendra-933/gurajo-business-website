<?php
/**
 * Incremental schema upgrades. Each migration runs once, in order, on SQLite or MySQL,
 * and never deletes data. Applied versions are recorded in schema_migrations.
 */
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

function db_migrate(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    $pk  = $mysql ? 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $ref = $mysql ? 'INT UNSIGNED' : 'INTEGER';
    $eng = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';

    $pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version INT NOT NULL PRIMARY KEY)' . $eng);
    $current = (int)$pdo->query('SELECT COALESCE(MAX(version), 0) FROM schema_migrations')->fetchColumn();

    $migrations = [
        // v1 — coupons, coupon tracking on orders, size charts
        1 => [
            "CREATE TABLE IF NOT EXISTS coupons (
                id $pk,
                code VARCHAR(40) NOT NULL UNIQUE,
                type VARCHAR(10) NOT NULL DEFAULT 'percent',
                value INT NOT NULL,
                min_subtotal INT NOT NULL DEFAULT 0,
                max_uses INT NULL,
                per_user INT NULL DEFAULT 1,
                used_count INT NOT NULL DEFAULT 0,
                starts_at DATETIME NULL,
                ends_at DATETIME NULL,
                is_active SMALLINT NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )$eng",
            "CREATE TABLE IF NOT EXISTS coupon_redemptions (
                id $pk,
                coupon_id $ref NOT NULL,
                user_id $ref NOT NULL,
                order_id $ref NOT NULL,
                amount INT NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE CASCADE,
                FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
            )$eng",
            "ALTER TABLE orders ADD COLUMN coupon_code VARCHAR(40) NULL",
            "ALTER TABLE orders ADD COLUMN coupon_discount INT NOT NULL DEFAULT 0",
            "CREATE TABLE IF NOT EXISTS size_charts (
                id $pk,
                category_id $ref NOT NULL UNIQUE,
                title VARCHAR(120) NOT NULL,
                chart TEXT NOT NULL,
                note TEXT NULL,
                is_active SMALLINT NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
            )$eng",
            "CREATE INDEX idx_redemptions_user ON coupon_redemptions (coupon_id, user_id)",
            'seed_size_chart_drafts',
        ],
        // v2 — admin/staff accounts live in their own table, separate from customers
        2 => [
            "CREATE TABLE IF NOT EXISTS admins (
                id $pk,
                name VARCHAR(120) NOT NULL,
                email VARCHAR(190) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                role VARCHAR(20) NOT NULL DEFAULT 'staff',
                is_active SMALLINT NOT NULL DEFAULT 1,
                last_login_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )$eng",
            'move_admins_out_of_users',
        ],
        // v3 — per-person permissions for staff (JSON list); existing staff keep their old access
        3 => [
            'ALTER TABLE admins ADD COLUMN permissions TEXT NULL',
            "UPDATE admins SET permissions = '[\"orders\",\"customers\",\"messages\"]' WHERE role = 'staff' AND permissions IS NULL",
        ],
        // v4 — private store: customer accounts need admin approval (existing accounts stay approved)
        4 => [
            "ALTER TABLE users ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'approved'",
            'ALTER TABLE users ADD COLUMN status_note VARCHAR(255) NULL',
            'ALTER TABLE users ADD COLUMN reviewed_at DATETIME NULL',
            'CREATE INDEX idx_users_status ON users (status)',
        ],
    ];

    foreach ($migrations as $version => $steps) {
        if ($version <= $current) {
            continue;
        }
        foreach ($steps as $step) {
            if ($step === 'seed_size_chart_drafts') {
                seed_size_chart_drafts($pdo);
                continue;
            }
            if ($step === 'move_admins_out_of_users') {
                // Copy existing admin/staff logins (same e-mail + password) into admins;
                // their website accounts stay as normal customer accounts.
                $pdo->exec("INSERT INTO admins (name, email, password_hash, role, created_at)
                    SELECT u.name, u.email, u.password_hash, u.role, u.created_at FROM users u
                    WHERE u.role IN ('admin', 'staff') AND NOT EXISTS (SELECT 1 FROM admins a WHERE a.email = u.email)");
                $pdo->exec("UPDATE users SET role = 'customer' WHERE role IN ('admin', 'staff')");
                continue;
            }
            try {
                $pdo->exec($step);
            } catch (PDOException $e) {
                // Tolerate re-runs: column/index already exists.
                $msg = strtolower($e->getMessage());
                if (!str_contains($msg, 'duplicate') && !str_contains($msg, 'already exists')) {
                    throw $e;
                }
            }
        }
        $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)')->execute([$version]);
    }
}

/**
 * Size chart TEMPLATES, saved as drafts (hidden). They are general guides only —
 * check against your own garment measurements in Admin → Size charts, then publish.
 */
function seed_size_chart_drafts(PDO $pdo): void
{
    $templates = [
        't-shirts' => ['Polo T-Shirt size chart',
            "Size, Chest (in), Length (in), Shoulder (in)\nXS, 36, 26, 16\nS, 38, 27, 16.5\nM, 40, 28, 17\nL, 42, 29, 17.5\nXL, 44, 30, 18\nXXL, 46, 31, 18.5\n3XL, 48, 32, 19",
            'Garment measurements. For the best fit, compare with a polo you already own.'],
        'track-pants-lower' => ['Lower / Track pant size chart',
            "Size, Waist (in, relaxed), Hip (in), Length (in)\nXS, 26, 36, 38\nS, 28, 38, 39\nM, 30, 40, 40\nL, 32, 42, 41\nXL, 34, 44, 41.5\nXXL, 36, 46, 42\n3XL, 38, 48, 42.5\n4XL, 40, 50, 43\n5XL, 42, 52, 43",
            'Elasticated waist stretches about 4–6 in.'],
        'shorts' => ['Shorts size chart',
            "Size, Waist (in, relaxed), Hip (in), Length (in)\nM, 30, 40, 19\nL, 32, 42, 19.5\nXL, 34, 44, 20\nXXL, 36, 46, 20.5",
            'Elasticated drawcord waist.'],
    ];
    $find = $pdo->prepare('SELECT id FROM categories WHERE slug = ?');
    $ins = $pdo->prepare('INSERT INTO size_charts (category_id, title, chart, note, is_active) VALUES (?, ?, ?, ?, 0)');
    foreach ($templates as $slug => [$title, $chart, $note]) {
        $find->execute([$slug]);
        $cid = $find->fetchColumn();
        if ($cid && !$pdo->query('SELECT 1 FROM size_charts WHERE category_id = ' . (int)$cid)->fetchColumn()) {
            $ins->execute([(int)$cid, $title, $chart, $note]);
        }
    }
}
