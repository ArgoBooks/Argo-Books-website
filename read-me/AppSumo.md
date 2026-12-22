# AppSumo lifetime deal

Argo Books Premium is sold as a lifetime deal on AppSumo through AppSumo's Licensing API. Each AppSumo license unlocks one Premium key (`PREM-...`) that the buyer enters in the app with Upgrade, then Enter a Key. The key's `plan_tier` is `premium_payroll_ca`, Premium with Canadian payroll, because the deal includes Canadian payroll in every tier.

## Tiers

| Tier | Price (USD) | Receipt scans, spreadsheet imports and bank statement imports per month |
|---|---|---|
| 1, Premium Starter | \$69 | 100 each |
| 2, Premium Plus | \$139 | 250 each |
| 3, Premium Max | \$209 | 500 each |

The limits live in `APPSUMO_TIER_MONTHLY_LIMITS` in `appsumo/appsumo_limits.php`. `api/receipt/scan_quota.php` and `api/ai-import/usage.php` use them in place of the Premium limits whenever the key belongs to an AppSumo license that is not deactivated. Everything else is plain Premium.

## Endpoints

| URL | File | What it does |
|---|---|---|
| `https://argorobots.com/webhooks/appsumo.php` | `webhooks/appsumo.php` | Receives every license event. A GET answers 200 so AppSumo can validate the URL. |
| `https://argorobots.com/appsumo/` | `appsumo/index.php` | OAuth redirect. Trades the `code` for the buyer's AppSumo license and shows their Premium key. Without a code it explains how to redeem. |

Both URLs are saved on the Redemption page of the AppSumo Partner Portal. The redirect URL there must match `APPSUMO_REDIRECT_URI` exactly, or the token exchange fails.

## How a license maps to a key

- **purchase:** creates the `appsumo_licenses` row and a new unredeemed lifetime key in `premium_subscription_keys` with `plan_tier` `premium_payroll_ca` (batch `AppSumo`, or `AppSumo test` for test webhooks).
- **activate:** marks the license active.
- **upgrade and downgrade:** AppSumo issues a new license with `prev_license_key`. The Premium key moves to the new license, so the buyer keeps the key already in their app, and the new tier's limits apply at once.
- **deactivate (refund):** disables the key and ends its Premium subscription.
- **renewed, past_due, migrate:** recorded only.

Every event is stored in `appsumo_license_events`, which also makes repeats harmless. Events arrive out of order, so an event older than the last one applied to a license is skipped, ordered by `created_at` and then purchase, activate and deactivate.

If a buyer reaches the redirect before the purchase webhook has been processed, the page fetches the license from the Licensing API and creates the key itself. The buyer's email from AppSumo's ID token is saved as the key's `customer_email`.

## Security

The webhook checks `X-Appsumo-Signature`, an HMAC-SHA256 of `X-Appsumo-Timestamp` followed by the raw body, keyed with the private key. A bad signature, or a timestamp more than five minutes from the server clock, gets 401 and nothing is processed.

## Environment variables

Set on both servers, in `.env`:

| Variable | Where it comes from |
|---|---|
| `APPSUMO_PRIVATE_KEY` | Partner Portal, Redemption page, API key. Signs webhooks and authenticates Licensing API calls. |
| `APPSUMO_CLIENT_ID` | Partner Portal, Redemption page, OAuth keys. |
| `APPSUMO_CLIENT_SECRET` | Partner Portal, Redemption page, OAuth keys. Shown once; regenerate it if lost. |
| `APPSUMO_REDIRECT_URI` | Optional. Defaults to `https://argorobots.com/appsumo/`. |

## Tables

`appsumo_licenses` and `appsumo_license_events` in `mysql_schema.sql`. Licenses carry no `environment` column, like `premium_subscription_keys`, because a Premium key works on either site.

## Distribution rule

While the deal is listed on AppSumo, no lifetime deal may run on other deal sites, StackSocial included (Partner Terms 5.4.14). The agreements are saved outside the repo in `Desktop\AppSumo\Agreements`.
