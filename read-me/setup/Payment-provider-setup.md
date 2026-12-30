# Payment Provider Setup

Full setup for Stripe, PayPal, and Square on the **payment portal**, and for Stripe's **Argo Books Premium billing**.

Each provider has two completely separate apps: **sandbox** and **live**. They have separate client IDs, secrets, webhook IDs, and redirect-URI allowlists. Configuring one does not carry over to the other. Repeat every step below twice, once per environment.

The website is environment-switched by `APP_ENV` in `.env`:

```
APP_ENV=sandbox       # uses sandbox keys and URLs
APP_ENV=production    # uses live keys and URLs
```

And `SITE_URL` controls what host is sent as `redirect_uri` to each provider, which is matched against the allowlists below:

```
# sandbox
SITE_URL=https://dev.argorobots.com

# production
SITE_URL=https://argorobots.com
```

## What each provider handles

The website has three integration points. The first two apply to every provider; Premium billing is Stripe only. Provider-specific quirks are called out in the respective sections below.

1. **Portal Connect**: Argo Books desktop users authorize the website to receive invoice payments through their own provider account (OAuth / Connect onboarding).
2. **Portal payment webhooks**: backup confirmation when a portal invoice captures or refunds. The primary path is synchronous via `process-payment.php`; the webhook covers the case where the customer closes their browser before the success page loads.
3. **Premium billing**: argorobots.com customers paying for Argo Books Premium, through Stripe Managed Payments.

---

## Stripe

The portal Connect flow uses Stripe Connect Express. Stripe Account Links generate one-time onboarding URLs, so there's **no redirect-URI allowlist** to maintain (unlike PayPal / Square). Premium billing goes through Stripe Checkout with Managed Payments.

### A. Create / enable the platform account

1. Sign in at https://dashboard.stripe.com.
2. Click the account name in the top-left of the dashboard. For sandbox setup, click **Switch to sandbox** and pick a sandbox (or create one via **Manage sandboxes**). For live setup, click **Exit sandbox**. The dashboard reloads in the chosen environment. Every step below must be repeated once per environment.
3. Open **Developers > API keys** (easiest way: type "API keys" into the top search bar). Copy the publishable and secret keys into `.env`:
   ```
   STRIPE_SANDBOX_SECRET_KEY=sk_test_...
   STRIPE_SANDBOX_PUBLISHABLE_KEY=pk_test_...
   STRIPE_LIVE_SECRET_KEY=sk_live_...
   STRIPE_LIVE_PUBLISHABLE_KEY=pk_live_...
   ```

### B. Enable Connect (portal Connect)

1. Search "Connect onboarding options" in the top search bar, or go directly to **Settings -> Connect -> Onboarding options**. If that page loads, Connect is already enabled on the account.
2. **Countries**: click **Select all** in the top-right.
3. No redirect URLs to whitelist. The server creates one-time onboarding URLs via Stripe Account Links.
4. Search "Express Dashboard" in the top search bar, or go directly to **Settings -> Connect -> Express Dashboard**. Enter "Argo Books" for the name, and select the Argo Books logo.

### C. Portal payment webhook

In the Stripe Dashboard (Test mode for sandbox, Live mode for live):

1. Search "Webhooks" in the top search bar and click "Add destination".
2. **Endpoint URL:**
   - Sandbox: `https://dev.argorobots.com/api/portal/webhooks/stripe`
   - Live:    `https://argorobots.com/api/portal/webhooks/stripe`
3. **Events to send:**
   - `payment_intent.succeeded`
   - `charge.refunded`
4. After creating, click into the endpoint and reveal the **Destination ID** (`whsec_...`). Copy into `.env`:
   ```
   STRIPE_SANDBOX_PORTAL_WEBHOOK_SECRET=whsec_...
   STRIPE_LIVE_PORTAL_WEBHOOK_SECRET=whsec_...
   ```

### D. Premium billing (Managed Payments)

Stripe sells Premium as the merchant of record: it runs the checkout page, collects and files sales tax, renews subscriptions, handles plan switches and cancellations, and emails receipts. Do this once per environment.

1. **Turn on Managed Payments.** Search "Managed Payments" in the top search bar and apply. Stripe reviews the account before it is switched on, and the checkout page refuses to open until it is.
2. **Webhook.** Add a destination the same way as section C:
   - Sandbox: `https://dev.argorobots.com/webhooks/stripe-premium.php`
   - Live:    `https://argorobots.com/webhooks/stripe-premium.php`
   - Events: `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `invoice.paid`, `customer.subscription.updated`, `customer.subscription.deleted`, `charge.refunded`

   Copy its signing secret into `.env`:
   ```
   STRIPE_SANDBOX_PREMIUM_WEBHOOK_SECRET=whsec_...
   STRIPE_LIVE_PREMIUM_WEBHOOK_SECRET=whsec_...
   ```
3. **Failed renewals.** Search "Revenue recovery" and set how long Stripe retries a declined card, then set the subscription to be **cancelled** once every retry has failed. A cancelled subscription ends Premium on the site; one left unpaid keeps the row in "Payment due" for good. Turn on the customer emails for failed payments and expiring cards in the same place.

Nothing else to create by hand. The first checkout of each plan creates its product and its monthly and yearly prices, at the prices in `config/pricing.php`:

- Premium: product `argo_books_premium`, lookup keys `argo_premium_monthly` and `argo_premium_yearly`.
- Premium with payroll: product `argo_books_premium_payroll`, lookup keys `argo_premium_payroll_monthly` and `argo_premium_payroll_yearly`. `PREMIUM_PAYROLL_MONTHLY_PRICE` and `PREMIUM_PAYROLL_YEARLY_PRICE` in `.env` set its amounts (\$30 and \$300 CAD when unset).

Countries with their own price in `config/local_prices.php` are sorted into price groups, one for each currency, set of amounts and tax treatment (`premium_price_groups()` in `config/pricing.php`). The first checkout from a group creates that group's prices the same way, with the group's key on the end of the lookup key, for example `argo_premium_monthly_eur_9_90_incl`. Each has the CAD price as its default and the group's own amount as a currency option, with tax included or added as the table says, and `metadata.argo_price_group` names the group. The checkout passes the group's currency, so the buyer pays exactly the price the site showed. Premium with payroll is shown on the pricing cards only in `PREMIUM_PAYROLL_COUNTRIES` and to visitors whose country is unknown, and only those countries get a payroll price of their own; taking a code off the list stops both. Anyone sent to the pricing page with `?plan=premium_payroll`, as the app's payroll button does, sees the payroll card wherever they are, and a payroll checkout goes ahead from any country Premium is sold in, at the CAD price when the country has no payroll price of its own. Each subscription row records its Stripe price's group in `premium_subscriptions.price_group`, which the subscription page uses for the price it shows and the difference payroll adds.

The first visit to the customer billing page creates its settings, which offer Premium at the price of the country the subscription was bought from and Premium with payroll at the payroll price in the subscription's currency, so subscribers switch plans without changing currency. A subscription can't change currency, so someone billed in CAD switches only between CAD prices, even from a country with a price of its own. A visitor from a country Premium isn't sold in gets the billing page without plan switching. When a price in `config/pricing.php` or `config/local_prices.php` changes, the next checkout creates a new price; existing subscribers stay on the price they signed up at.

---

## PayPal

> **Status:** PayPal is not in use. Premium is billed through Stripe, and the portal Connect flow (merchants accepting invoice payments through their own PayPal) is **currently disabled**, because PayPal's OAuth identity endpoint doesn't support Business-account onboarding, so the flow can't actually connect real merchants. Re-enabling requires migrating to PayPal Partner Referrals API after approval into PayPal Platforms & Marketplaces (see Admin guide for the application process). Until then, the portal runs on Stripe and Square only.

### A. Create the apps

Only needed when the portal Connect flow is re-enabled. Do this once per environment.

1. Sandbox: https://developer.paypal.com/dashboard/applications/sandbox
2. Live:    https://developer.paypal.com/dashboard/applications/live
3. **Create App** -> name it (Any name is fine. You can choose "Argo Books"), choose **Merchant**, pick a sandbox business account on the sandbox side.
4. Note down the **Client ID** and **Secret** and put them in `.env`:
   ```
   PAYPAL_SANDBOX_CLIENT_ID=...
   PAYPAL_SANDBOX_CLIENT_SECRET=...
   PAYPAL_LIVE_CLIENT_ID=...
   PAYPAL_LIVE_CLIENT_SECRET=...
   ```

### B. Enable "Log in with PayPal" (payment portal): NOT CURRENTLY ACTIVE

> **Skip this section.** The portal Connect flow for PayPal is disabled in the code (see `api/portal/connect.php` and `api/portal/connect-callback.php`). The steps below are retained for reference / future re-enablement only. When migrating to Partner Referrals API, this section will be replaced with **Enable Commerce Platform** setup, not Log in with PayPal.

Historical steps (do not action):

1. Scroll to the **Features** section.
2. Check **Log in with PayPal**.
3. Click **Manage** under that checkbox.
4. Under **Return URL**, add the redirect that matches that app's environment.
5. Under **Information requested from customers**, check Full Name and Email.
6. Fill in **Privacy Policy URL** and **User Agreement URL**.
7. **Save** at the bottom of the sub-form.

### C. Portal payment webhook: NOT CURRENTLY ACTIVE

> **Skip this section.** The portal Connect flow for PayPal is disabled, so this webhook will never fire. Steps retained for reference only. When migrating to Partner Referrals API, this webhook will be re-added with additional merchant-lifecycle events (`MERCHANT.ONBOARDING.COMPLETED`, `MERCHANT.PARTNER-CONSENT.REVOKED`, etc.) on top of the capture events listed below.

Historical steps (do not action):

- **Webhook URL:**
  - Sandbox app: `https://dev.argorobots.com/api/portal/webhooks/paypal`
  - Live app:    `https://argorobots.com/api/portal/webhooks/paypal`
- **Event types:**
  - `PAYMENT.CAPTURE.COMPLETED`
  - `PAYMENT.CAPTURE.REFUNDED`

```
PAYPAL_PORTAL_SANDBOX_WEBHOOK_ID=...
PAYPAL_PORTAL_LIVE_WEBHOOK_ID=...
```

---

## Square

The portal Connect flow uses standard Square OAuth with the `PAYMENTS_WRITE`, `PAYMENTS_READ`, and `MERCHANT_PROFILE_READ` scopes.

### A. Create the app

Unlike PayPal / Stripe sandbox-vs-live being separate apps, Square uses **one app with two environments**, toggled by the **Sandbox / Production** tabs at the top of each inner page.

1. Sign in at https://developer.squareup.com/console/en/apps.
2. Click the **+** tile to create a new app. Name it (e.g., "Argo Books"). If an app already exists, click **Open**.
3. In the left sidebar, go to **Credentials**. Switch between the **Sandbox** and **Production** tabs at the top of the page; for each tab copy:
   - **Application ID** (sandbox starts `sandbox-sq0idb-...`, production starts `sq0idp-...`)
   - **Access token** (click **Replace** if it's hidden / hasn't been generated yet)
4. In the left sidebar, click **Locations**. Pick a location for each environment and copy its **Location ID**.
   - **Sandbox location address:** anything. Sandbox data is never seen by real customers.
   - **Live location address:** the registered address of Argo Books. For a sole proprietor with no separate office, your home address is fine. Note that this address appears on the receipts Square emails to customers, so use a P.O. Box / virtual office instead if you'd rather not put your home address on receipts. Although, these are paid services (\$10 - \$30 / month)
5. Here's what the `.env` should look like:
   ```
   SQUARE_SANDBOX_APP_ID=sandbox-sq0idb-...
   SQUARE_SANDBOX_ACCESS_TOKEN=...
   SQUARE_SANDBOX_LOCATION_ID=...
   SQUARE_LIVE_APP_ID=sq0idp-...
   SQUARE_LIVE_ACCESS_TOKEN=...
   SQUARE_LIVE_LOCATION_ID=...
   ```
   The OAuth Application Secret (`SQUARE_*_APP_SECRET`) lives on the **OAuth** page, covered in section B.

### B. OAuth setup (portal Connect)

In the left sidebar of the app, click **OAuth**. Like the Credentials page, this page also has **Sandbox / Production** tabs at the top. Repeat the steps below once per tab.

1. **Application Secret**. Copy it into the `.env`:
   ```
   SQUARE_SANDBOX_APP_SECRET=...
   SQUARE_LIVE_APP_SECRET=...
   ```
2. **Redirect URL**: Square only allows one redirect URL per environment. Replace whatever's there with:
   - Sandbox tab: `https://dev.argorobots.com/api/portal/connect/callback/square`
   - Production tab: `https://argorobots.com/api/portal/connect/callback/square`

When an Argo Books user clicks **Connect** on Square, their browser is sent to Square's authorize URL (`connect.squareupsandbox.com/oauth2/authorize` in sandbox, `connect.squareup.com/oauth2/authorize` in live). If they land on a **blank page**, that means the Redirect URL saved on this OAuth page doesn't match what the server sent.

### C. Portal payment webhook

Square calls webhooks **Webhook subscriptions** (same idea, different name). In the left sidebar, click **Webhooks -> Subscriptions**. Repeat the steps below once per **Sandbox / Production** tab.

1. Click **Add subscription**.
2. **Name:** `Portal payments`.
3. **Notification URL:**
   - Sandbox tab: `https://dev.argorobots.com/api/portal/webhooks/square`
   - Production tab: `https://argorobots.com/api/portal/webhooks/square`
4. **API version:** `2026-01-22`. This should match the `Square-Version` header the rest of the code sends (grep `Square-Version` to verify the current value). If the code's API version is later bumped, update existing subscriptions to match so payload shapes stay consistent.
5. **Event types**, subscribe to:
   - `payment.created`
   - `payment.updated`
   - `refund.created`
   - `refund.updated`
6. After saving, click into the subscription and reveal the **Signature Key**. Copy to `.env`:
   ```
   SQUARE_SANDBOX_PORTAL_WEBHOOK_SIGNATURE_KEY=...
   SQUARE_LIVE_PORTAL_WEBHOOK_SIGNATURE_KEY=...
   ```

---

## Recap: full `.env` block

```
# environment
APP_ENV=sandbox
SITE_URL=https://dev.argorobots.com

# Stripe
STRIPE_LIVE_SECRET_KEY=sk_live_...
STRIPE_LIVE_PUBLISHABLE_KEY=pk_live_...
STRIPE_LIVE_PORTAL_WEBHOOK_SECRET=whsec_...
STRIPE_LIVE_PREMIUM_WEBHOOK_SECRET=whsec_...
STRIPE_SANDBOX_SECRET_KEY=sk_test_...
STRIPE_SANDBOX_PUBLISHABLE_KEY=pk_test_...
STRIPE_SANDBOX_PORTAL_WEBHOOK_SECRET=whsec_...
STRIPE_SANDBOX_PREMIUM_WEBHOOK_SECRET=whsec_...

# PayPal (portal only, currently disabled)
PAYPAL_LIVE_CLIENT_ID=...
PAYPAL_LIVE_CLIENT_SECRET=...
PAYPAL_SANDBOX_CLIENT_ID=...
PAYPAL_SANDBOX_CLIENT_SECRET=...
PAYPAL_PORTAL_LIVE_WEBHOOK_ID=...
PAYPAL_PORTAL_SANDBOX_WEBHOOK_ID=...

# Square
SQUARE_LIVE_APP_ID=...
SQUARE_LIVE_APP_SECRET=...
SQUARE_LIVE_ACCESS_TOKEN=...
SQUARE_LIVE_LOCATION_ID=...
SQUARE_LIVE_PORTAL_WEBHOOK_SIGNATURE_KEY=...
SQUARE_SANDBOX_APP_ID=sandbox-sq0idb-...
SQUARE_SANDBOX_APP_SECRET=...
SQUARE_SANDBOX_ACCESS_TOKEN=...
SQUARE_SANDBOX_LOCATION_ID=...
SQUARE_SANDBOX_PORTAL_WEBHOOK_SIGNATURE_KEY=...
```
