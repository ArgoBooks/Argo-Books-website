# Payment Provider Setup

Full setup for Stripe, PayPal, Square and Razorpay on the **payment portal**, and for Stripe's **Argo Books Premium billing**.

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

## Razorpay

> **Status:** built and switched off. Razorpay is for Indian businesses only. Nothing offers it until that site's `.env` has `RAZORPAY_ENABLED=true` and the desktop app has `RazorpayRelease.Ready` set to `true`. Test on dev first (section D), then switch on production (section E).

The portal Connect flow uses Razorpay's Technology Partner OAuth with the `read_write` scope. A business approves Argo Books on Razorpay's own page, its customers pay invoices by UPI, card or netbanking in Razorpay Checkout, and the money settles to the business's own Razorpay account. Unlike the other providers, Razorpay gives one application two clients: the **development client**, which the dev site uses in test mode, and the **production client**, which argorobots.com uses in live mode. Access tokens last 90 days and `cron/razorpay_token_refresh.php` renews them (read-me/Cron-jobs.md, section 31).

### A. Become a Technology Partner

1. Go to https://razorpay.com/partners and click **Become a Partner**. Sign up with an email address or phone number and enter the OTP Razorpay sends. Partners can be based in any country, Canada included, but can only onboard businesses in the country they joined for, so join for **India**.
2. Every partner starts as a Service Partner. In the Dashboard, go to **Partner > Home** and click **Explore Now**. Choose the business type that fits accounting software, answer **Yes** when asked whether you have a product to manage payments for your sub-merchants, and enter your phone number, `https://argorobots.com` and the business details.
3. Wait for Razorpay's team. The review takes about 2 to 3 weeks and they may ask about the use case: Argo Books is accounting software whose Indian users connect their own Razorpay account to take invoice payments on its customer payment portal.
4. KYC (**Partner > Home > Submit KYC**) is only needed to receive Razorpay's partner commissions, so it can wait.

### B. Create the OAuth application

Do this once the switch to Technology Partner is approved. Only an **Owner** user of the partner account can create applications.

1. In the Dashboard, go to **Partner > Applications** and click **Create Application**.
2. **Name:** `Argo Books`, which Razorpay shows on its approval page. **Website:** `https://argorobots.com`. **Logo:** a square Argo Books icon. Click **Save**.
3. The application now shows a **Development** client and a **Production** client, each with its own **Client ID** and **Client Secret**. Set each client's **Redirect URIs**:
   - Development client: `https://dev.argorobots.com/api/portal/connect/callback/razorpay`
   - Production client: `https://argorobots.com/api/portal/connect/callback/razorpay`
4. Click **Save**.
5. Copy the development pair into the dev site's `.env` and the production pair into production's:
   ```
   RAZORPAY_TEST_CLIENT_ID=...      # development client
   RAZORPAY_TEST_CLIENT_SECRET=...
   RAZORPAY_LIVE_CLIENT_ID=...      # production client
   RAZORPAY_LIVE_CLIENT_SECRET=...
   ```

`APP_ENV=sandbox` uses the `TEST` pair in test mode and `APP_ENV=production` the `LIVE` pair in live mode. If Razorpay's page says "Client authentication failed", the redirect URI saved on that client doesn't match what the site sent.

### C. Application webhook

The application's webhook covers every business that has connected Argo Books, and the Dashboard keeps a separate one for **Test** and **Live** mode.

1. Switch the Dashboard to **Test** mode, go to **Applications** and click **Manage Webhook** on the Argo Books application.
2. **Webhook URL:** `https://dev.argorobots.com/api/portal/webhooks/razorpay`
3. **Secret:** a long random string, for example from `php -r "echo bin2hex(random_bytes(32));"` on your own computer. Razorpay never shows it again after saving, so copy it first.
4. **Events:**
   - `payment.captured`
   - `payment.failed`
   - `order.paid`
   - `refund.processed`
   - `refund.failed`
   - `account.app.authorization_revoked`
5. Click **Save**. In Test mode Razorpay asks for an OTP when you save a webhook; the default one is `754081`.
6. Switch the Dashboard to **Live** mode and repeat with `https://argorobots.com/api/portal/webhooks/razorpay` and a different secret.
7. Copy each secret into its site's `.env`:
   ```
   RAZORPAY_TEST_WEBHOOK_SECRET=...   # dev site
   RAZORPAY_LIVE_WEBHOOK_SECRET=...   # production
   ```

### D. Test on dev

1. In the dev site's `.env`, with the development client and the test webhook secret from B and C, add `RAZORPAY_ENABLED=true`.
2. Add the dev crontab line for `razorpay_token_refresh.php` (read-me/Cron-jobs.md, section 31).
3. In a desktop build with `RazorpayRelease.Ready` set to `true`, signed in to the dev site, connect Razorpay from the payment portal settings. Razorpay's page opens: sign in as the owner of a Razorpay account (your partner account works) and click **Authorize**. The browser shows "Connection Successful" and Argo Books shows the account id under Connected.
4. Publish an invoice in INR and open it on the portal. Pay it with Razorpay, using:
   - UPI: `success@razorpay` pays and `failure@razorpay` fails.
   - Card: `4100 2800 0000 1007` (Visa) with any future expiry date and any CVV. On the test bank page, an OTP of 4 to 10 digits pays and one under 4 digits fails.
5. Check the invoice shows as paid on the portal and in Argo Books, and that `/admin/payments/` (Sandbox view) lists the payment and shows Razorpay connected on the Companies tab.
6. Refund that payment from Argo Books and check the refund completes.
7. Connect again and decline on Razorpay's page: the browser shows "Not Connected" and Argo Books asks you to try again.
8. Revoke access in Razorpay's Dashboard (**Applications**, **Revoke** beside Argo Books): Argo Books shows Razorpay as disconnected. Connect once more, then disconnect from Argo Books.
9. The next morning, the "Razorpay token renewal (dev)" card on `/admin/crons/` shows an ok run. A new connection is not due for renewal until 15 days before its token runs out.

### E. Switch on production

1. In production's `.env`, with the production client and the live webhook secret, add `RAZORPAY_ENABLED=true`.
2. Add the production crontab line for `razorpay_token_refresh.php` if it isn't there yet.
3. Set `RazorpayRelease.Ready` to `true` in the desktop repo and release that version. Until it ships, no user is offered Razorpay.

A business whose own Razorpay account isn't activated for payments yet sees "Your Razorpay account isn't activated for payments yet" when it connects, and has to finish activation in its Razorpay dashboard first.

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

# Razorpay (portal only, India; RAZORPAY_ENABLED stays false until tested)
RAZORPAY_ENABLED=false
RAZORPAY_LIVE_CLIENT_ID=...
RAZORPAY_LIVE_CLIENT_SECRET=...
RAZORPAY_LIVE_WEBHOOK_SECRET=...
RAZORPAY_TEST_CLIENT_ID=...
RAZORPAY_TEST_CLIENT_SECRET=...
RAZORPAY_TEST_WEBHOOK_SECRET=...
```
