# eMart4U

eMart4U is a multi-vendor marketplace for Nepal. Approved sellers list their own products. A customer can buy from more than one seller in a single checkout. The platform keeps a commission that is stored on each sale.

The shop is PHP 8.3, with MySQL or MariaDB in production and SQLite for local use. There is no Node.js app and no JavaScript build step.

Phase 1 is the working marketplace: seller approval, product price and stock, a two-seller cash-on-delivery order, fulfillment, commission, and payout balance. Vouchers, wishlist, reviews, returns, CSV import, Nepali language switching, eSewa, Khalti checkout, subscriptions, sponsored listings, and courier APIs are not in the main navigation yet.

## Local setup

You need PHP 8.3 or newer with the `pdo_sqlite`, `gd`, `fileinfo`, and `mbstring` extensions. `pdo_mysql` is required only when you point the app at MySQL or MariaDB.

From the project folder:

```powershell
copy api\config.sample.php api\config.php
php api\setup.php
php -S 127.0.0.1:8080 router.php
```

Open http://127.0.0.1:8080

`api/config.php` is gitignored. The sample file uses SQLite at `data/emart4u.sqlite`. Setup creates the tables and, on an empty user table, the demo accounts below. Running setup again does not reset those passwords.

If this folder still has the older single-owner `products` table, setup imports those rows onto the first approved seller and skips the two-seller demo catalog. Delete `data/emart4u.sqlite` and run setup again to load the split demo shops.

Check the Phase 1 rules against a temporary database:

```powershell
php scripts\verify-phase1.php
php -l index.php
```

There is no `npm` lint, TypeScript check, or production asset build. `php -l` is the syntax check. `scripts/verify-phase1.php` is the behavior check.

## Demo accounts

Every demo password is labeled for local testing. Change them before a public launch.

| Role | Email | Password | Store |
| --- | --- | --- | --- |
| Admin | admin@emart4u.test | DemoAdmin!234 | Platform |
| Seller | home@emart4u.test | DemoSeller!234 | Himalayan Home (Demo), approved |
| Seller | gadgets@emart4u.test | DemoSeller!234 | Valley Gadgets (Demo), approved |
| Seller | pending@emart4u.test | DemoSeller!234 | Pending Crafts (Demo), waiting for approval |
| Customer | customer@emart4u.test | DemoCustomer!234 | Kathmandu delivery address |

The customer address is in Kathmandu, so the seeded delivery fee is Rs. 100. The default commission is 8% and is saved on each seller fulfillment. Category rates and the Valley Gadgets 5% override exist, and they stay off until an admin turns those switches on in Fees.

## Environment variables

Set these in the host environment or in `api/config.php`. Environment values override the file.

| Variable | Purpose |
| --- | --- |
| `EMART_DB_DRIVER` | `sqlite` or `mysql` |
| `EMART_SQLITE_PATH` | SQLite file path |
| `EMART_DB_HOST` | Database host. Use `localhost` for a PHP app on Hostinger |
| `EMART_DB_PORT` | `3306` |
| `EMART_DB_NAME` | Database name |
| `EMART_DB_USER` | Database user |
| `EMART_DB_PASSWORD` | Database password |
| `EMART_BASE_PATH` | URL prefix if the app is not at the domain root, such as `/shop` |
| `EMART_ESEWA_PRODUCT_CODE` | Reserved. Checkout does not offer eSewa yet |
| `EMART_ESEWA_SECRET` | Reserved |
| `EMART_KHALTI_SECRET` | Reserved |

Do not commit `api/config.php`, `data/*.sqlite`, or files uploaded under `uploads/products/`.

## What Phase 1 does

- An admin approves a seller from Admin → Sellers.
- An approved seller adds a product, then changes price and stock from the product list. Price and stock go live immediately.
- A customer searches, adds items from two sellers, and sees the delivery fee and full NPR total before confirming cash on delivery.
- Checkout writes one customer order and one fulfillment per seller.
- The seller ships with a courier name and tracking number, then marks the shipment delivered.
- The admin sees gross sales, stored commission, refund adjustments, and the outstanding payout. The payout page shows that calculation before it can be marked complete.
- Cash on delivery can be turned off per delivery zone. Karnali is off in the demo data.
- Stock is reduced inside a database transaction. A cancellation before shipping puts the units back.
- Sellers can change only their own products and shipments.

## Hostinger

This matches Hostinger’s published Web and Cloud hosting, not a specific account. Those plans use MariaDB (MySQL-compatible) and let you choose the PHP version in hPanel. Hostinger recommends PHP 8.3 or newer. A PHP app on the same account connects with host `localhost`; port `3306` is for remote clients. Node.js is not required. This app is not an Hostinger AI Builder site.

Live upload and live payment activation stay pending your approval. When you choose to deploy:

1. In hPanel, set the site’s PHP version to 8.3 or newer and confirm `pdo_mysql`, `gd`, `fileinfo`, and `mbstring` are enabled.
2. Create a MySQL database and user under Databases → MySQL Databases.
3. Upload the project so `index.php` is in the site’s document root (`public_html` on a primary domain).
4. Copy `api/config.sample.php` to `api/config.php` on the server. Set `driver` to `mysql`, host to `localhost`, and the database name, user, and password from hPanel. Leave eSewa and Khalti disabled.
5. Run `php api/setup.php` from SSH, or open `https://your-domain/api/setup.php` once. Then change the demo passwords or remove those users.
6. Confirm `includes/`, `scripts/`, `sql/`, and `data/` are not web-readable. The included `.htaccess` files deny them on Apache. `uploads/products/.htaccess` blocks script execution.
7. Do not turn on live eSewa or Khalti credentials until that checkout flow is built and you approve it.

`sql/schema.mysql.sql` matches the tables setup creates. Use `php api/setup.php` so demo data and settings are loaded as well.
