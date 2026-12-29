<?php
/**
 * Gurajo Paris B2B — configuration.
 * Secrets can be supplied through environment variables so they never live in the repo.
 */
declare(strict_types=1);

if (!defined('APP')) { http_response_code(403); exit; }

return [
    'app_name'   => 'Gurajo Paris',
    'app_suffix' => 'B2B',
    // 'production' hides errors from visitors; 'development' shows them and reveals reset links on screen.
    'env'        => getenv('APP_ENV') ?: 'production',
    // Leave empty to auto-detect (works in a sub-folder too). Example: '/b2b'
    'base_path'  => '',
    // Full public URL, used in e-mails. Example: 'https://business.gurajoparis.com'
    'site_url'   => getenv('SITE_URL') ?: 'https://business.gurajoparis.com',

    'db' => [
        'driver'      => getenv('DB_DRIVER') ?: 'sqlite',          // 'sqlite' or 'mysql'
        'sqlite_path' => APP_ROOT . '/data/store.sqlite',
        'host'        => getenv('DB_HOST') ?: '127.0.0.1',
        'port'        => (int)(getenv('DB_PORT') ?: 3306),
        'name'        => getenv('DB_NAME') ?: 'gurajo_b2b',
        'user'        => getenv('DB_USER') ?: '',
        'pass'        => getenv('DB_PASS') ?: '',
    ],

    // Product photos are self-hosted in assets/images/products/ (imported with bin/import-images.php).
    // Fallback only: set to the old WordPress uploads URL to load any photo that isn't on disk yet.
    'image_base' => '',

    // Commerce rules (amounts in rupees). The live site shows plain prices with no
    // minimums, volume tiers, tax add-on or shipping charge, so these are all off.
    'currency'                => '₹',
    'gst_rate'                => 0.0,      // % added at checkout (0 = prices are final)
    'shipping_flat'           => 0,
    'free_shipping_threshold' => 0,
    'tiers'                   => [],       // e.g. [[120, 15], [60, 10]] = [min units, % off], highest first
    // Order-value discounts: [minimum cart value in ₹, % off]. The higher one that applies is used.
    'value_tiers'             => [[50000, 2], [100000, 3]],
    'per_page'                => 12,

    // Default shop order: each inner list is a group shown in turn; categories inside a group are mixed
    // one-by-one (T-shirt, lower, T-shirt, lower…). Categories not listed come last.
    'shop_order' => [
        ['t-shirts', 'track-pants-lower'],
        ['shorts'],
    ],

    // Contact details as published on the live Contact Us page.
    'contact' => [
        'phone'      => '+91 98702 84156',
        'phone_href' => '+919870284156',
        'email'      => 'business@gurajoparis.com',
        'address'    => 'Gurgaon, Haryana',
    ],
    // WhatsApp number for the chat button and product enquiries (with country code, digits only). '' hides WhatsApp.
    'whatsapp' => '919870284156',

    // Add real profile URLs to show social icons (the live site only links to the platforms' home pages).
    'social' => [],

    'mail_from'   => 'business@gurajoparis.com',
    'admin_email' => 'business@gurajoparis.com',

    // Private store: every page needs a signed-in, ADMIN-APPROVED customer account.
    // New sign-ups wait for approval in Admin → Customers. false = open shop.
    'private_store' => false,

    // Search engines: true = whole site is noindex, nofollow (meta tag + X-Robots-Tag header on every response).
    'noindex' => true,

    'security' => [
        'session_idle_timeout' => 7200,   // seconds
        'admin_idle_timeout'   => 3600,   // admin panel: signed out after 1 hour idle
        'login_max_attempts'   => 5,
        'login_window'         => 900,    // seconds
        'force_https'          => PHP_SAPI !== 'cli-server',  // set true in production behind HTTPS
    ],
];
