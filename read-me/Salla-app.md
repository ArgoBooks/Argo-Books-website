# Salla app

Argo Books for Salla brings a Saudi store's completed orders, refunds and Salla Payments fees into the merchant's books. The store installs the app from the Salla App Store, argorobots.com receives the store's tokens, and the desktop pairs with the store through a six-character code. Every Salla API call comes from this server, since a published Salla app's tokens work only from its trusted IPs.

Everything is behind `SALLA_ENABLED`, which is off unless set to `true`. While it is off, the webhook and the desktop endpoints answer 404, the guide page answers 404, and the guide is left out of the docs sidebar, the docs index and the sitemap.

## How it works

1. The merchant installs the app. Salla's Easy Mode posts `app.store.authorize` to `salla/webhook.php` with the access token, the refresh token and `expires`. The server stores both tokens encrypted with `portal_encrypt()`, reads the store's name, address and email from `/store/info`, and emails a pairing code to the store's email.
2. The merchant types the code in Argo Books under Settings, Integrations, Salla. `api/salla/pair-claim.php` answers with a connection token (`slc_` and 48 hex characters), stored as a SHA-256 hash.
3. Order webhooks (`order.created`, `order.updated`, `order.status.updated`, `order.refunded`, `order.deleted`) keep an index of each order's id, date, status and total in `salla_orders`, and refunds in `salla_refunds`. The first sync also indexes the orders from before the install, reading `/orders` a run of pages at a time.
4. The desktop reads `api/salla/pending.php`. Each order on a page is read from Salla right then (`/orders/{id}`, `/orders/items`, `/orders/invoices`, and `/transactions` for Apple Pay and Google Pay), so customer names and cities pass through and are never stored.
5. After importing, the desktop claims the orders and refunds as one batch with `claim.php`. An undo in Argo Books calls `release.php`, which returns them to pending.

An order counts once its status is `completed`, `delivered`, `restoring` or `restored`, since Salla issues its ZATCA invoice at completion. Orders count from the first day of the month the app was installed. A store that removes the app and installs it again starts from the first day of the month it came back, and its earlier orders are indexed again. Salla's invoice number and UUID go on each sale in Argo Books, which never reports those sales to ZATCA again.

Refresh tokens work only once, so every refresh runs under `GET_LOCK('salla_token_<env>_<store>')` and never inside a transaction. A token is refreshed a day before it runs out. Salla gives `expires` as a unix time in some places and as seconds in others, and `salla_token_expiry()` reads both. When Salla refuses an access token, the server renews it once and tries again; only a second refusal, or a refused refresh token, marks the store as removed.

## Endpoints

| Path | What it does |
|---|---|
| `salla/webhook.php` | Salla's events, checked with the `X-Salla-Signature` HMAC-SHA256 of the raw body and handled once per body |
| `api/salla/pair-claim.php` | Pairs a code with this computer's company |
| `api/salla/pending.php` | Counts (`count_only=1`) or a page of orders and the refunds after them |
| `api/salla/claim.php` | Marks orders and refunds imported as one batch, with an idempotency key |
| `api/salla/release.php` | Returns a batch to pending, by `batch_id` or by the `idempotency_key` of a claim whose answer was lost |
| `api/salla/disconnect.php` | Ends this computer's connection |

Error codes the desktop acts on: `INVALID_CODE`, `INVALID_CONNECTION`, `STORE_UNINSTALLED`, `CONNECTION_REPLACED`, `DISCONNECTED`, `SALLA_UNAVAILABLE`, `RATE_LIMITED`, `ALREADY_CLAIMED`, `BATCH_RELEASED` and `NOT_FOUND`.

## Environment variables

| Name | What it holds |
|---|---|
| `SALLA_ENABLED` | `true` to switch the app on |
| `SALLA_CLIENT_ID` | The app's client id, from App Details in the Partners portal |
| `SALLA_CLIENT_SECRET` | The app's client secret |
| `SALLA_WEBHOOK_SECRET` | The webhook secret, under Webhooks/Notifications on App Details |
| `SALLA_APP_ID` | The app's id, kept for the install link `https://s.salla.sa/apps/install/{app-id}` |

## Rate limits

| Name | What it counts | Default | Override |
|---|---|---|---|
| `salla_pair_claim` | Failed pairing claims per IP | 10 per 15 minutes | `RL_SALLA_PAIR_CLAIM_MAX`, `RL_SALLA_PAIR_CLAIM_WINDOW` |
| `salla_desktop` | Desktop calls per connection | 1,000 an hour | `RL_SALLA_DESKTOP_MAX`, `RL_SALLA_DESKTOP_WINDOW` |

Salla's own limit is 120 calls a minute on the Plus plan. A page of ten orders takes up to forty calls.

## Tables

`salla_stores`, `salla_connections`, `salla_pairing_codes`, `salla_orders`, `salla_refunds`, `salla_import_batches` and `salla_webhook_events`, all in `mysql_schema.sql` with an `environment` column. Webhook events older than 7 days are deleted as new ones arrive.

## Setting up the app in the Partners portal

1. Create a public General App in Easy Mode, category Accounting & Finance.
2. Set the webhook URL to `https://argorobots.com/salla/webhook.php` with the Signature strategy, and subscribe to `order.created`, `order.updated`, `order.status.updated`, `order.refunded` and `order.deleted`.
3. Tick the scopes `orders.read`, `transactions.read` and `settings.read`, with offline access.
4. Add the server's IP address as the App Trusted IP.
5. Add one App Settings field, a checkbox labelled "Email me a new Argo Books code". Saving the settings sends `app.settings.updated`, which emails a new code.
6. Put the client id, client secret, webhook secret and app id in `.env`, then set `SALLA_ENABLED=true`.
7. Install the app on a demo store and check the first sync (see the owner checklist in the design doc).

## App Store listing

**Name:** Argo Books / أرغو بوكس

**Short description (English):** Bring your Salla orders, refunds and Salla Payments fees into Argo Books, with the ZATCA invoice Salla issued for each order.

**Short description (Arabic):** أدخل طلبات سلة والمبالغ المستردة ورسوم مدفوعات سلة إلى دفاتر أرغو بوكس، مع فاتورة الزكاة والضريبة التي أصدرتها سلة لكل طلب.

**Description (English):**

Argo Books is accounting software for small businesses. This app connects your Salla store to it, so your online sales reach your books without typing them in.

- Each completed order becomes a paid sale with its items, shipping, discount and 15% VAT, and the shopper as a customer.
- Salla already issues and reports a ZATCA invoice for every order. Argo Books keeps Salla's invoice number on the sale and never reports it again.
- Refunds become returns linked to their sales, with Salla's credit note number.
- Salla Payments fees are recorded as expenses with their VAT, which you can claim back.
- Your Salla payouts are matched to their deposits when you import your bank statement, so your revenue is never counted twice.
- Nothing is saved until you review it and choose Import, and an import can be undone.

The app only reads your orders. It never changes them and can never move money.

**Description (Arabic):**

أرغو بوكس برنامج محاسبة للمنشآت الصغيرة. يربط هذا التطبيق متجرك في سلة به، فتصل مبيعاتك الإلكترونية إلى دفاترك دون إدخالها يدويًا.

- يصبح كل طلب مكتمل عملية بيع مدفوعة بمنتجاتها والشحن والخصم وضريبة القيمة المضافة 15%، ويُضاف المشتري عميلًا.
- تصدر سلة فاتورة إلكترونية لكل طلب وتبلغ عنها هيئة الزكاة والضريبة والجمارك. يحتفظ أرغو بوكس برقم فاتورة سلة على عملية البيع ولا يبلغ عنها مرة أخرى.
- تصبح المبالغ المستردة مرتجعات مرتبطة بمبيعاتها، مع رقم إشعار الدائن من سلة.
- تُسجَّل رسوم مدفوعات سلة مصروفات مع ضريبتها التي يمكنك استردادها.
- تُطابَق تحويلات سلة مع الإيداعات عند استيراد كشف حسابك البنكي، فلا تُحتسب إيراداتك مرتين.
- لا يُحفظ شيء حتى تراجعه وتختار استيراد، ويمكن التراجع عن أي استيراد.

يقرأ التطبيق طلباتك فقط، ولا يغيّرها ولا يحرّك أي أموال.

**Benefits (three, each with an image):**

1. Orders in your books / طلباتك في دفاترك: every completed order arrives as a paid sale with its VAT. / يصل كل طلب مكتمل عملية بيع مدفوعة مع ضريبتها.
2. ZATCA invoices kept / فواتير الزكاة محفوظة: Salla's invoice number stays on each sale, reported once. / يبقى رقم فاتورة سلة على كل عملية بيع، ويُبلَّغ عنها مرة واحدة.
3. Fees and payouts matched / الرسوم والتحويلات مطابقة: fees become expenses and payouts match your bank. / تصبح الرسوم مصروفات وتُطابَق التحويلات مع بنكك.

**Search terms:** accounting, bookkeeping, VAT, ZATCA, invoices, expenses, محاسبة, دفاتر, ضريبة القيمة المضافة, فواتير, مصروفات

**Supported countries:** Saudi Arabia

**Privacy policy:** https://argorobots.com/legal/privacy.php

**FAQ and guide:** https://argorobots.com/documentation/pages/integrations/salla-integration.php

The video, the logo, the three benefit images and the screenshots are made once the app runs on a demo store.
