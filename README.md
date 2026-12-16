# Gurajo Paris Business — B2B wholesale storefront

Plain **HTML + CSS + JavaScript + PHP** (no framework, no build step). PHP 8.1+ with PDO (SQLite by default, MySQL optional).

## Run it locally

1. Install PHP 8.1+ (macOS: `brew install php`, or download from php.net / use MAMP / Laravel Herd).
2. From this folder:

   ```bash
   APP_ENV=development php -S localhost:8000 router.php
   ```

   Or double-click `start-server.command`.
3. Open http://localhost:8000. The SQLite database is created on the first visit with the 78 products from business.gurajoparis.com (photos load from the live site's uploads).
4. Create an admin login (CLI only, asks for the password):

   ```bash
   php bin/create-admin.php you@gurajoparis.com "Your Name"
   ```

   Sign in at `/account.php`, then open `/admin/`.

## Deploy (Apache / cPanel shared hosting)

1. Upload everything to the web root (or a sub-folder; paths are auto-detected).
2. Make `data/` writable by PHP (`chmod 750 data`).
3. In `includes/config.php`, set `env` → `production`, `site_url`, `security.force_https` → `true`, and the contact details.
4. Run `php bin/create-admin.php …` over SSH (or temporarily via the host's terminal).
5. The `.htaccess` files block `includes/`, `data/`, `bin/`, dotfiles and database files.

**Nginx:** deny `^/(includes|data|bin)/` and `\.(sqlite|sql|log|md)$`, and route `*.php` to PHP-FPM.

**MySQL:** set the `DB_DRIVER=mysql`, `DB_HOST`, `DB_NAME`, `DB_USER` and `DB_PASS` environment variables (or edit `config.php`), create an empty database, then run `php bin/install.php`.

## Features

| Area | What's included |
|---|---|
| Catalogue | Category bar with counts, mega-menu, search with live suggestions, filters (category, size, colour, price, in-stock), 6 sort options, grid/list view, pagination |
| Product | Front/back gallery, size-matrix ordering with live stock, MOQ check, live order value, volume-tier hints, specs, tier price table, buyer-only reviews, prev/next, related products, recently viewed |
| Basket | Mini-cart drawer, full basket, bulk quantity update, tier progress bar, GST + shipping maths, MOQ/stock validation |
| Checkout | Trade-account login required, GSTIN, Indian states, PIN validation, bank/UPI/COD, atomic stock reservation, order e-mail |
| Account | Register (business + GSTIN), login, lost/reset password, dashboard stats, order history and detail with status timeline, profile, change password |
| Other | Wishlist (guest session → merged on login), contact form with subjects, newsletter, 404, back-to-top, print order. Minimum order, volume tiers and GST add-on are built in but switched off in `includes/config.php` (the live site doesn't use them). |
| Admin `/admin` | Dashboard KPIs + low stock, orders (search/filter/status; cancelling restocks), products (create/edit, prices, MOQ, stock per size, photos), customers, messages + subscriber CSV export |

## Security measures

- **SQL injection:** every query is a PDO prepared statement (native prepares). `LIMIT` values are cast to int.
- **XSS:** all output is escaped with `e()`. JS builds DOM with `textContent` only. A strict **Content-Security-Policy** allows no inline script or style.
- **CSRF:** a per-session token on every POST form and AJAX call (`X-CSRF-Token`), compared with `hash_equals`. Logout is POST-only.
- **Sessions:** HttpOnly + SameSite=Lax (+ Secure on HTTPS) cookies, strict mode, ID regenerated on login/password change and every 30 minutes, 2-hour idle timeout.
- **Passwords:** `password_hash` (bcrypt/argon via `PASSWORD_DEFAULT`) with automatic rehash, 10+ character policy, constant-time dummy check for unknown e-mails.
- **Brute force / spam:** DB-backed rate limits on login (per account and per IP), registration, password reset, contact, newsletter, cart, wishlist and search. Honeypot fields on public forms.
- **Account privacy:** reset and newsletter responses don't reveal whether an e-mail exists. Reset tokens are random, stored hashed, single-use and expire after 1 hour.
- **Commerce integrity:** prices, discounts, GST and shipping are always recalculated server-side. Stock is decremented inside a transaction with `stock >= qty` guards.
- **Access control:** orders are visible to their owner or an admin only. Admin pages check the role and send `noindex`/`no-store`. The admin account is created from the CLI only.
- **Headers:** CSP, X-Frame-Options DENY, nosniff, Referrer-Policy, Permissions-Policy, COOP, and HSTS on HTTPS.
- **Other:** no stack traces in production (logged to `data/logs`), e-mail header-injection protection, CSV-injection-safe export, open-redirect protection, and no script execution in the product images folder.

## Structure

```
index.php  shop.php  product.php  cart.php  checkout.php  order.php
account.php  forgot-password.php  reset-password.php  logout.php
wishlist.php  contact.php  404.php  router.php (dev server only)
api/        cart.php  wishlist.php  newsletter.php  search.php   (JSON)
admin/      index.php  orders.php  products.php  customers.php  messages.php
includes/   bootstrap, config, security, db, install (schema + seed), functions,
            catalog, cart, garments (SVG product art), header/footer, icons
assets/     css/style.css  js/main.js  images/ (favicon, products/)
bin/        install.php  create-admin.php   (CLI only)
data/       SQLite database + logs (web access denied)
```

## Product photos

Products render as tinted vector illustrations until you add photos. Put files in `assets/images/products/` (for example `polo-red-front.webp`), then enter the filenames on the product's admin edit screen.

## Before going live

- Add your real bank/UPI details in `order.php` (search for `XXXX`).
- Set the real social links and contact details in `includes/config.php`.
- Configure PHP `mail()` or an SMTP relay on the server so order, reset and contact e-mails are delivered.
