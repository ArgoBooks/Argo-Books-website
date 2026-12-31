# Argo accountants

Argo accountants is the free programme for accountants, bookkeepers and tax preparers. A member gets a free accountant licence for their own computers, a referral link and code, a listing in Find an Argo accountant, and a reward for each client who pays for Premium. Prices on this page are in CAD.

Members are rows in `affiliates` with `kind = 'accountant'`. Creator affiliates keep `kind = 'creator'` and work as before. An accountant's `source_code` is `acct-` followed by their code, so every referral, payout and hold rule of the affiliate system applies to them unchanged.

## Pages

| URL | File | What it shows |
|---|---|---|
| `/accountants/` | `accountants/index.php` | The programme page. French and Spanish at `/fr/accountants/` and `/es/accountants/`. |
| `/bookkeepers/` | `bookkeepers/index.php` | The same page worded for bookkeepers. |
| `/tax-preparers/` | `tax-preparers/index.php` | The same page worded for tax preparers. |
| `/accountants/join/` | `accountants/join/index.php` | Sign up. Makes the accountant licence and shows its key straight away. |
| `/accountants/find/` | `accountants/find/index.php` | Find an Argo accountant, filtered by country, region, city, service and language. Gold first, then Silver, then Verified. |
| `/accountants/find/{slug}/` | `accountants/find/profile.php` | One accountant's profile with a contact form that emails them. |
| `/a/{code}` | `a/index.php` | The referral link. |
| `/community/affiliate/` | `community/affiliate/accountant_dashboard.php` | The accountant dashboard, shown in place of the creator dashboard when the signed in account is an accountant. |
| `/legal/accountant-terms.php` | `legal/accountant-terms.php` | Accountant Programme Terms. |
| Admin, Affiliates, Accountants tab | `admin/affiliates/accountants_tab.php` | The membership check queue and the list of accountants. |

`/affiliates/accountants/` and its French and Spanish versions redirect to `/accountants/` with a 301 in `.htaccess`.

## Levels

| Level | Needs |
|---|---|
| Verified | Membership checked by hand in the admin queue |
| Silver | 5 clients on Premium |
| Gold | 20 clients on Premium |

`accountant_refresh_level()` keeps `affiliates.level` in step. The dashboard, the status endpoint and the `accountant_daily` cron each call it.

## The membership check

Every application lands in Admin, Affiliates, Accountants as Waiting for the check. The queue links to each body's public register from `config/accountant_bodies.php`. A body without a public register shows Ask for the certificate, and the admin asks the accountant by email for their membership certificate before verifying.

- **Verify** sets the status to approved, turns the referral link on and emails the accountant.
- **Decline** sets the status to rejected with a reason, turns the link off and emails the reason. The licence keeps working for 30 days after a decline so the accountant can finish any client work.

Bookkeeping businesses have no professional body. They give their business registration number instead.

## Reward

The accountant picks one, and can change it from the dashboard or the app.

- **Pay me** (`reward_mode = 'payout'`): 50% of each payment from a referred client for 12 months, through the normal affiliate payouts by PayPal or Wise (see Paying affiliates and accountants in `read-me/Admin-guide.md`).
- **Give it to my clients** (`reward_mode = 'client_discount'`): each referred client pays half price for their first year and the accountant earns nothing.

Every change is logged in `accountant_reward_changes`, and each client is judged by the choice in force when they subscribed. A client is credited when they join through the link or code, or subscribe within 30 days of being linked.

## Checkout

1. `pricing/premium/checkout/index.php` passes the source through `accountant_checkout_source($sourceCode)`, so a code typed in the app wins over an older first visit.
2. `checkout_discount_apply()` in `checkout_discounts.php`, which `premium_start_checkout()` calls, asks `accountant_checkout_offer($pdo, $userId, $source)` when the buyer has no checkout code that applies. It returns null, or:
   - `['type' => 'trial', 'days' => N, ...]`: the existing affiliate free month stays.
   - `['type' => 'percent_off', 'percent' => 50, 'months' => 12, ...]`: `checkout_discount_accountant()` turns it into a discount like a checkout code's, which drops `trial_period_days` and applies the Stripe coupon `argo_acct_50_12` (50% off, repeating for 12 months). The session metadata gets `argo_accountant_offer = half_price` beside the `source_code` that credits the accountant.
   - Both carry `affiliate_id` and `source_code`.
3. A partner's checkout code the buyer typed wins over the half price, since Stripe takes one coupon. The accountant is still credited through the source.

The header offer bar and the pricing cards already show half price to a visitor referred by an accountant who chose Give it to my clients, through `premium_referral_half_price()` in `premium_referral_offer.php`.

## Accountant licence

The licence is a row in `premium_subscription_keys` and `premium_subscriptions` with `plan_tier = 'accountant'`. `api/license/validate.php` returns that tier in the existing `plan` field. It works on 3 computers, listed in `accountant_licence_devices`. A fourth computer takes the place of the one used longest ago, and the dashboard can remove a computer.

A client's Premium key that the accountant attaches to a file they keep is redeemed to the device ID `company:` followed by the company hash, so it never takes one of the client's own computers.

## Plan pass

A plan pass lets an accountant's app honour a client's Premium inside that client's company file.

- Format: `base64url(payload JSON) . "." . base64url(Ed25519 signature)`.
- Payload: `{"v":1,"companyId":"...","plan":"premium","validUntil":"YYYY-MM-DD","issuedAt":"YYYY-MM-DDTHH:MM:SSZ"}`.
- `validUntil` is the end of the client's paid period plus 14 days.
- The company hash used everywhere else is `hash('sha256', companyId)`, the same as `CompanyIdentity.Hash` in the app. The server never stores the company ID itself.

### Keypair setup

Make the keypair once, on your own computer:

```php
$pair = sodium_crypto_sign_keypair();
echo base64_encode(sodium_crypto_sign_secretkey($pair)), "\n";
echo base64_encode(sodium_crypto_sign_publickey($pair)), "\n";
```

- Put the secret key in `.env` as `PLAN_PASS_SIGNING_KEY` (base64 of the 64 byte secret key, or of the 32 byte seed).
- Put the public key in the app's `PlanPass.cs`.
- Without `PLAN_PASS_SIGNING_KEY`, `plan_pass` comes back null and the app falls back to the client's own licence check.

## Endpoints

Every endpoint takes a POST with a JSON body unless noted. Success is `{"success": true, ...}`. Failure is `{"success": false, "status": "<code in lower case>", "errorCode": "<CODE>", "message": "<text for the user>"}` with a matching HTTP status. A 429 carries `Retry-After`.

Endpoints that act for an accountant take `license_key` and `device_id` in the body, or the `X-License-Key` and `X-Device-Id` headers. A wrong key gives 401 `UNAUTHORIZED`.

### POST /api/license/validate.php (existing, two additions)

- Request also accepts `company_id` and `company_name`. With a valid Premium key and a `company_id`, the response adds `plan_pass` and `plan_valid_until`.
- An accountant licence returns `plan: "accountant"`, `devices_used`, `device_limit` (3), `accountant_status` (pending, verified, declined or ended) and `accountant` (`{state, declined_until, level, code, computers_max, computers_used}`). An ended licence returns `status: "expired"`.

### POST /api/accountant/apply.php

Joins from the app. Rate limit `accountant_apply_ip`.

- Request: `full_name`, `firm` (or `firm_name`), `email`, `phone`, `country`, `region`, `city`, `body` (null for a bookkeeping business), `membership_number`, `website`, `list_in_directory`, `agrees_to_terms`, `reward_mode` (`pay_me` or `give_to_clients`), `code`, `invite_code`, `device_id` (required).
- Response: `{status: "pending", license_key, code, account_created, message}`.
- Errors: 400 `DEVICE_REQUIRED`, 422 `INVALID` with a message saying what to fix.

### POST /api/accountant/status.php

- Request: `{license_key, device_id}`, both required.
- Response: `status`, `declined_until`, `level`, `next_level`, `next_level_clients`, `name`, `firm`, `email`, `body`, `membership_number`, `verified_on`, `code`, `link`, `link_url`, `link_live`, `payout_email`, `payout_method` (`paypal` or `wise`), `payout_to` (where the next payout goes, in words, such as "Wise in EUR to ana@example.com"), `reward_mode` (`pay_me` or `give_to_clients`), `clients_linked`, `clients_on_premium`, `referred_customers`, `installs`, `earned`, `paid`, `available`, `pending`, `saved_by_clients`, `next_payout`, `devices_used`, `device_limit`, `listed`, `listing`, `dashboard_url`. Money is in CAD.

### POST /api/accountant/reward.php

- Request: `{license_key, reward_mode: "pay_me" | "give_to_clients"}`.
- Response: `{reward_mode}`. Error: 400 `INVALID`.

### POST /api/accountant/code.php

A client types an accountant's code in the app. Rate limit `accountant_lookup_ip`.

- Request: `{code}`.
- Response: `{code, name, firm, verified: true, offer: "free_month" | "half_price_first_year", checkout_url}`. Open `checkout_url` in the browser: it goes through `/a/{code}?to=checkout&via=code`, which credits the accountant and keeps the code for 30 days.
- Error: 404 `NOT_FOUND` unless the accountant is verified.

### POST /api/accountant/linked.php

- Request: `{company_hash}`. Rate limit `accountant_lookup_ip`.
- Response: `{linked: false}`, or `{linked: true, name, firm, email, verified, code, offer, listing}`.

### POST /api/accountant/invite.php

A client asks their accountant to join. Rate limits `accountant_invite_ip` and `accountant_invite_email`.

- Request: `{company_hash, company_name, owner_name, accountant_name, accountant_email, note, client_license_key}`.
- Response: `{invite_code, linked, message}`. `invite_code` is 16 upper case hex characters. An accountant already in the programme is linked straight away and `linked` is true.

### POST /api/accountant/remind.php

The accountant tells a client they are ready for the books. Rate limit `accountant_remind`.

- Request: `{license_key, company_hash}`.
- Response: `{message}`. Error: 404 `NO_EMAIL` when the client has no email on file.

### POST /api/accountant/attach-key.php

The accountant attaches a client's Premium key to a file they keep.

- Request: `{license_key, client_key, company_hash or company_id, company_name}`.
- Response: `{plan, plan_valid_until, plan_pass, message}`. `plan_pass` is null unless `company_id` was sent.
- Errors: 404 `INVALID_KEY`, 422 `EXPIRED` or `INVALID_KEY`, 429 `RATE_LIMITED`.

### POST /api/accountant/transfer/upload.php

Sends a locked file. A client sends an accountant's copy (`kind: "copy"`) from their own Premium. An accountant sends a changes file (`kind: "changes"`) from their accountant licence. The file is locked with a password on the sender's computer, so the server only holds encrypted bytes. Files are at most 500 MB and are deleted 14 days after upload.

1. **Start**, `action: "start"`: `{license_key, device_id, kind, company_id or company_hash, company_name, owner_name, copy_id, dividing_date, size_bytes, sha256, note, accountant_email (copy), client_email}`. Response: `{transfer_id, upload_token, chunk_bytes: 8388608, chunk_url, expires_at}`. Errors: 401 `UNAUTHORIZED`, 403 `NOT_A_CLIENT` or `NOT_AN_ACCOUNTANT`, 400 `INVALID`.
2. **Chunk**: `POST {chunk_url}{offset}`, which is `?action=chunk&transfer_id=...&offset=...`, with the raw bytes as the body and the `X-Upload-Token` header. Response: `{received_bytes, size_bytes}`. A chunk at the wrong offset gives 409 `BAD_CHUNK` with `received_bytes`, so the app resumes from there.
3. **Finish**, `action: "finish"`: `{transfer_id, upload_token}`. Checks the size and SHA-256 and emails the other side. Response: `{transfer, emailed}`. Error: 409 `INCOMPLETE` with `received_bytes`.
4. **Cancel**, `action: "cancel"`: `{transfer_id, upload_token}`. Response: `{state: "deleted"}`.

A `transfer` object is `{transfer_id, kind, copy_id, company_name, owner_name, file_name, size_bytes, state, created_at, expires_at, downloaded_at, accepted_at, download_url}`.

### GET /api/accountant/transfer/download.php?token=...

Streams the file and records `downloaded_at`. The link in the email points here. Gives 410 when the file has been deleted. Rate limit `accountant_download`.

### POST /api/accountant/transfer/status.php

- Request: `{license_key, device_id, company_id or company_hash, action: "list" | "accept" | "withdraw", transfer_id, accepted_by}`.
- **list** from an accountant licence: `{clients, transfers}`. Each client is `{company_hash, company_name, owner_name, linked_via, linked_at, invited_at, copy_sent_at, copy_id, copy_dividing_date, copy_download_url, changes_sent_at, changes_accepted_at, accepted_by, plan, plan_valid_until}`.
- **list** from a client's Premium (needs the company): `{transfers}`, where each changes file adds `from` (the accountant's name) and `note`.
- **accept**: the client accepts a changes file. Response: `{transfer}`.
- **withdraw**: the sender deletes their file. Response: `{transfer}`.
- Error: 404 `NOT_FOUND`.

## Rate limits

All are in `config/rate_limits.php` and can be changed with `RL_*` in `.env`: `accountant_apply_ip`, `accountant_invite_ip`, `accountant_invite_email`, `accountant_contact_ip`, `accountant_contact_to`, `accountant_remind`, `accountant_lookup_ip`, `accountant_api_auth`, `accountant_transfer_start`, `accountant_transfer_ip`, `accountant_download`.

## Cron

`cron/accountant_daily.php` runs daily at 03:30. It deletes expired and abandoned transfer files and refreshes every accountant's level. See section 28 of `read-me/Cron-jobs.md`.

```
30 3 * * * /usr/bin/php /home/argorobots/public_html/cron/accountant_daily.php
```

## Files on disk

Transfer files are stored under `storage/accountant-transfers/` with random names. The folder's `.htaccess` refuses every request, so files only leave through `download.php`.

## Env vars

| Name | What it is |
|---|---|
| `PLAN_PASS_SIGNING_KEY` | Base64 Ed25519 secret key or seed for plan passes |

## Tables

- `affiliates`: new columns for accountants (`kind`, contact details, body and membership number, directory listing, `reward_mode`, `level`, `licence_key`).
- `premium_subscriptions.plan_tier` and `premium_subscription_keys.plan_tier`: gain `accountant`.
- `accountant_clients`: each client an accountant works for, and how they were linked.
- `accountant_invites`: a client's invite to their accountant.
- `accountant_transfers`: copies and changes files sent through Argo.
- `accountant_licence_devices`: the computers an accountant licence is on. No environment column, because licence keys carry none.
- `accountant_reward_changes`: every reward choice, with the time it was made.

The CREATE statements are in the Argo accountants section of `mysql_schema.sql`, and the ALTER statements for an existing database are in the commented "For existing installs" block above it.
