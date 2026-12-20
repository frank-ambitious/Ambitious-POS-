# POS starter (PHP 8 + MySQL)
## Install
1. Create the DB: `mysql -u root -p < schema.sql` then `mysql -u root -p < schema_v2.sql` then `schema_v3.sql`, then `schema_v4.sql`, then `schema_v5.sql`, then `schema_v6.sql` (upgrading? run only the newer files). Nightly backups: schedule `backup.sh` with cron.
2. Edit `config.php` (DB user/password).
3. Create the admin: `php install.php admin StrongPass123`
4. Serve this folder with Apache/Nginx + PHP 8 over HTTPS (required in production), open `index.html`.
## How offline works
Sales are saved in the browser queue with a unique UUID first, then uploaded. The server ignores UUIDs it already has, so retries never duplicate a sale. Prices/tax are recalculated server-side.
## Not built yet
Live payment-gateway APIs (see gateways/Gateway.php to add one), receipt logo, payroll. See USER_MANUAL.md.

## Hubtel Mobile Money (Direct Receive Money)
1. In your Hubtel business account get the **API ID**, **API key** and **collection account number** (Programmable keys). The key needs the `mobilemoney-receive-direct` scope.
2. Hubtel only accepts requests from **allowlisted IP addresses**: your server needs a fixed public IP that Hubtel has allowlisted. Many shared hosts will not work.
3. Fill in `hubtel_config.php`. The callback URL must be a public HTTPS address of `hubtel_callback.php`. Confirm the `HUBTEL_CHANNELS` network codes against Hubtel's docs.
4. Run `schema_v6.sql`, then tick **Admin → Settings → Use Hubtel for Mobile Money**.
5. Test in Hubtel's sandbox first (change `HUBTEL_RMP_BASE` / `HUBTEL_STATUS_BASE` to the sandbox hosts Hubtel gives you), then switch to production.
How it works: the cashier chooses Mobile Money, enters the customer's number and network, and the customer approves on their phone. The sale only completes once Hubtel confirms payment (callback, then re-checked directly with Hubtel). Needs internet. Refunds of Mobile Money payments are **not** automated: refund through Hubtel, and the POS refund only returns the stock.
`.htaccess` blocks web access to config/SQL files on Apache. On nginx add a rule that denies `*config.php`, `*.sql`, `*.sh` and `*.md`.
