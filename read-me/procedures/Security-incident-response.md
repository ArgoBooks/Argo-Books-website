# Security Incident Response

What to do when customer or merchant data may have been seen, changed or taken by someone who should not have it. This covers the website, its database, the server's `.env` and the Shopify app.

## What counts as an incident

- Someone signs in to the admin, cPanel, GitHub, Stripe, Shopify Partners or the hosting account who should not have.
- A secret from `.env` shows up anywhere outside the server: a commit, a screenshot, a support message, a paste site.
- The database, a backup or an export is copied somewhere it should not be.
- The site serves data to the wrong person, for example one store's numbers inside another store.
- Shopify, Stripe, the host or a security researcher tells you something is wrong.

When in doubt, treat it as an incident. Starting the steps below costs little and stopping them early costs nothing.

## 1. Contain, within the hour

1. Change the password of whichever account was involved, and check that its two-factor sign-in is still yours.
2. Rotate every secret that could have been exposed, following [Key Rotation](../Admin-guide.md#key-rotation) for Stripe, PayPal and Square. For the Shopify apps, rotate the client secret in the Dev Dashboard (app, Settings, Client secret, Rotate) and put the new value in `SHOPIFY_API_SECRET`. For the database, change the password in cPanel, MySQL Databases, and put it in `DB_PASSWORD`.
3. If `PORTAL_ENCRYPTION_KEY` may be exposed, treat every encrypted value as exposed too: the Shopify stores' access tokens and the portal payment connections. Contact Shopify Partner Support to have the app's tokens revoked, and ask each portal merchant to reconnect their payment provider.
4. Upload the updated `.env` to each server.
5. If the site itself is serving data it should not, take the affected page or endpoint offline until it is fixed.

## 2. Work out what happened

1. Write down the time you found it and everything you know so far, in a private note that you keep adding to.
2. Check what was reached. The admin pages, `cron_runs`, the cPanel access logs (cPanel, Metrics, Raw Access) and `shopify_data_access_log` show who read what and when.
3. List the people affected: customers, portal merchants, and Shopify stores by domain. For each, note which data: names, emails, addresses, order totals, payment connections.
4. Take a manual database backup before changing any data, as in [Database backups](Database-backups.md), so the state at the time is kept.

## 3. Tell the people who need to know

- **Shopify stores:** if a store's data was involved, email the store owner and tell Shopify Partner Support without delay. Say what happened, what data, and what you have done.
- **Customers and portal merchants:** email each person whose data was involved, in plain words, with what they should do, such as watching for odd emails.
- **The Office of the Privacy Commissioner of Canada:** report the breach when it poses a real risk of significant harm to anyone, as PIPEDA requires, and tell those people as soon as you can.
- **Stripe, Square, PayPal:** tell them if their keys or their customers' payment details were involved.

## 4. Fix the cause and record it

1. Fix what let it happen, and deploy the fix.
2. Check the next few days of logs for any sign it is still happening.
3. Keep the written record of every breach, including small ones that needed no report, for at least 24 months, as PIPEDA requires.
