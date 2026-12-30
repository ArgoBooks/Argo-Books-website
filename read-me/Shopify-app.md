# Argo Books for Shopify

Prices here are in Canadian dollars, except the plan prices Shopify bills, which are in US dollars because Shopify bills apps only in US dollars.

## What the app does

Argo Books for Shopify is a small embedded app at `https://argorobots.com/shopify/` that runs inside the Shopify admin. A merchant installs it from the Shopify App Store and sees this month's sales, refunds, Shopify fees, payouts and the sales tax they have collected, straight from their own orders. Pairing the store with Argo Books on their computer brings every order, refund, fee and payout into their books, with each order's tax split by agency. A paid Shopify plan unlocks Argo Books Premium on the paired computer with no key to type.

The server keeps an index of each store's orders (totals, tax lines and the destination country and region), fed by order webhooks, a one-time bulk read of past orders and a cron. It never keeps customer names, or any part of an address beyond the destination country and region: when the desktop asks for orders, the full detail is read from Shopify at that moment and passed straight through.

A gift card sold is left out of the order's sales, because Shopify counts a gift card as a sale only when it is spent. An order that sold nothing but gift cards does not count and is not offered to the desktop. Each line the desktop receives carries `is_gift_card`, and the desktop leaves those lines out of the sale too.

## The two Shopify apps

One Shopify app has one app URL, and production and dev share one database, so there are two apps in the Partner organization:

| App | Handle | App URL | Config file |
|---|---|---|---|
| Argo Books | `argo-books` | `https://argorobots.com/shopify/` | `shopify-app/shopify.app.toml` |
| Argo Books (dev) | `argo-books-dev` | `https://dev.argorobots.com/shopify/` | `shopify-app/shopify.app.dev.toml` |

Each server's `.env` holds its own app's client id and secret. The config files declare the scopes, the app URL and the webhook subscriptions; `shopify app deploy` (with `--config dev` for the dev app) sends them to Shopify. The web server refuses every request for `shopify-app/`.

Plans are set in the Partner Dashboard with Shopify App Pricing, never in code:

| Handle | Billed by Shopify | Canadian copy | Trial |
|---|---|---|---|
| `free` | US\$0 | CA\$0 | none; the first 50 counting orders of each month go to the desktop |
| `premium` | US\$11 every 30 days | CA\$15 a month | 14 days |
| `premium-payroll` | US\$22 every 30 days | CA\$30 a month | 14 days |

A development store can approve a paid plan at no charge and keep it. On production a paid plan therefore unlocks Premium only when Shopify says the store is not a development store (`Shop.plan.partnerDevelopment`, read into `partner_development` each time a session token is exchanged, and when the app opens on a store whose value is still missing) and the plan's price reads as more than US\$0. A development store, a store not read yet and a price in any other shape all give the free plan, unless the store is listed in `SHOPIFY_NO_CHARGE_SHOPS`. The dev server gives a paid plan its Premium on any store, so testing on the dev app still works.

## Where the code lives

- `shopify/index.php` and `shopify/api/`: the embedded pages and the JSON they call, signed in with App Bridge session tokens.
- `shopify/lib/`: the library every Shopify file includes. The web server refuses direct requests for it.
- `webhooks/shopify.php`: every webhook Shopify sends, checked with the HMAC of the raw body.
- `api/shopify/`: the endpoints the paired desktop calls, with its connection token as a bearer token.
- `cron/shopify_sync.php`: payouts, order refreshes, plan checks and cleanup.
- `admin/shopify/`: the admin page.

The embedded pages are framed by the Shopify admin, so `shopify/.htaccess` removes the site-wide `X-Frame-Options` header and each page sends its own `Content-Security-Policy` from `shopify_frame_csp()`, which lets only that store's admin frame it. The root `.htaccess` sets its own policy on every path outside the embedded app's `/shopify/` folder, so `/admin/shopify/` and `/api/shopify/` keep it. It uses a positive `env=` test, because LiteSpeed ignores both `setifempty` and `env=!`.

The staging password on `dev.argorobots.com` (`dev-gate.php`) lets `/shopify/`, `/webhooks/shopify.php` and `/api/shopify/` through, because Shopify cannot answer a password prompt and each of them checks its own credentials.

## Environment variables

Set these in each server's `.env`: production values in the production file, dev values in the sandbox file.

| Key | Value |
|---|---|
| `SHOPIFY_API_KEY` | The app's client id |
| `SHOPIFY_API_SECRET` | The app's client secret, which signs session tokens and webhooks |
| `SHOPIFY_APP_HANDLE` | `argo-books` or `argo-books-dev` |
| `SHOPIFY_APP_GID` | `gid://shopify/App/{app id}` |
| `SHOPIFY_PARTNER_ID` | The Partner organization id, for the Partner API |
| `SHOPIFY_PARTNER_TOKEN` | A Partner API client token with **Manage apps** |
| `SHOPIFY_NO_CHARGE_SHOPS` | Optional, empty by default. Comma-separated myshopify.com addresses that keep a paid plan approved at no charge on production, such as Shopify's App Store review store |

`shopify_configured()` is false until the key and secret are both set. Every Shopify API call uses version `2026-10` (`SHOPIFY_API_VERSION` in `shopify/lib/config.php`).

### Rate limits

| Name | Counts | Default | Override |
|---|---|---|---|
| `shopify_pair_claim` | Failed pairing claims per IP | 10 per 15 minutes | `RL_SHOPIFY_PAIR_CLAIM_MAX`, `RL_SHOPIFY_PAIR_CLAIM_WINDOW` |
| `shopify_desktop` | Desktop calls per connection | 3,000 per hour | `RL_SHOPIFY_DESKTOP_MAX`, `RL_SHOPIFY_DESKTOP_WINDOW` |
| `shopify_session` | Embedded page calls per IP | 600 per 15 minutes | `RL_SHOPIFY_SESSION_MAX`, `RL_SHOPIFY_SESSION_WINDOW` |

## Scopes and protected customer data

Scopes: `read_orders`, `read_all_orders`, `read_shopify_payments_payouts` and `read_shopify_payments_accounts`. Until Shopify approves `read_all_orders`, order reads reach back 60 days. Payouts are read through the store's Shopify Payments account, which needs `read_shopify_payments_accounts`; its payouts and their balance transactions need `read_shopify_payments_payouts`. Neither needs Shopify's approval.

Protected customer data is requested at Level 2 for two fields only:

- **Name**: the customer on the sale in the merchant's books.
- **Address**: which province, state or country the sale's tax is owed to.

Email and phone are not requested. Names and addresses pass through to the desktop and are never stored; the index keeps only the destination country and region.

## Tables and retention

Every table has an `environment` column, and every query filters on `current_environment()`. Amounts are whole minor units of the shop's currency (`12430` is 124.30).

| Table | Holds | Kept until |
|---|---|---|
| `shopify_shops` | One row per store: its facts, encrypted tokens, plan, import dates and bulk read state | `shop/redact` |
| `shopify_connections` | The paired desktop: a hash of its token, its device, company and last visit | `shop/redact` |
| `shopify_pairing_codes` | Six-character pairing codes, good for 15 minutes | A day after they expire |
| `shopify_orders` | One row per order: totals, fees, destination region, import state | `shop/redact` |
| `shopify_order_taxes` | Each order's tax lines by name and rate | `shop/redact` |
| `shopify_refunds` | Refunds with their tax | `shop/redact` |
| `shopify_payouts` | Shopify Payments payouts and whether the books matched them | `shop/redact` |
| `shopify_import_batches` | Each desktop import, so it can be undone | `shop/redact` |
| `shopify_refresh_queue` | Orders waiting to be read again from Shopify | Until read. A read that fails because Shopify or the database is busy, or Shopify is out of reach, keeps its place; after 5 failed reads for any other reason the row is dropped |
| `shopify_webhook_seen` | Webhook ids already handled, so a retry is not handled twice | 7 days |
| `shopify_books_summaries` | The latest summary of the books the desktop sent | `shop/redact` |
| `shopify_redacted_orders` | Orders named by `customers/redact`, so their place is never stored | `shop/redact` |
| `shopify_data_access_log` | Each time the server read customer names or addresses: the store, whether the order sync or a desktop import read them, and how many orders | A year, kept after `shop/redact` since it holds no customer data |

An order webhook queues the order in `shopify_refresh_queue` and, after answering Shopify, reads up to 10 queued orders of that store. Only one webhook at a time reads a store's queue; one that finds it already being read leaves its order to that reader, the next webhook or the cron.

`premium_subscriptions` gains `plan_tier` (`premium`, `premium_payroll` or `premium_payroll_ca`) and `shopify_shop_id`, the store whose plan bills the row. `premium_subscription_keys` gains `plan_tier` too, the plan a redemption of the key creates.

On `app/uninstalled` the tokens are deleted, the desktop connection ends, the store's Premium row expires and the store goes back to the free plan, so a reinstall has no paid access until its plan is read again. An `app/uninstalled` that Shopify created (`X-Shopify-Triggered-At`) before the store's last token exchange (`token_exchanged_at`) is a late retry from before a reinstall and changes nothing. Shopify sends `shop/redact` 48 hours after the uninstall, and every row for the store is deleted then; the Premium row stays with its email cleared and its store link removed. Merchants are told the data is gone within 30 days of uninstalling. A store still marked installed when `shop/redact` arrives is ended and deleted only when it was installed more than 49 hours before the request and holds no tokens, the signs of a lost `app/uninstalled` webhook. Any other store marked installed may be a live reinstall and is kept. A session token issued before the uninstall, from an app page left open, never marks the store installed again. A store that reinstalls before `shop/redact` has every order read again from its start date, because Shopify sends no webhooks while the app is uninstalled. `customers/redact` clears the destination country and region of the listed orders. `customers/data_request` emails support@argorobots.com the destination country and region the index holds for the listed orders, with each order's name, for support to send to the store owner within 30 days of the request; when the index holds none of them, nothing is sent.

## The desktop endpoints

The paired desktop calls `api/shopify/`. Pairing sends `X-Device-Id`; every other call sends the connection token as `Authorization: Bearer sc_...`. Errors use the site's usual body with `errorCode`.

| Endpoint | Does |
|---|---|
| `POST pair-claim.php` | Claims a pairing code (`k7q-4px` works as well as `K7Q4PX`), ends the store's earlier connection and answers with the token, the store, the first import day, the plan and, on a paid plan, the store's Premium key, which it binds to this computer |
| `GET pending.php?count_only=1` | Counts of what can be brought in, the plan, the key and the last import time |
| `GET pending.php?cursor=&limit=50` | A page of orders, each read from Shopify at that moment, with their refunds; the counts, refunds of orders already in the books and payouts come on the first page only |
| `POST claim.php` | Marks orders, refunds and payouts as in the books, as one batch; the same `idempotency_key` gives the same batch |
| `POST release.php` | Puts a batch back to pending when the merchant undoes the import |
| `POST summary.php` | Keeps the books summary the Overview shows and marks the payouts the books matched; at most 512 KB |
| `POST disconnect.php` | Ends the connection |

The free plan offers the first 50 counting orders of each month in the store's time zone; the rest wait until the store pays. Nothing is offered before the merchant's chosen start day, or before the start of the order index until they choose one. Until Shopify approves `read_all_orders`, orders older than 60 days are not offered, since Shopify does not return them. An order Shopify returns nothing for is marked `unreadable` and offered again once Shopify sends the order.

| Code | Status | Means |
|---|---|---|
| `INVALID_CODE` | 400 | The pairing code is unknown, expired or used |
| `INVALID_CONNECTION` | 401 | The token is unknown |
| `CONNECTION_REPLACED` | 409 | Another computer paired with the store |
| `DISCONNECTED` | 409 | The connection was disconnected |
| `SHOP_UNINSTALLED` | 410 | The store uninstalled the app |
| `ALREADY_CLAIMED` | 409 | Something in the claim is already in the books; nothing was claimed |
| `BATCH_RELEASED` | 409 | The claim repeats the key of a batch that was undone; claim again with a new key |
| `PAYLOAD_TOO_LARGE` | 413 | The body is over the limit |
| `RATE_LIMITED` | 429 | Too many failed pairing codes from one address, or too many calls on one connection |

## The cron

`cron/shopify_sync.php` runs every 15 minutes on each host. It reads new payouts, reads again the orders the webhooks queued, checks a store's plan once its billing cycle ends, finishes a bulk read whose webhook did not arrive, deletes the data of stores uninstalled over 30 days ago in case `shop/redact` never came, and deletes webhook ids older than 7 days and pairing codes expired over a day. A store whose token Shopify refuses with 401 is treated as uninstalled. It reports on the admin crons page. The crontab line, with the dev site's own folder in place of `public_html` for the dev host (read-me/Cron-jobs.md):

```
*/15 * * * * /usr/bin/php /home/argorobots/public_html/cron/shopify_sync.php
```

## When a store's order read gives up

A store's order history is read from Shopify in one bulk read. When Shopify denies the app bulk reads, because bulk queries are off for the app, the cron reads the orders a page at a time instead and saves its place after each page in `bulk_cursor`. When a read fails three times for the same days, the cron stops trying and the store's Settings page tells the merchant to contact support. Open the Shopify page of the admin: the "Order reads that gave up" table lists each such store. Press "Read orders again" on its row to reset the tries and start the read at once; the page then shows what happened. If it gives up again, check the cron's `error_log` lines for the store.

## Testing

Locally, run `./vendor/bin/phpunit --filter Shopify`. No test reaches Shopify: every call goes through `shopify_http()`, which the tests replace with `shopify_http_fake()`.

On Laragon, `curl -sI "http://localhost/argo-books-website/shopify/?shop=maple.myshopify.com"` should show the store's `frame-ancestors` policy and no `X-Frame-Options` header.

On the dev store:

1. Create a development store in the Dev Dashboard with Shopify Payments in test mode, set it to Canada, and turn on taxes for Ontario, Quebec and British Columbia.
2. Install "Argo Books (dev)" and check the Overview opens inside the admin.
3. Place test orders shipping to Ontario, Quebec, British Columbia and Texas, refund one, and wait for a payout. Test orders count only on the dev server.
4. Pair Argo Books on a computer with the code on the Connect page, then bring the orders in from the Revenue page.
5. Choose each plan on Shopify's plan page. Dev stores in the Partner organization are not charged, and the dev server gives them the plan's Premium.

This store's address is the listing's demo store.

## What you do in Shopify and on the server

1. **Partner account and apps.** In the Shopify Partner Dashboard, open the Dev Dashboard and create two apps in the Partner organization: "Argo Books" (app URL `https://argorobots.com/shopify/`) and "Argo Books (dev)" (`https://dev.argorobots.com/shopify/`). Put each client id in `shopify-app/shopify.app.toml` and `shopify-app/shopify.app.dev.toml`. On your own computer, with Shopify CLI installed, run `shopify app deploy` in the `shopify-app` folder for each config (`--config dev` for the dev one). This also creates the webhook subscriptions in the config files; only if a deploy reports them missing, add the same topics and URL under the app's Versions in the Dev Dashboard.
2. **Keys in `.env`.** On each server's `.env` (production values in the production file, dev values in the sandbox file): `SHOPIFY_API_KEY` (client id), `SHOPIFY_API_SECRET` (client secret), `SHOPIFY_APP_HANDLE` (`argo-books` or `argo-books-dev`), `SHOPIFY_APP_GID` (`gid://shopify/App/{app id}`). Create a Partner API client under Settings > Partner API clients with **Manage apps**, and set `SHOPIFY_PARTNER_ID` and `SHOPIFY_PARTNER_TOKEN` in both files.
3. **Shopify App Pricing.** In the app's listing, Pricing: choose Shopify App Pricing and add three public plans: `free` (US\$0, "Up to 50 orders a month"), `premium` (US\$11 every 30 days, 14-day trial), `premium-payroll` (US\$22 every 30 days, 14-day trial), with the features from the plan table above; welcome link `/`. Test the paid plans with the dev app on the dev store. If Shopify's review needs a paid plan, mark the paid plans free to test and put the review store's address in `SHOPIFY_NO_CHARGE_SHOPS` on the production server; any other development store, and any store whose plan carries no charge, gets the free plan.
4. **Data access requests.** In the Dev Dashboard, app Settings > Access requests: Protected customer data, select Customer data with the reason "Record each sale in the merchant's own books", then the fields **Name** ("customer on the sale") and **Address** ("which province, state or country the sale's tax is owed to"), and complete Data protection details. Request **Read all orders** ("bring a full year of past orders into the merchant's books"). Press **Enable bulk queries** on both apps. Access is granted at once, and Shopify turns it off again after 60 days without a bulk read, so press it again whenever the button shows. Once Shopify approves Read all orders, add `read_all_orders` back to `scopes` in both TOML files and deploy again; the Dev Dashboard refuses it until then.
5. **Database.** Run the HeidiSQL block below once. It reaches production and dev, since they share the database. The moment the production deploy finishes, read the database time for the release block under it, and run that block once.
6. **IP allowlist.** In the Dev Dashboard, set the Admin API IP allowlist for both apps to the server's outbound address (cPanel, General Information, Shared IP Address).
7. **Cron.** In cPanel Cron Jobs add the crontab line above for each host.
8. **Development store.** Set up and test the dev store as in Testing above.
9. **Submission, on release day.** The listing copy, plans, categories, data protection answers and capabilities are filled in already. The rest needs the production app running, so it follows the production deploy and the desktop release, in this order:
   1. Add the production crontab line in cPanel, and run the release block if step 5 has not.
   2. Install "Argo Books" (the production app) on a development store and open each page, so the embedded app checks on the App Store review page pass. They refresh every 2 hours.
   3. Take 3 to 6 screenshots of the production app at 1600 × 900, each with alt text, and a 1600 × 900 feature image. Show no prices, since pricing belongs only in the pricing section.
   4. Record the captioned screencast, upload it as an unlisted video, and paste its address under App testing information.
   5. Add the emergency developer contact (email and phone) in the Partner account settings.
   6. Run the automated checks, tick "I've reviewed all the App Store Requirements", and submit "Argo Books" for review.

## HeidiSQL block

The database is shared by production and dev, so run this once, before deploying the Shopify code. The `CREATE TABLE` statements are safe to run again. Each `ALTER TABLE` runs once: a second run fails on the columns that already exist, so skip one that has already run.

```sql
CREATE TABLE IF NOT EXISTS shopify_shops (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_domain VARCHAR(255) NOT NULL COMMENT 'The store''s myshopify.com address, such as maple.myshopify.com.',
    shop_gid VARCHAR(64) DEFAULT NULL,
    shop_name VARCHAR(255) DEFAULT NULL,
    currency CHAR(3) DEFAULT NULL COMMENT 'The shop''s own currency; every amount for the shop is in it.',
    iana_timezone VARCHAR(64) DEFAULT NULL COMMENT 'Shop.ianaTimezone, which decides the day and month an order belongs to.',
    country CHAR(2) DEFAULT NULL,
    partner_development TINYINT(1) NULL COMMENT 'Shop.plan.partnerDevelopment: 1 for a Partner development store, which never pays for a plan; NULL until it is read.',
    access_token_enc TEXT NULL COMMENT 'portal_encrypt() of the expiring offline access token.',
    access_expires_at DATETIME NULL,
    refresh_token_enc TEXT NULL COMMENT 'portal_encrypt() of the refresh token.',
    refresh_expires_at DATETIME NULL,
    token_exchanged_at DATETIME NULL COMMENT 'When a session token last exchanged for this shop''s tokens; an app/uninstalled triggered before it belongs to an earlier install.',
    scopes VARCHAR(255) DEFAULT NULL,
    plan_handle VARCHAR(40) NOT NULL DEFAULT 'free' COMMENT 'free, premium or premium-payroll, as the Partner API last reported it.',
    plan_checked_at DATETIME DEFAULT NULL,
    plan_cycle_end_at DATETIME DEFAULT NULL,
    trial_ends_at DATETIME DEFAULT NULL,
    cancel_at_cycle_end TINYINT(1) NOT NULL DEFAULT 0,
    subscription_id VARCHAR(50) NULL COMMENT 'The premium_subscriptions.subscription_id this shop''s paid plan owns.',
    import_from DATE NULL COMMENT 'The first day the merchant chose to bring into the books.',
    indexed_from DATE NULL COMMENT 'The first day the order index covers.',
    bulk_operation_id VARCHAR(100) NULL,
    bulk_status VARCHAR(20) NULL,
    bulk_from DATE NULL COMMENT 'The first day the running backfill reads; indexed_from moves to it once the backfill is done.',
    bulk_started_at DATETIME NULL,
    bulk_failures INT NOT NULL DEFAULT 0 COMMENT 'Failed downloads or reads of the backfill''s results; the backfill is given up after 5.',
    bulk_retries INT NOT NULL DEFAULT 0 COMMENT 'Times a failed backfill was started again for the same days; it is not started again after 3.',
    bulk_cursor VARCHAR(1024) NULL COMMENT 'The page a backfill read a page at a time carries on from, when Shopify refuses a bulk read.',
    payouts_checked_at DATETIME NULL,
    setup_dismissed TINYINT(1) NOT NULL DEFAULT 0,
    installed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    uninstalled_at DATETIME NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssh_domain_env (shop_domain, environment),
    INDEX idx_ssh_env_uninstalled (environment, uninstalled_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_connections (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the connection token the desktop holds.',
    owner_identity_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the desktop''s raw X-Device-Id, as authenticate_device_request() returns it.',
    company_uid VARCHAR(64) NOT NULL,
    company_label VARCHAR(255) NOT NULL DEFAULT '',
    device_id VARCHAR(255) NOT NULL COMMENT 'The desktop''s raw X-Device-Id, the value premium_subscription_keys.device_id holds.',
    app_version VARCHAR(20) DEFAULT NULL,
    last_seen_at DATETIME DEFAULT NULL,
    ended_at DATETIME NULL,
    ended_reason ENUM('replaced','disconnected','uninstalled') NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssc_token (token_hash),
    INDEX idx_ssc_shop_ended (shop_id, ended_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_pairing_codes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    code CHAR(6) NOT NULL COMMENT 'Without its dash, from 23456789ABCDEFGHJKMNPQRSTVWXYZ.',
    expires_at DATETIME NOT NULL,
    claimed_at DATETIME NULL,
    connection_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sspc_code_env (code, environment),
    INDEX idx_sspc_shop (shop_id),
    INDEX idx_sspc_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_orders (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    order_gid VARCHAR(64) NOT NULL,
    name VARCHAR(40) NOT NULL DEFAULT '' COMMENT 'The order name, such as #1001.',
    processed_at DATETIME NOT NULL COMMENT 'UTC.',
    processed_on DATE NOT NULL COMMENT 'The day in the shop''s time zone.',
    financial_status VARCHAR(30) NOT NULL DEFAULT '' COMMENT 'Shopify''s displayFinancialStatus.',
    counts TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 when the order counts toward totals and is offered to the desktop.',
    test TINYINT(1) NOT NULL DEFAULT 0,
    cancelled_at DATETIME NULL,
    currency CHAR(3) NOT NULL,
    subtotal BIGINT NOT NULL DEFAULT 0 COMMENT 'Every amount is in minor units of the shop''s currency.',
    discounts BIGINT NOT NULL DEFAULT 0,
    shipping BIGINT NOT NULL DEFAULT 0,
    tax BIGINT NOT NULL DEFAULT 0,
    total BIGINT NOT NULL DEFAULT 0,
    refunded BIGINT NOT NULL DEFAULT 0,
    fees BIGINT NULL DEFAULT 0 COMMENT 'Shopify Payments fees on the order''s transactions; NULL when a fee is in another currency.',
    fee_tax BIGINT NULL DEFAULT 0,
    country CHAR(2) NULL COMMENT 'Where the sale was supplied; cleared by customers/redact.',
    region VARCHAR(10) NULL,
    tax_charged TINYINT(1) NOT NULL DEFAULT 0,
    shopify_updated_at DATETIME NOT NULL COMMENT 'The order''s updatedAt, so an older copy never replaces a newer one.',
    import_status ENUM('pending','imported','unreadable') NOT NULL DEFAULT 'pending' COMMENT 'unreadable: Shopify returned nothing for the order when the desktop asked, until the next copy of the order from Shopify makes it pending again.',
    import_batch_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sso_shop_order (shop_id, order_gid),
    INDEX idx_sso_shop_processed (shop_id, processed_on),
    INDEX idx_sso_shop_import (shop_id, import_status, processed_on),
    INDEX idx_sso_shop_batch (shop_id, import_batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_order_taxes (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    order_id BIGINT NOT NULL COMMENT 'shopify_orders.id.',
    title VARCHAR(100) NOT NULL COMMENT 'Shopify''s tax name, such as HST.',
    rate_percent DECIMAL(7,4) NOT NULL DEFAULT 0,
    amount BIGINT NOT NULL DEFAULT 0,
    INDEX idx_ssot_order (order_id),
    INDEX idx_ssot_shop (shop_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_refunds (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    refund_gid VARCHAR(64) NOT NULL,
    order_id BIGINT NOT NULL COMMENT 'shopify_orders.id.',
    created_on DATE NOT NULL COMMENT 'The day in the shop''s time zone.',
    amount BIGINT NOT NULL DEFAULT 0,
    tax BIGINT NULL DEFAULT NULL COMMENT 'NULL until the refund''s tax is read.',
    currency CHAR(3) NOT NULL,
    import_status ENUM('pending','imported') NOT NULL DEFAULT 'pending',
    import_batch_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssr_shop_refund (shop_id, refund_gid),
    INDEX idx_ssr_order (order_id),
    INDEX idx_ssr_shop_import (shop_id, import_status),
    INDEX idx_ssr_shop_batch (shop_id, import_batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_payouts (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    payout_gid VARCHAR(64) NOT NULL,
    legacy_id BIGINT NULL,
    issued_at DATETIME NULL COMMENT 'UTC.',
    issued_on DATE NULL COMMENT 'The day in the shop''s time zone.',
    status VARCHAR(20) NOT NULL COMMENT 'scheduled, paid, failed or canceled.',
    net BIGINT NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL,
    order_count INT NOT NULL DEFAULT 0,
    matched_in_books TINYINT(1) NOT NULL DEFAULT 0,
    import_status ENUM('pending','imported') NOT NULL DEFAULT 'pending',
    import_batch_id INT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssp_shop_payout (shop_id, payout_gid),
    INDEX idx_ssp_shop_issued (shop_id, issued_on),
    INDEX idx_ssp_shop_import (shop_id, import_status),
    INDEX idx_ssp_shop_batch (shop_id, import_batch_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_import_batches (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    connection_id INT NOT NULL,
    public_id VARCHAR(40) NOT NULL COMMENT 'sib_ and 24 hex characters, the id the desktop sees.',
    idempotency_key VARCHAR(64) NOT NULL,
    status ENUM('completed','reverted') NOT NULL DEFAULT 'completed',
    object_counts JSON NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssib_public (public_id),
    UNIQUE KEY uq_ssib_idempotency (connection_id, idempotency_key),
    INDEX idx_ssib_shop (shop_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_refresh_queue (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    gid VARCHAR(100) NOT NULL COMMENT 'The order to read again from Shopify.',
    queued_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    attempts INT NOT NULL DEFAULT 0,
    claim_token CHAR(32) NULL COMMENT 'The drain reading the order now; cleared when the order is queued again meanwhile.',
    claimed_at DATETIME NULL COMMENT 'When a drain took the row; a claim older than 10 minutes is abandoned and taken over.',
    from_backfill TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 when only the backfill queued the order, so changes from webhooks are read first.',
    UNIQUE KEY uq_ssrq_shop_gid (shop_id, gid),
    INDEX idx_ssrq_env_queued (environment, queued_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_redacted_orders (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL,
    order_gid VARCHAR(64) NOT NULL COMMENT 'An order customers/redact named, whose place is never stored, even if it is first read later.',
    redacted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ssro_shop_order (shop_id, order_gid, environment)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_webhook_seen (
    webhook_id VARCHAR(100) NOT NULL COMMENT 'X-Shopify-Webhook-Id, which Shopify keeps on every retry.',
    environment ENUM('production','sandbox') NOT NULL,
    topic VARCHAR(60) NOT NULL,
    shop_domain VARCHAR(255) NOT NULL,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (webhook_id, environment),
    INDEX idx_ssws_received (received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_data_access_log (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    shop_id INT NOT NULL COMMENT 'Kept after shop/redact, since the row holds no customer data.',
    source ENUM('order_sync','desktop_import') NOT NULL COMMENT 'order_sync read an order''s address region; desktop_import read names and regions for the paired desktop.',
    order_count INT NOT NULL,
    accessed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ssdal_env_accessed (environment, accessed_at),
    INDEX idx_ssdal_shop (shop_id, accessed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS shopify_books_summaries (
    shop_id INT NOT NULL,
    environment ENUM('production','sandbox') NOT NULL,
    summary JSON NOT NULL COMMENT 'The latest books summary the paired desktop sent.',
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (shop_id, environment)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE premium_subscriptions
    ADD plan_tier ENUM('premium','premium_payroll','premium_payroll_ca') NOT NULL DEFAULT 'premium' COMMENT 'premium_payroll adds US and Canadian payroll, premium_payroll_ca Canadian payroll only; set by the Shopify app''s plans.',
    ADD shopify_shop_id INT NULL COMMENT 'The shopify_shops.id whose Shopify plan bills this row.',
    ADD UNIQUE KEY uq_shopify_shop (shopify_shop_id);

ALTER TABLE premium_subscription_keys
    ADD plan_tier ENUM('premium','premium_payroll','premium_payroll_ca') NOT NULL DEFAULT 'premium' COMMENT 'The plan a redemption of this key creates.' AFTER duration_months;
```

### Release block

Premium sold before the release that adds Premium with payroll includes Canadian payroll; Premium sold after it does not. The block moves the production subscriptions and keys made before the release, other than Shopify plans, from plain Premium to `premium_payroll_ca`, and leaves everything made after it alone.

1. As soon as the production deploy run in GitHub Actions turns green, run `SET time_zone = @@global.time_zone; SELECT NOW();` in HeidiSQL and note the time. That is the release time.
2. Put that time in the `SET @release_at` line below and run the block once, the same day. Because the time is written out, running it again later changes nothing new. A time read later than the deploy would give Canadian payroll to plain Premium bought in between; a time from before the deploy would leave out Premium bought in between on the old pages.

```sql
SET time_zone = @@global.time_zone;
SET @release_at = '2027-01-06 15:04:00';
UPDATE premium_subscription_keys k LEFT JOIN premium_subscriptions s ON s.subscription_id = k.subscription_id SET k.plan_tier = 'premium_payroll_ca' WHERE k.plan_tier = 'premium' AND (k.created_at IS NULL OR k.created_at < @release_at) AND COALESCE(k.notes, '') <> 'Shopify plan' AND (s.subscription_id IS NULL OR (s.environment = 'production' AND s.shopify_shop_id IS NULL AND COALESCE(s.payment_method, '') <> 'shopify'));
UPDATE premium_subscriptions s SET s.plan_tier = 'premium_payroll_ca' WHERE s.environment = 'production' AND s.plan_tier = 'premium' AND s.shopify_shop_id IS NULL AND COALESCE(s.payment_method, '') <> 'shopify' AND (s.created_at IS NULL OR s.created_at < @release_at OR EXISTS (SELECT 1 FROM premium_subscription_keys k WHERE k.subscription_id = s.subscription_id AND k.created_at < @release_at));
```

A key made before the release and redeemed after the deploy moves the subscription its redemption made as well. Sandbox subscriptions are test data and stay as they are. A checkout opened on the old pricing page and paid after the deploy carries no `argo_plan`, and the site gives it Canadian payroll itself.
