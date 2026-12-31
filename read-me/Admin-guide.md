# Payment System - Admin Guide

## Payment Processor Fees

Invoices paid through the Payment Portal can add **2.9% + \$0.30 CAD** on top of the invoice total, set in `.env` via `PROCESSING_FEE_PERCENT` and `PROCESSING_FEE_FIXED`. The merchant decides per invoice via the "pass processing fee" toggle:

- **Toggle on** → the merchant passes the cost on to the customer. Customer pays invoice total + 2.9% + \$0.30.
- **Toggle off** → customer pays just the invoice total. The merchant absorbs the cost.

Argo Books Premium has no added fee. Customers pay the plan price plus any sales tax, and Stripe takes its fee out of what Argo Books receives: the standard Stripe rate below plus 3.5% for Managed Payments, which covers collecting and filing sales tax.

Argo Books, and the companies using Argo Books pay these fees when they move the money out of their Stripe or Square account and into their normal bank account. Below are the rates that the payment providers charge:

### Stripe

- **Standard Rate:** 2.9% + \$0.30 CAD per transaction
- **International Cards:** Additional 1.5%
- **Currency Conversion:** Additional 1%

### PayPal

> **Note:** PayPal is currently **not supported** as a payment provider in the customer-facing Payment Portal. Merchants cannot connect their PayPal Business account through Argo Books, and customers paying invoices will only see Stripe and Square as options.
>
> The reason: PayPal's "Log in with PayPal" OAuth flow refuses to return merchant identity for Business accounts, so the Connect flow can't onboard real merchants. Proper onboarding requires PayPal **Partner Referrals API**, which is gated behind their **Platforms & Marketplaces** partner program. To re-enable PayPal in the portal, Argo Books needs to:
> 1. Form a registered business entity (e.g., a Canadian-Controlled Private Corporation. See "Forming a business entity" below if needed).
> 2. Apply at https://www.paypal.com/us/business/platforms-marketplaces (or the regional equivalent for non-US applicants).
> 3. Once approved, implement the Partner Referrals migration described in the plan file.
> 4. Optionally, drop the PayPal `BN code` (`PayPal-Partner-Attribution-Id`) into `.env` for revenue attribution.
>
> Plan to apply once Argo Books has its first ~50 paying merchants or ~$10k/month projected PayPal volume. Pre-revenue applications typically get deferred. Until then, the portal runs on Stripe + Square only.

When re-enabled, PayPal's processing fees are:

- **Standard Rate:** 2.9% + \$0.30 CAD per transaction
- **PayPal Account Payments:** Same rate
- **International:** 4.4% + fixed fee

### Square

- **Online Payments:** 2.9% + \$0.30 CAD per transaction
- **Card on File:** Same rate
- **International:** Additional 1.5%

---

## Affiliate Program Settings

The affiliate program's terms are set in `.env`. Every one is optional; leave it out to use the default.

| Variable | Default | What it sets |
|---|---|---|
| `AFFILIATE_COMMISSION_RATE` | `0.5` | Commission as a fraction of each payment (`0.5` is 50%). A value outside 0 to 1 falls back to the default. |
| `AFFILIATE_COMMISSION_MONTHS` | `12` | Months of each referred subscription that earn commission. |
| `AFFILIATE_HOLD_DAYS` | `30` | Days a commission is held after each payment before it can be paid out. |
| `AFFILIATE_ATTRIBUTION_DAYS` | `100` | Days after a click during which a purchase is still credited to the affiliate. |
| `AFFILIATE_FREE_PREMIUM_MONTHS` | `12` | Months of free Premium an affiliate gets on approval. The key is made once per affiliate and sent in the approval email. `0` turns it off. |
| `AFFILIATE_CUSTOMER_TRIAL_DAYS` | `30` | Free days a first-time customer gets when they subscribe through an approved affiliate's link, given as a Stripe free trial. `0` turns it off. The affiliate's commission months start from the customer's first payment, so the trial never shortens them. |

The rate and months are copied onto an affiliate's row when they apply, so changing them affects new affiliates only. Existing affiliates keep the terms they joined on; change one affiliate's terms by editing `commission_rate` or `commission_window_months` on their row in HeidiSQL. The public affiliate page, the terms page, the dashboard and the outreach emails all read these values, so nothing else needs editing.

### Paying affiliates and accountants

Affiliates and accountants choose PayPal or Wise in their dashboard, and the creator application asks too. PayPal pays in CAD to an email address. Wise pays in the currency they pick: by email for most currencies, and to saved details for LKR (bank account), UAH (IBAN) and GHS (mobile wallet), which Wise cannot pay by email. Saved details are encrypted with `portal_encrypt()` in `affiliates.payout_details`, and only the last four characters show anywhere after saving. The currency list and the reasons behind it are in `read-me/sources/wise-payouts/_manifest.md`.

To pay, open Admin > Affiliates > Payouts. It lists everyone owed money now, with Wise payees and PayPal payees in separate tables.

1. For a Wise payee, start a transfer in Wise from CAD to their currency and enter the amount owed as what you send, so Wise's fee comes out of it.
2. For an email payee, choose Pay by email on wise.com. Wise asks them for their bank details, and they have 10 days to collect it.
3. For a bank or wallet payee, press Show the details on their page and add them as a recipient in Wise.
4. Record the payout on their page with the Wise transfer number as the reference.

The site never calls Wise's API; every payout is sent by hand.

---

## Environment Modes

### Sandbox Mode (Testing)

```
APP_ENV=sandbox
```

- Uses test API keys
- No real money processed
- Use test cards/accounts
- Perfect for development and testing

### Production Mode (Live)

```
APP_ENV=production
```

- Uses live API keys
- Real money processed
- Real cards charged
- Only use when ready to go live

**To switch:** Change `APP_ENV` in `.env` file and restart PHP.

---

## Key Rotation

### When to Rotate Keys

- **Regular schedule:** Every 90 days (recommended)
- **After breach:** Immediately if compromised
- **Staff changes:** When developers leave

### How to Rotate

**Stripe:**

1. Dashboard → Developers → API keys
2. Find "Secret key" row
3. Click the **"..."** (three dots) next to the secret key
4. Click **"Roll key"**
5. Copy the new secret key immediately (shown only once)
6. Update `STRIPE_LIVE_SECRET_KEY` in .env

**PayPal:**

1. Dashboard → Apps & Credentials → Your App → Generate new secret
2. Update `PAYPAL_LIVE_CLIENT_SECRET` in .env

**Square:**

1. Dashboard → Your App → Credentials → Replace (access token)
2. Update `SQUARE_LIVE_ACCESS_TOKEN` in .env

**After rotation:** Always ensure the website sever has the latest .env

---

## Admin Scripts

Contact Evan Di Placido to obtain these scripts.

### create_admin.php
Creates admin users

- Place in `/admin` directory
- Visit: `www.argorobots.com/admin/create_admin.php`

### reset_admin_password.php
Resets admin passwords

- Place in `/admin` directory
- Visit: `www.argorobots.com/reset_admin.php`

### create_community_admin.php
Creates admin users for the community system

- Place in `/community/users` directory
- Visit: `www.argorobots.com/community/users/create_community_admin.php`

**Important:** Delete all admin creation scripts immediately after use for security.
