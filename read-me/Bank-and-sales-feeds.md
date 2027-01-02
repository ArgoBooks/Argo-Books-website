# Bank and sales feeds

A business connects its own Square or Qonto account to a company in Argo Books. The OAuth client secret cannot live in the desktop app, so argorobots.com holds each connection's tokens, encrypted with `portal_encrypt()`, and passes the desktop's reads through to the provider. Wise is file import only for now: `connect.php` answers `503 PROVIDER_NOT_AVAILABLE` for it.

- Square brings in each day's orders, payments (card fees and tips), refunds and payouts. It uses its own Square application, apart from the one that takes invoice payments, because a new authorization replaces the seller's earlier grant for the same application and a revoke ends every token of that application.
- Qonto brings in each account's transactions, with their VAT details and the receipts attached in Qonto.

## The switch

`FEEDS_ENABLED=true` in `.env` turns everything on. It is off by default, and while it is off:

- every `/api/feeds/*` endpoint answers `404 NOT_FOUND`;
- both webhooks answer 404 and do nothing;
- the cron records an ok run with "Runs with feeds off" at 1;
- the three guide pages (`documentation/pages/integrations/square-integration.php`, `qonto-integration.php`, `wise-integration.php`) answer 404 and are left out of the docs sidebar, the docs index and the sitemap.

The docs search box (`documentation/search.js`) does not list the three guides yet; add them there when the switch goes on for good.

## Environment variables

All in `.env`, left empty until the accounts exist. The dev site (`APP_ENV=sandbox`) reads the sandbox ones and production reads the live ones.

| Variable | What it is |
|---|---|
| `FEEDS_ENABLED` | `true` to switch the feeds on |
| `SQUARE_FEED_SANDBOX_APP_ID`, `SQUARE_FEED_SANDBOX_APP_SECRET` | The sales sync application's sandbox credentials |
| `SQUARE_FEED_SANDBOX_WEBHOOK_SIGNATURE_KEY` | The signature key of its sandbox webhook subscription |
| `SQUARE_FEED_LIVE_APP_ID`, `SQUARE_FEED_LIVE_APP_SECRET` | The same application's production credentials |
| `SQUARE_FEED_LIVE_WEBHOOK_SIGNATURE_KEY` | The signature key of its production webhook subscription |
| `QONTO_FEED_SANDBOX_CLIENT_ID`, `QONTO_FEED_SANDBOX_CLIENT_SECRET` | The Qonto OAuth app's sandbox credentials |
| `QONTO_FEED_SANDBOX_STAGING_TOKEN` | The personal staging token from the Developer Portal, which every sandbox call needs |
| `QONTO_FEED_LIVE_CLIENT_ID`, `QONTO_FEED_LIVE_CLIENT_SECRET` | The Qonto OAuth app's production credentials |

While the id or secret for the environment is empty (or, on dev, Qonto's staging token), `connect.php` answers `503 PROVIDER_NOT_CONFIGURED` and the desktop offers a file import instead.

Optional rate limit overrides: `RL_FEEDS_CONNECT_IP_*` (sign-ins started per IP, 30 an hour), `RL_FEEDS_POLL_*` (status and cancel calls per sign-in, 900 in 30 minutes), `RL_FEEDS_READ_*` (reads and disconnects per connection, 3,000 an hour).

## What to register with each provider

Square, in the Developer Console, on a second application named for the sales sync:

- OAuth redirect URL: `https://argorobots.com/api/feeds/square/callback.php` (production) and `https://dev.argorobots.com/api/feeds/square/callback.php` (sandbox).
- Webhook subscription for `oauth.authorization.revoked`: `https://argorobots.com/webhooks/square-feed.php` (production) and `https://dev.argorobots.com/webhooks/square-feed.php` (sandbox). The signature is checked against exactly this address, so it has to match `SITE_URL` on each host.
- Permissions asked for: `MERCHANT_PROFILE_READ`, `ORDERS_READ`, `PAYMENTS_READ`, `PAYOUTS_READ`.

Qonto, in the Developer Portal, on an OAuth app with the "Connect your customers' Qonto accounts" use case:

- Redirect URI: `https://argorobots.com/api/feeds/qonto/callback.php` (production) and `https://dev.argorobots.com/api/feeds/qonto/callback.php` (sandbox). Qonto matches it character for character.
- Scopes: `organization.read`, `offline_access`, `webhook`.
- No webhook to register by hand: each connection subscribes itself to `v1/consent-revocations` at `https://argorobots.com/webhooks/qonto-feed.php` (or the dev address) when it connects, with a secret this site picks, and deletes the subscription when the business disconnects.

The dev gate (`dev-gate.php`) lets `/api/feeds/` and both webhooks through without the staging password, since they check their own OAuth state, tokens or signatures.

## How a connection works

1. `POST /api/feeds/connect.php` with `{"provider": "square"}` or `"qonto"` makes a `pending` row in `feed_connections` and answers the provider's sign-in page and a poll token (`fp_` and 48 hex characters). The sign-in lasts 30 minutes.
2. The desktop opens the page in the browser and polls `POST /api/feeds/status.php` with the poll token as a bearer token every 3 seconds.
3. The provider sends the browser to the callback, which checks the state, exchanges the code, reads the account (Square `GET /v2/merchants/me`, Qonto `GET /v2/organization`), subscribes Qonto's revocation webhook, makes the connection token (`fc_` and 48 hex characters) and marks the row `connected`. A declined or failed sign-in is marked `denied`, with the reason in `error_code`.
4. The first `connected` answer from `status.php` carries the connection token, which is then wiped from the row; later polls answer `connected` without it. `POST /api/feeds/cancel.php` cancels a pending sign-in.
5. The desktop reads through `POST /api/feeds/read.php` with the connection token and `{"op": ..., "params": {...}}`, and gets the provider's JSON body back unchanged as `data`. The ops and their params are in `api/feeds/lib/reads.php`. Square calls are pinned to one `Square-Version` (`FEEDS_SQUARE_VERSION` in `api/feeds/lib/square.php`).
6. `POST /api/feeds/disconnect.php` revokes at the provider, wipes the tokens and marks the row `disconnected`. It answers success even when the provider call fails, which is logged.

A read renews the access token first when it runs out within 5 minutes, under a row lock, since Qonto's refresh tokens work once and a second use ends the whole consent. A provider 401 is retried once after a renewal; a second 401 marks the row `revoked`. Qonto refusing a renewal with `invalid_grant` marks it `expired`. Both answer the desktop `410 CONNECTION_ENDED` with the reason.

### Worth knowing

- **Two company files on one account.** A second connection to the same Square merchant or Qonto organization leaves the first row alone. Disconnecting one of two Square connections revokes only its own access token, so the other keeps working. Qonto revokes every consent of the member who signed in, and a new consent ends the previous consent's refresh token, so on Qonto the older of two connections by the same member ends as `expired` at its next renewal.
- **Square's sandbox and `session`.** The Square sign-in page is sent `session=false` on production only, because Square's sandbox shows a blank page when it is sent.
- **Revocations.** Square's `oauth.authorization.revoked` ends every connected row of that merchant. Qonto's `v1/consent-revocations` is matched by its `subscription_id` and checked with that connection's own secret.

## Table

`feed_connections` in `mysql_schema.sql`. Run once in HeidiSQL:

```sql
CREATE TABLE IF NOT EXISTS feed_connections (
    id INT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL,
    provider ENUM('square','qonto') NOT NULL,
    status ENUM('pending','connected','denied','cancelled','revoked','expired','disconnected') NOT NULL DEFAULT 'pending',
    state_hash CHAR(64) NULL COMMENT 'SHA-256 of the OAuth state sent to the provider.',
    poll_token_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the fp_ token the desktop polls status.php with.',
    device_hash CHAR(64) NULL COMMENT 'SHA-256 of the X-Device-Id the desktop started the sign-in with, when it sent one.',
    connection_token_hash CHAR(64) NULL COMMENT 'SHA-256 of the fc_ token the desktop reads with; NULL until connected.',
    connection_token_enc TEXT NULL COMMENT 'portal_encrypt() of the fc_ token, until status.php hands it over once.',
    connection_token_claimed_at DATETIME NULL,
    access_token_enc TEXT NULL COMMENT 'portal_encrypt() of the provider access token.',
    refresh_token_enc TEXT NULL COMMENT 'portal_encrypt() of the provider refresh token.',
    access_expires_at DATETIME NULL,
    refresh_expires_at DATETIME NULL COMMENT 'Qonto only: each refresh token lasts 90 days. Square''s never expire.',
    token_refreshed_at DATETIME NULL,
    scopes VARCHAR(255) NULL,
    account_id VARCHAR(64) NULL COMMENT 'The Square merchant id or the Qonto organization id.',
    account_name VARCHAR(255) NULL,
    provider_webhook_id VARCHAR(64) NULL COMMENT 'Qonto only: the v1/consent-revocations webhook subscription id.',
    webhook_secret_enc TEXT NULL COMMENT 'portal_encrypt() of that subscription''s signing secret.',
    error_code VARCHAR(64) NULL COMMENT 'Why a sign-in was denied, such as access_denied or exchange_failed.',
    ended_reason ENUM('revoked','expired','disconnected') NULL,
    ended_at DATETIME NULL,
    last_read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_fc_poll (poll_token_hash),
    UNIQUE KEY uq_fc_connection (connection_token_hash),
    INDEX idx_fc_account (environment, provider, account_id),
    INDEX idx_fc_state (state_hash),
    INDEX idx_fc_webhook (provider_webhook_id),
    INDEX idx_fc_env_status (environment, status, provider)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## Cron

`cron/refresh_feed_tokens.php`, daily on each host: renews Square tokens at least every 7 days and expires abandoned sign-ins. See section 32 of [Cron jobs](Cron-jobs.md).

Add its cPanel lines on a host when `FEEDS_ENABLED` goes on there. Until then `/admin/crons/` and the problem alert leave both cards out, so a cron that was never scheduled is not reported as never run.

## What to check once real accounts exist

Everything here was written from the providers' public docs without an account, so the first sandbox run should confirm:

1. **Square sign-in.** Connect from the desktop on dev. The callback page says "You're connected" and the row has `account_id` and `account_name`. If the browser lands anywhere else after Allow, the redirect URL in the console does not match the callback address.
2. **Square reads.** `merchant`, `locations`, `orders`, `payments`, `refunds` and `payouts` each answer `data`. If Square refuses `Square-Version: 2026-11-18`, set `FEEDS_SQUARE_VERSION` to the version the console shows.
3. **Square renewal.** Set the row's `token_refreshed_at` back 7 days and run the cron from cPanel; "Renewed" goes to 1 and `access_expires_at` moves 30 days out.
4. **Square removal.** Remove the app in the sandbox seller's dashboard. The webhook marks the row `revoked` and the next read answers `410` with `revoked`. If the webhook answers 401, the signature key or `SITE_URL` does not match the subscription.
5. **Qonto sign-in.** Connect on dev. The callback page says "You're connected", and the row has `provider_webhook_id` set. An empty `provider_webhook_id` means Qonto refused the subscription; the error log has Qonto's answer. A token exchange that answers HTML or a redirect means the staging token is missing or wrong.
6. **Qonto reads.** `organization`, `transactions` (with and without `include_pending`) and `attachment` each answer `data`, and an hour later a read renews the token by itself (`token_refreshed_at` moves).
7. **Qonto removal.** Remove Argo Books in the Qonto sandbox app. If no webhook arrives, a revocation there does not send `v1/consent-revocations`, and the connection ends at its next read instead.
8. **Disconnect.** Disconnect from the desktop on each provider; the row is `disconnected` and the provider no longer lists Argo Books.

Then set the live variables on production and repeat steps 1, 2, 5 and 6 with a real account before switching `FEEDS_ENABLED` on there.
