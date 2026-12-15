# Nepal Biz Pro — bilingual touchscreen-ready POS development build

This project lives on the isolated `nepal-biz-pro` branch.

## Product direction
One business platform for Nepal retail and hospitality:
- Nepali + English interface (Nepali is the default; choice is remembered on the device)
- Browser-based web app and installable PWA shell
- Shared responsive UI intended for desktop, tablet and mobile
- Electron desktop wrapper foundation
- Offline-first local sales storage using IndexedDB
- PHP 8.2+ JSON API and MySQL 8 schema foundation\n- International-ready configuration schema: business locale, timezone, date/number formats, configurable tax rates, payment methods, exchange-rate records and per-sale tax breakdown; Nepal (NP/NPR, Asia/Kathmandu) remains the default

## Current implemented scope
- Responsive bilingual touchscreen-ready POS interface with language switching and larger touch targets.
- Sample product catalogue, cart, payment-method selection, barcode test values and local sale history.
- Local IndexedDB transaction persistence while offline.
- Service-worker app-shell caching.
- PHP API foundation: health check, session login, current-user endpoint, logout, business-scoped product listing, and role-restricted product creation.
- Prepared SQL statements, password verification, session ID rotation, HttpOnly/SameSite cookies, CSRF checks for state-changing requests, and business/branch scoping in product and inventory endpoints.\n- Branch stock listing and controlled stock movements (opening, purchase, return, damage and adjustment), applied in a database transaction with a movement history and audit entry.\n- Supplier records, supplier payable balance calculation, purchase entry with line items, partial supplier payment, and atomic branch-stock increases plus movement/audit records.

## Important limitations
This is an early development build, not a production-ready or certified POS. The browser demo currently uses sample products. The POS UI does not yet call the PHP API, and pending local sales are **not yet uploaded or synchronized**. The sync button intentionally reports that cloud sync is not configured. Do not use this build for live financial records or real customer billing.

The API still needs login rate limiting, password reset, MFA, stronger session lifecycle controls, complete authorization tests, transactional/idempotent sale synchronization, multi-terminal stock conflict handling, full accounting, purchase return/void workflows, supplier payment management UI, and automated security tests before public deployment.

## Local development
1. Install PHP 8.2+ with PDO MySQL and the required extensions (including mbstring).
2. Create a MySQL 8 database and import `database/schema.sql`.
3. Copy `.env.example` to `.env`; set database credentials and keep the file outside the public web root.
4. Configure the web server document root to `public/`. Use HTTPS except for localhost development.
5. Open the site through the PHP-enabled web server; do not open the HTML file directly if you want service-worker/offline features.
6. API health check: `/api.php?action=health`.

## API foundation
- `POST /api.php?action=login` — JSON body: `email`, `password`, `business_id`.
- `GET /api.php?action=me` — current authenticated user and CSRF token.
- `POST /api.php?action=logout` — requires `X-CSRF-Token`.
- `GET /api.php?action=products&branch_id=1` — authenticated, business-scoped products.
- `POST /api.php?action=products` — owner/admin/manager only; requires `X-CSRF-Token`.\n- `GET /api.php?action=stock&branch_id=1` — authenticated branch stock list.\n- `POST /api.php?action=stock` — owner/admin/manager only; JSON fields: `branch_id`, `product_id`, `movement_type`, `quantity`, optional `reference`; requires `X-CSRF-Token`. `damage` accepts a positive quantity and deducts it; `adjustment` accepts a positive or negative change. Negative resulting stock is rejected.\n- `POST /api.php?action=sales` — authenticated cashier/manager checkout; JSON fields: `client_uuid` (UUID), `branch_id`, `invoice_no`, `payment_method` (`cash`, `card`, `qr`, `credit`), optional `discount`, `created_at`, and `items` (`product_id`, `quantity`). The server reads authoritative product prices, checks stock, deducts inventory, records sale items/movements/audit and an idempotency receipt in one transaction; requires `X-CSRF-Token`. A repeated completed client UUID returns the prior result rather than creating a second sale.\n- `GET /api.php?action=suppliers` — list suppliers with purchase total, paid total and outstanding balance.\n- `POST /api.php?action=suppliers` — owner/admin/manager only; JSON fields: `name`, optional `phone`, `email`, `tax_number`, `address`; requires `X-CSRF-Token`.\n- `GET /api.php?action=purchases` — recent purchase history.\n- `POST /api.php?action=purchases` — owner/admin/manager/accountant only; JSON fields: `branch_id`, `supplier_id`, `invoice_no`, optional `purchase_date`, `tax_amount`, `discount`, `paid_amount`, `payment_method`, `payment_reference`, `notes`, and `items` (`product_id`, `quantity`, `unit_cost`). The server calculates totals and updates branch stock in one transaction; requires `X-CSRF-Token`.

Create user passwords with PHP `password_hash($password, PASSWORD_DEFAULT)`. Never store plaintext passwords or commit real secrets.

## Desktop and mobile
The PWA can be installed by supported browsers when served over HTTPS. The `desktop/` folder is an Electron wrapper foundation; platform installers, code signing, printer/cash-drawer integration and update delivery remain to be built and tested. iOS/Android store apps are not yet packaged.

## Offline and synchronization design
Each local sale receives a client UUID and remains pending on the device. The future sync service must be idempotent, enforce tenant/branch permissions, handle duplicate retries, reconcile stock safely, and report conflicts. Two disconnected tills must not both assume they can sell the last unit. Implement per-terminal stock allocation or manager resolution.

## International operation and country compliance\nEach business is designed to select its own country, currency, locale, timezone, tax registration number, tax rates and payment methods. A business can therefore configure branches for its operating region; country-specific tax and invoice rules must be reviewed and configured before use. Multi-currency exchange-rate records and tax breakdown storage are in the schema, but exchange-rate automation, tax calculation in checkout, localized invoice templates, and country-specific legal certification are not implemented yet. Do not assume one tax setup is valid worldwide.\n\n## Nepal launch requirements
Validate VAT and invoice rules with Nepal's Inland Revenue Department (IRD), including any applicable electronic billing requirements, before launch. Also test local printers, barcode scanners, cash drawers, QR payments, backups/restores, security, load, and recovery with real pilot businesses. No IRD certification or compliance approval is claimed.
