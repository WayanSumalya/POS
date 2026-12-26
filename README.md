# EPOS – POS + inventory (PWA, offline-capable, live multi-device)

Files: `index.html`, `style.css`, `app.js`, `sw.js`, `manifest.webmanifest`, `icon.svg`, plus the server part `api.php`, `db.php`, `setup.php`, `config.php`.
Host on PHP 8.1+ with MySQL/MariaDB, over HTTPS – required for the crypto API (password hashing), Bluetooth and installing.

## Roles
| | Administrator | Cashier |
|---|---|---|
| Sell, print/reprint receipts | ✔ | ✔ |
| See sales | all, profit | own, today only |
| Items & stock, prices, costs | ✔ | – |
| Void sales, settings, users, backups, CSV | ✔ | – |
| Discount | unlimited | up to the % set by admin |

Admin signs in with a password (8+ chars); cashiers with a 6-digit PIN on a keypad.
First launch → create the admin account. Settings → Team → Add user.

## Inventory tools (admin)
- **Purchasing:** suppliers, purchase orders (draft → ordered → received/partial), receive goods to add stock and update cost, print or share a PO.
- **Stock count (opname):** blind or open count, per category or all items, variance report, apply adjustments (sales during the count are respected).
- **Branding:** shop logo (shown in the app and optionally printed on receipts) and user photos (default is a person icon).

## Customers & loyalty
Customers tab (cashiers can add/look up; only admins edit, adjust points, delete, export). Attach a customer to an order, earn points on the amount paid, redeem points as a discount at checkout. Rates are in Settings → Loyalty program. Voiding a sale reverses points. Receipts show points earned and balance.

**Reseller pricing:** items can have a Reseller price set (Inventory → edit item) alongside the regular retail price. Two ways to switch an order to reseller pricing: tap the "Reseller pricing" chip above the item grid in Sell (quick, no customer needed — resets after each sale), or attach a customer marked "Reseller" in their profile (persists their pricing automatically whenever that customer is picked). Either way, items without a reseller price keep charging retail.

## Receiving
Inventory → Receiving: record deliveries as goods-received notes (GRN-0001…) against a purchase order (partial deliveries supported) or without a PO. Supplier invoice number, cost updates, printable.

## Shop sync — many devices (PHP + MySQL)
All devices of one shop share one MySQL database through `api.php`. Changes from other devices arrive within a few seconds (polled every 5 s). Works offline too: changes wait and are sent when the connection returns.

Setup, moving from the Supabase version, and password reset: see [HOSTINGER.md](HOSTINGER.md) (Indonesian).

How it works: every record is a row (newest change wins); stock is stored as +/- movements, so two devices selling and receiving at the same time add up instead of overwriting each other.

**Server-side roles:** `api.php` always enforces them. A shop account is either `admin` (owner devices) or `cashier` (tablets). Cashier accounts cannot write products, prices, users, settings, voids or stock additions, and cannot read administrator password verifiers.

## Camera barcode scanner
Tap the scan icon in the Sell search bar (scan many items in a row), in an item's SKU field, in the Inventory search, in a stock count (each scan adds 1 to the count), or when adding lines to a purchase order / delivery. Uses Chrome's built-in BarcodeDetector (EAN/UPC, Code 128/39, QR…) – no external code. Needs camera permission and HTTPS. Bluetooth/USB scanners also work by typing into the search box. Set each item's SKU to its barcode.

## Security
- Sign-in: admin password (PBKDF2, 310k rounds) / cashier PIN; 5 wrong attempts → timed lockout. Data is shared through your own MySQL database (shop-account login; cashier limits enforced by `api.php`); shop data is stored as plain JSON on the device and in the database (not encrypted). Backup and CSV files are not encrypted either. Keep the admin shop account private: it can read and write all shop data.
- 5 wrong attempts → timed lockout (30 s, doubling). Failed sign-ins are recorded.
- Auto-lock when idle (default 5 min). Activity log of logins, voids, price/stock changes, discounts, user changes.
- Backup files exported from Settings still work; CSV export is plain text – admin only, password re-check.
- A forgotten admin password cannot be reset from inside the app; keep it safe (the shop data itself stays in the database).
- Limits: a PIN is weaker than a password; someone who can copy this device's browser storage could try to guess PINs offline. Use strong admin passwords, keep USB debugging off, and set a screen lock on the tablet.

## Printing
Settings → Printer: Bluetooth LE (direct), RawBT app (classic Bluetooth), or system print. Cashiers can pair the printer from the Account tab.

## Updating
Re-upload changed files; close and reopen the app twice to load the new version.
