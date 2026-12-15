# Nepal Biz Pro — Cross-device POS foundation

This is an isolated project folder on the `nepal-biz-pro` branch.

## Product target
One business system across:
- Browser-based web app
- Installable PWA on Android/iOS and desktop
- Desktop wrapper (Electron) for Windows/macOS/Linux
- Offline-first POS with IndexedDB queue and later synchronization
- Central PHP 8.2+ / MySQL 8 cloud API

## Current prototype scope
Responsive POS screen, product list, cart, offline local transaction queue, service-worker app shell, and PHP API/schema foundation.

## Run locally
1. Install PHP 8.2+ with PDO MySQL.
2. Create a MySQL database and import `database/schema.sql`.
3. Copy `.env.example` to `.env` and set DB credentials and a long APP_KEY.
4. Serve `public/` over HTTPS (or localhost for development).
5. Open `public/index.html`. For production, configure the server to route `/api.php` and static files under the same origin.

## Desktop
The PWA is installable in supported browsers. The `desktop/` folder contains an Electron wrapper configuration for packaging the same web app. Build signing and platform installers are deployment tasks.

## Offline and synchronization design
Sales are first stored locally with a UUID and `pending` status. The sync endpoint must be called when connectivity returns. The server must enforce unique transaction UUIDs, idempotency, per-branch stock rules, and conflict reporting. Do not assume two disconnected tills can safely sell the same last unit; configure stock allocation per terminal or require manager resolution.

## Production readiness
This is an early engineering foundation, not a certified commercial POS. Before customer deployment implement full authentication/session hardening, branch and tenant isolation, server-side permission checks, idempotent sync, audit trail, backup/restore drills, automated tests, monitoring, TLS, printer/cash-drawer integrations, VAT/e-billing compliance validation with Nepal IRD, and an independent security review. Never use demo credentials or sample data in production.
