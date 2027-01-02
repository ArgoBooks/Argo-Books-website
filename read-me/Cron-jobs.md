# Cron Jobs

All cron scripts live in `/cron/` and must be run via CLI only. Each script writes daily logs to `/cron/logs/`.

## Run history retention

`cron_runs` is pruned by `cron_runs_prune()` in `cron/lib/run_tracker.php`, called from `cron_run_finish()` on roughly one run in five hundred. Retention is 90 days, well beyond the 30 day maximum the admin page displays.

It lives in the tracker rather than in any single cron because that file is what writes the rows, so every cron contributes to the cleanup regardless of which one happens to fire.

Two rows are never deleted, whatever their age:

- The newest run of each cron. Without that, a cron that has not fired in months would disappear from `/admin/crons/` and read as "never run", which is the one question that page exists to answer.
- Anything still marked `running`, since that is a stuck run worth seeing.

The table had no cleanup at all before this. A cron on a one minute schedule adds around 525,000 rows a year on its own, and two of them are on that schedule.

## Log file retention

`cron_logs_prune()`, in the same file and on the same one in five hundred sampling, deletes `.log` files in `/cron/logs/` and `/logs/` older than 30 days. The logs hold email addresses, usernames of deleted accounts and webhook payloads, and nothing reads one after the day it covers. Every writer starts a new file each day, including the invoice and purchase order email logs in `/logs/`, so a file stops changing once its day is over. Lock files and `indexnow_last_submit` do not end in `.log`, so they are never touched.

---

## 1. Account Purge

**Script:** `cron/account_purge.php` **Schedule:** Daily at 4:00 AM

```bash
0 4 * * * /usr/bin/php /home/argorobots/public_html/cron/account_purge.php
```

### What It Does

1. Finds user accounts whose 30-day deletion grace period has expired (users schedule deletion from their profile; logging back in cancels the request)
2. Tells Stripe to stop renewing the account's Premium subscription (one with an unpaid renewal is cancelled outright). If Stripe can't be reached, the account is kept and the next run tries again
3. Deletes the user record (foreign key cascades handle related community data)
4. Logs each deletion or failure

### Manual Execution

```bash
php /home/argorobots/public_html/cron/account_purge.php
```

### Logs

`/cron/logs/account_purge_YYYY-MM-DD.log`

---

## 2. Outreach Pipeline

**Script:** `cron/outreach_pipeline.php` **Schedule:** Daily at 8:00 AM

```bash
0 8 * * * /usr/bin/php /home/argorobots/public_html/cron/outreach_pipeline.php
```

### What It Does

It works through the leads already on the admin Outreach page. It does not find leads: they are added there by hand or by CSV.

1. Generates AI email drafts for leads that don't have one
2. Auto-approves drafts (configurable)
3. Sends approved emails up to the daily limit
4. Stops follow-ups for leads who replied, unsubscribed or bounced
5. Drafts and sends the follow-ups that are due

### Environment Variables

| Variable | Default | Description |
|---|---|---|
| `GEMINI_API_KEY` | (required) | Required for AI draft generation |
| `OUTREACH_DAILY_SEND_LIMIT` | 10 | Max first-touch emails sent per day |
| `OUTREACH_DAILY_FOLLOWUP_LIMIT` | 30 | Max follow-up emails sent per day (separate cap, oldest-due first) |

The Auto-send vs Review-before-send mode is controlled at runtime via the **Settings tab** in the admin (writes to `outreach_pipeline_state.auto_send_mode`); no env var is needed.

### CLI Flags

```bash
php outreach_pipeline.php                  # Run full pipeline
php outreach_pipeline.php --draft-only     # Only generate AI drafts
php outreach_pipeline.php --send-only      # Only send approved emails
php outreach_pipeline.php --dry-run        # Log what would happen without doing it
```

### Logs

`/cron/logs/outreach_pipeline_YYYY-MM-DD.log`

A lock file (`/cron/logs/outreach_pipeline.lock`) prevents overlapping runs.

---

## 3. Outreach Reply Checker

**Script:** `cron/reply_checker.php` **Schedule:** Hourly

```bash
0 * * * * /usr/bin/php /home/argorobots/public_html/cron/reply_checker.php
```

### What It Does

1. Connects to the contact mailbox via IMAP
2. Fetches emails received in the last 7 days
3. Skips auto-responders (out-of-office, auto-reply headers)
4. Matches sender addresses against outreach leads in `contacted` status
5. Auto-promotes matched leads to `replied` status (only if the email arrived after `sent_at`)
6. Logs a `reply_received` activity entry for each match

Admins can then manually classify replied leads as `interested` or `not_interested` in the outreach dashboard.

### Requirements

- PHP `imap` extension must be enabled. In cPanel: **Select PHP Version → Extensions → check `imap`**
- Mailbox credentials configured in `.env` (see below)

### Environment Variables

| Variable | Default | Description |
|---|---|---|
| `IMAP_HOST` | (required) | e.g. `mail.argorobots.com` |
| `IMAP_PORT` | 993 | IMAP SSL port |
| `IMAP_USERNAME` | (required) | Full email address (e.g. `contact@argorobots.com`) |
| `IMAP_PASSWORD` | (required) | Mailbox password or app password |
| `IMAP_MAILBOX` | INBOX | Folder to check |

### Manual Execution

```bash
php /home/argorobots/public_html/cron/reply_checker.php
```

### Logs

`/cron/logs/reply_checker_YYYY-MM-DD.log`

A lock file (`/cron/logs/reply_checker.lock`) prevents overlapping runs.

### Limitations

- Replies sent from a different address than the lead's email won't be detected
- Relies on the contact mailbox being the reply-to for outreach emails (it is, per `send_outreach_lead()`)

---

## 4. Refund Cooling-Off Promoter

**Script:** `cron/refund_cooling_off_promoter.php` **Schedule:** Every 1 minute

```bash
* * * * * /usr/bin/php /home/argorobots/public_html/cron/refund_cooling_off_promoter.php
```

### What It Does

Promotes refund requests from `cooling_off` to `processing` once their cooling-off timer has elapsed. Without this cron, refunds flagged for soft review would sit in `cooling_off` forever.

---

## 5. Refund Stale Processing Reconcile

**Script:** `cron/refund_stale_processing_reconcile.php` **Schedule:** Every 5 minutes

```bash
*/5 * * * * /usr/bin/php /home/argorobots/public_html/cron/refund_stale_processing_reconcile.php
```

### What It Does

Queries Stripe and Razorpay for refund requests stuck in `processing` for more than 30 minutes and updates their state based on the provider's response. Catches refunds where the provider succeeded but our callback never fired. A refund it finds succeeded is also written to the portal payment records, so it still syncs to the desktop app. Razorpay refunds are checked only for businesses in the cron's own environment, because a test-mode Razorpay connection does not work from the live site.

---

## 6. Refund Stale Request Cleanup

**Script:** `cron/refund_stale_request_cleanup.php` **Schedule:** Hourly

```bash
0 * * * * /usr/bin/php /home/argorobots/public_html/cron/refund_stale_request_cleanup.php
```

### What It Does

1. Cancels refund requests stuck in `pending_code` for more than 1 hour (user never typed the verification code).
2. Vacuums old entries out of the refund idempotency cache.

---

## 7. Refund Velocity Baseline Recompute

**Script:** `cron/refund_velocity_baseline_recompute.php` **Schedule:** Nightly at 2:00 AM

```bash
0 2 * * * /usr/bin/php /home/argorobots/public_html/cron/refund_velocity_baseline_recompute.php
```

### What It Does

Refreshes `refund_velocity_baselines` per company so the established-account hard-block tier (≥ 50% of trailing 30-day revenue) has accurate inputs. If baselines drift out of date, the refund safety check fires too often or not enough. See the [Hard-Block Response Procedure](procedures/Refund-block-response-procedure.md) for symptoms.

---

## 8. Marketing Broadcast Sender

**Script:** `cron/marketing_broadcast.php` **Schedule:** Every 5 minutes

```bash
*/5 * * * * /usr/bin/php /home/argorobots/public_html/cron/marketing_broadcast.php
```

### What It Does

Drains queued broadcasts composed in the admin **Marketing** page (`marketing_broadcasts` / `marketing_broadcast_recipients`). Each run:

1. Picks broadcasts in `queued` or `sending` status, oldest first, and marks them `sending`.
2. Sends up to 100 emails per run total (the per-run cap keeps each run under Resend's rate limit and the time budget). A broadcast larger than the cap finishes over multiple runs.
3. Re-checks every recipient against the send-time gate (`should_send_marketing_email`), so anyone who unsubscribed between queue time and send time is marked `skipped`, not emailed.
4. Appends the one-click unsubscribe footer (subscriber token for the `newsletter` audience, the redeemed key's token for `stacksocial`, community-user token for community contexts).
5. Marks the broadcast `sent` once no `pending` recipients remain.

Audience is one of: `newsletter` (no-account opt-in subscribers in `marketing_subscribers`), `stacksocial` (StackSocial buyers who gave an email when redeeming, from `premium_subscription_keys`; `stacksocial_active` and `stacksocial_inactive` split them by whether their app uploaded telemetry in the last 14 days, decided when the broadcast is queued), or a community context (`product_updates`, `tips_onboarding`, `promotions`) that maps to a `community_users.email_pref_*` column.

### Manual Execution

```bash
php /home/argorobots/public_html/cron/marketing_broadcast.php
```

### Logs

A lock file (`/cron/logs/marketing_broadcast.lock`) prevents overlapping runs.

---

## 9. IndexNow Submit

**Script:** `cron/indexnow_submit.php` **Schedule:** Daily at 5:00 AM

```bash
0 5 * * * /usr/bin/php /home/argorobots/public_html/cron/indexnow_submit.php
```

### What It Does

Pings IndexNow with the pages whose source files changed since the last successful run, so freshly deployed or edited pages get recrawled quickly without manual submission. IndexNow notifies Bing, Yandex, DuckDuckGo, Seznam, and Naver in one call.

1. Builds the full URL list from `sitemap_build_urls()` in `sitemap_urls.php` (the same source the XML sitemap uses, so new pages are picked up automatically).
2. Selects URLs whose source file modification time is newer than the stored watermark (`/cron/logs/indexnow_last_submit`). On the server, file mtime reflects the last deploy that touched the file.
3. POSTs them to `https://api.indexnow.org/indexnow` via the helper in `indexnow.php`.
4. Advances the watermark only on full success, so a transient failure retries the same URLs next run.

The first run has no watermark, so it submits every URL once as a bootstrap. Run with `--baseline` first if you would rather start clean and only announce future changes.

Google does NOT participate in IndexNow, so this cron does nothing for Google. Keep using Search Console for Google.

### Setup (one time)

1. The ownership key file `77469e7877e34a30ab5fab27e275650e.txt` lives at the site root and deploys with the rest of the repo. Confirm it is reachable at `https://argorobots.com/77469e7877e34a30ab5fab27e275650e.txt` after the first deploy.
2. Add the crontab line above on the server.

The key can be rotated by generating a new one in Bing Webmaster Tools, replacing the root `.txt` file, and setting `INDEXNOW_KEY` in `.env`.

### CLI Flags

```bash
php indexnow_submit.php             # Submit URLs changed since last run
php indexnow_submit.php --all       # Force-submit every URL
php indexnow_submit.php --baseline  # Record the watermark without submitting
php indexnow_submit.php --dry-run   # Log what would be submitted; send nothing
```

### Logs

`/cron/logs/indexnow_submit_YYYY-MM-DD.log`

A lock file (`/cron/logs/indexnow_submit.lock`) prevents overlapping runs.

---

## 10. Portal Invoice Reminders

**Script:** `cron/portal_invoice_reminders.php` **Schedule:** Daily at 9:00 AM

```bash
0 9 * * * /usr/bin/php /home/argorobots/public_html/cron/portal_invoice_reminders.php
```

### What It Does

Emails a merchant's customers when a portal invoice goes unpaid, so chasing payment keeps happening while Argo Books is closed.

1. Selects overdue invoices belonging to companies with `portal_companies.reminders_enabled = 1`, skipping any company that is inactive or locked.
2. Works out which reminder stage is due: 3, 7 or 14 days past the due date. The highest eligible stage wins, so a run that was missed for a week sends one reminder rather than three.
3. Claims the stage by inserting into `portal_invoice_reminders` before sending. `UNIQUE (portal_invoice_id, stage)` means a duplicate insert fails, which is the entire defence against sending the same reminder twice.
4. Re-reads the invoice immediately before sending and skips it if it was paid or cancelled in the meantime, or if the customer sits in `email_suppressions` under the `portal` or `all_marketing` context.
5. Sends a white-label reminder from the merchant's name via `send_invoice_reminder()`, with a reply-to pointing at the merchant when their owner email is verified.

Stops permanently once an invoice is paid, cancelled, or has been chased three times.

### Behaviour Worth Knowing

- **Enabling never releases a backlog.** `portal_companies.reminders_enabled_at` is re-stamped on every off-to-on transition, and only invoices whose due date falls after it are ever chased. A merchant switching this on for the first time will not blast months of old overdue invoices at their customers.
- **Environment is filtered.** Sandbox and production share a database, so the run only ever touches invoices matching `current_environment()`. Without that filter a sandbox test invoice would email a real customer.
- **A failed send is never retried.** The next stage still fires on schedule, so a transient SMTP failure costs one touch. Retrying is how you end up sending four reminders.
- **Caps.** 200 reminders per run across all companies, 50 per company. Anything deferred is picked up first on the next run, since selection is ordered by due date.
- **Invoices more than 45 days overdue are ignored**, so a long outage cannot fire a "final reminder" at something from months ago.

### CLI Flags

```bash
php portal_invoice_reminders.php            # Normal run
php portal_invoice_reminders.php --dry-run  # Log what would be sent; send nothing, write no rows
```

### Logs

`/cron/logs/portal_invoice_reminders_YYYY-MM-DD.log`

A lock file (`/cron/logs/portal_invoice_reminders.lock`) prevents overlapping runs.

---

## 11. Payroll Rate Reminder

**Script:** `cron/payroll_rate_reminder.php`  
**Frequency:** daily

```
0 8 * * * /usr/bin/php /home/argorobots/public_html/cron/payroll_rate_reminder.php
```

### What It Does

Emails a reminder that CRA is about to publish new payroll deduction tables, and a separate one for the US payroll rates. CRA changes them twice a year, effective 1 January and 1 July, and Argo Books ships no tax numbers in the app, so a new rate file has to be prepared and uploaded before each changeover.

Runs daily. The coming-edition emails go out only in the two windows: the 10th to the 20th of December, which warns about the January edition, and the same days in June for July's. The US edition in force is checked every month (below).

### Behaviour Worth Knowing

Sends **once per window**, not once per day. It checks `cron_runs` for a run in the last 30 days that recorded a send naming the same edition, counting a run that ended in error after that email went out, so a daily schedule produces one email rather than eleven and a failure in another step does not send it again.

**Cannot be disabled.** There is no notification preference for it. The whole point is that it arrives in a month when payroll is not on anyone's mind, and missing a changeover means every pay run calculated afterwards uses the wrong rates.

December warns about `YYYY+1-01`, June about `YYYY-07`.

The US email runs in the same windows and reads `resources/downloads/payroll/us/{edition}.json.gz`. It names the file as missing, a file that says it is another edition, federal figures or deduction limits for another year, the states the file lacks (all 50 states and DC are expected), and the states and local files still carried forward from the previous half-year. It stops once the file is complete with nothing carried forward. Its dedupe key is `Sent {stage} reminder for US {edition}`. Metrics: `us_file_present`, `us_states_missing`, `us_email_sent`, `us_already_sent`.

A state carried into an edition can publish its new rules after the changeover, so the US edition in force is also read every day, in every month. From the 10th, while it has any of the problems above, it sends one email a month naming them. Its dedupe key is `Sent monthly reminder for US {edition} in {YYYY-MM}`, so the month in it allows one email a month. Metrics: `us_states_carried` and `us_local_carried` (the carried-forward states and local files in the edition in force), `us_live_email_sent`, `us_live_already_sent`.

The same cron checks the sales tax rules in `resources/downloads/sales-tax/` every day, in every month. From the 10th it emails once a month when `index.json` names a country with no `{CC}.json.gz`, when a file will not open, or when a country's `reviewBy` date is past or within 30 days. A missing folder or index is not a problem, and sends nothing. The fix is `dotnet run --project tools/ArgoBooks.SalesTaxRules -- build all --website ...`, since only `build all` writes `index.json`, then uploading the changed `{CC}.json.gz` files and `index.json`. Its dedupe key is `Sent sales tax reminder for {YYYY-MM}`, and like the payroll keys it also counts runs that ended in error, so a later payroll failure does not resend it. A failure in this check is recorded (`st_failed`) and the payroll emails still run. Metrics: `st_files`, `st_review_due`, `st_missing`, `st_failed`, `st_email_sent`, `st_already_sent`.

### Logs

No daily log file. Activity is visible on `/admin/crons/`, and failures go to `error_log`.

Full instructions for actually doing the update are in `docs/PayrollRateUpdates.md` (Canada) and `docs/UsPayrollRateUpdates.md` (US) and `docs/SalesTaxRuleUpdates.md` (sales tax) in the desktop repository.

---

## 12. API Webhook Delivery

**Script:** `cron/api_webhook_delivery.php` **Schedule:** Every minute

```bash
* * * * * /usr/bin/php /home/argorobots/public_html/cron/api_webhook_delivery.php
```

### What It Does

Delivers Argo Books public API events to the webhook endpoints developers have registered.

Events fire when a merchant acts on data a developer pushed: `<object>.imported`, `<object>.rejected`, `import_batch.completed`, `import_batch.reverted`. There is deliberately no `<object>.created` event, since the developer who created it already knows.

1. Claims up to 200 due deliveries, oldest first
2. POSTs each one with an `Argo-Signature: t=<unix>,v1=<hmac-sha256>` header
3. Treats 2xx as success, everything else as retryable
4. Backs off across six attempts spanning about 15 hours
5. Auto-disables an endpoint whose last 20 deliveries all failed
6. Prunes `api_events` rows older than 90 days

### Why It Is a Cron

Delivery is not inline with the request that creates the event, because a developer's slow or hanging server would otherwise become a merchant's slow import. The cost is up to a minute of latency, which is nothing next to a queue whose next step is a person opening an app.

### Behaviour Worth Knowing

Takes a `flock` on `cron/logs/api_webhook_delivery.lock`. Overlapping runs would double-POST the same delivery, so a run that cannot get the lock records an `ok` result saying it skipped, rather than exiting silently and looking like a missed cron.

A 410 is retried like any other failure. Guessing "this endpoint is gone" from a status code would drop events during a bad deploy on the developer's side; the attempt limit catches a genuinely dead URL soon enough.

Redirects are never followed. The signature is for the URL the merchant approved.

The destination is re-checked against the private-address rules immediately before every POST, not just when the endpoint was registered. Checking only at registration would leave DNS rebinding open: a name that resolved publicly then can resolve to an internal address by delivery time. A destination that fails the re-check is counted under "Refused, destination not public".

**This is the one cron that does not filter on `environment`,** and it is on purpose. Only production runs crons, so filtering would queue sandbox webhooks and never deliver them. The trade is that its metrics count both environments together.

Supports `--dry-run`, which resolves everything and logs what would be sent without sending it.

### Logs

No daily log file. Metrics are on `/admin/crons/`, and failures go to `error_log`.

---

## 13. Argo Books Books Sync

**Script:** `cron/argo_books_sync.php` **Schedule:** Daily at 4:25 AM

```bash
25 4 * * * /usr/bin/php /home/argorobots/public_html/cron/argo_books_sync.php
```

### What It Does

Pushes this business's own trading history into a company inside Argo Books, through the public API at `/v1`. It is the company's real bookkeeping, not a demo.

1. Creates the two categories everything else hangs off: subscription income, affiliate commissions
2. Creates one customer per paying email address, not one per subscription, so a renewing customer stays a single person with several payments
3. Creates a supplier for each affiliate that has actually been paid
4. Sends completed and refunded subscription payments as revenue, referencing the customer and category
5. Sends affiliate payouts as expenses, referencing the supplier and category
6. Sends a refund against the revenue for each payment whose status is `refunded`

Nothing reaches the books unattended. The API is an ingest queue: objects arrive as proposals and someone accepts them inside the app.

### How Repeat Runs Stay Honest

Every write carries an `Idempotency-Key` derived from the source row, so the API refuses a duplicate even if the script runs twice in the same minute.

`argo_books_sync_map` records the object id the API returned for each source row alongside a hash of what was sent. A row whose payload has not changed is skipped without a request, and one that has changed is updated in place rather than posted again as a second object. Most days almost everything is skipped, so a large "Skipped, unchanged" count beside small created counts is the healthy shape.

### Discarding Something in the App

The review step inside Argo Books offers three answers, not two: import, discard, or cancel. Cancel leaves everything queued for next time. Discard marks the objects rejected on the server and tells the apps that sent them.

Each run starts by asking the API which objects have been rejected and marking those rows in the map, before any other work. That step is what makes discard safe. The map otherwise records only "sent", so a discarded row would still match its hash on the next run, be skipped as unchanged, and silently stay missing from the books for good.

A rejected row is never sent again and never re-offered. Reversing that decision means deleting its map row by hand, which is deliberate: the whole point is that a refusal sticks.

### Environment Variables

| Variable | Purpose |
|---|---|
| `ARGO_BOOKS_API_KEY` | The API key minted in the app under Settings, Integrations. Environment-scoped, so a production key only works against production. |

### CLI Flags

| Flag | Effect |
|---|---|
| `--dry-run` | Resolves and hashes everything, logs what would be sent, sends nothing |
| `--since=YYYY-MM-DD` | Only considers source rows dated on or after this |
| `--limit=N` | Stops after N writes, for a cautious first run |

### Manual Execution

```bash
php /home/argorobots/public_html/cron/argo_books_sync.php --dry-run
php /home/argorobots/public_html/cron/argo_books_sync.php --limit=25
```

### Known Gaps

Payment processor fees are not stored per payment, so `fee_amount` is left at zero and the margin picture is incomplete.

StackSocial income never appears. Free key redemptions create a subscription with no payment row, and the money arrives as Tipalti payouts that do not touch this database. Those are manual entries.

There is no `refunded_at` column; a payment row simply flips to `refunded`. Refunds are therefore dated to the original sale rather than to when the money went back.

### Logs

Daily file at `cron/logs/argo_books_sync-YYYY-MM-DD.log`, plus metrics on `/admin/crons/` and failures in `error_log`.

---

## 14. API Retention

**Script:** `cron/api_retention.php` **Schedule:** Daily at 4:30 AM

```bash
30 4 * * * /usr/bin/php /home/argorobots/public_html/cron/api_retention.php
```

### What It Does

Deletes Argo Books public API objects that will never be used again, 30 days after they stopped mattering:

1. Objects a developer deleted, counted from when they were deleted
2. Objects the merchant rejected in the app, counted from when they were rejected
3. The line items of any expense or revenue deleted in steps 1 and 2
4. Invoice email keys in `portal_email_sends` older than 30 days. Each key stops a phone's invoice or reminder being emailed twice when the desktop retries it, and after 30 days no retry is coming.
5. Phone pairing codes in `mobile_sync_pairings` that have expired. A code works for 10 minutes and carries the company's name, so it is not kept once it can no longer be used. Creating a new code also clears expired ones, but that only happens when someone pairs, so this step makes sure none is left for more than a day.
6. Phone items in `mobile_sync_queue` sent more than 90 days ago, once no phone is paired with their company. While a phone stays paired, an item waits until the computer adds it, however long that takes.
7. The copy of the books in `mobile_sync_snapshots` and the receiving file in `mobile_sync_receivers` of a company with no phone, nothing waiting and no pairing code in use, once neither has changed for 7 days. Unpairing the last phone, or the computer adding the last waiting item once no phone is paired, already deletes them; this step catches the ones left by a pairing that was never finished, or made up by a script.

### Behaviour Worth Knowing

Imported objects are never deleted. The app looks them up again later: a new sale can name a customer that was imported months ago, and a refund names the sale it reverses. Deleting them would break those references.

An object that anything else still points at is kept too, even if it is deleted or rejected. The list of references is read from the resource definitions in `api/v1/lib/definitions.php`, so a new reference field is covered without changing this script.

Objects that point at others are processed first, refunds before revenue and revenue before customers, so a dead customer whose only reference was a dead sale goes in the same run instead of the next one.

What stops the API filling the server is the daily create limit (`RL_API_V1_CREATES_PER_DAY_*`), not this cron. The cron only keeps dead rows from piling up over time.

Like API Webhook Delivery, it does not filter on `environment`. Only production runs crons, so filtering would leave dead sandbox rows in place forever. Steps 6 and 7 run once for each environment, so a sandbox company's rows are judged only by sandbox phones and items.

The phone sync endpoints have their own caps on what one address can store: 20 new copies of the books a day (`RL_SYNC_SNAPSHOT_NEW_*`), 1,000 pushed items a day (`RL_SYNC_PUSH_DAILY_*`) and 500 items waiting per company. This cron only removes what is left behind.

### Logs

No daily log file. Metrics are on `/admin/crons/`, and failures go to `error_log`.

## 15. Purge Import Files

**Script:** `cron/purge_import_files.php` **Schedule:** Hourly

```bash
0 * * * * /usr/bin/php /home/argorobots/public_html/cron/purge_import_files.php
```

### What It Does

Deletes the diagnostic files people send after an import fails, once each one passes its retention window of seven days. The file is removed from `storage/import-diagnostics/` and its row is marked so the admin page stops offering it. The row itself stays, because it is the only record that a file existed and who took it.

It also sweeps orphans: a file on disk with no row in `import_diagnostic_files`. That can only happen if an upload died between writing the file and inserting its row, which the upload endpoint already tries to clean up after itself. Anything other than zero orphans is worth looking at.

### Behaviour Worth Knowing

This cron is the thing that keeps a promise made to customers, not a tidying job. The Import Files page tells you every file deletes itself whether or not you looked at it, and the privacy policy says the same. If this stops running, files that people were told would be deleted are not deleted, so the failure paths report through `cron_runs` rather than exiting quietly.

It does not filter on `environment`. An expired sandbox file is as real on disk as a production one, and only production runs crons anyway.

The retention window lives in two places that have to agree: `IMPORT_DIAGNOSTIC_RETENTION_DAYS` in `api/import-diagnostic/upload.php`, which stamps `expires_at` when a file arrives, and `$retentionDays` in `admin/import-files/index.php`, which is only what the page tells you. The cron reads `expires_at` and so follows the first of those.

Hourly rather than daily because the window is short. A file deleted up to a day late has spent a seventh of its whole retention period past the point it should have been gone.

### Metrics

`still_held` is the one to watch. It is how many customer files are on the server right now, and it should fall back to zero on its own. A number that keeps climbing means files are arriving faster than anyone is dealing with them.

### Logs

No daily log file. Metrics are on `/admin/crons/`, and failures go to `error_log`.

---

## 16. Marketing Agent Watch

**Script:** `cron/agent_watch.php` **Schedule:** Daily at 9:30 AM

```bash
30 9 * * * /usr/bin/php /home/argorobots/public_html/cron/agent_watch.php
```

### What It Does

The marketing agent runs outside the site, on a schedule in Anthropic's cloud, and emails its own update when a run finishes. A run that never starts sends nothing, so a stopped agent would look the same as a quiet one. This cron is the check from the site's side.

1. Does nothing while the agent is switched off on the admin Agent page.
2. Looks up when the agent last finished a run. If runs have started but none has ever finished, it uses the first start instead.
3. Emails the admin if that was more than 36 hours ago.
4. Warns once per stoppage. The next warning needs a finished run in between.

It records how long since the last run and how many posts and emails are waiting for approval, so both can be read on the admin Crons page. See `read-me/Marketing-agent.md` for the agent itself.

---

## 17. CCA Rate Reminder

**Script:** `cron/cca_rate_reminder.php`
**Frequency:** daily

```
5 8 * * * /usr/bin/php /home/argorobots/public_html/cron/cca_rate_reminder.php
```

### What It Does

Emails a reminder to check CRA's Capital Cost Allowance rates, which the desktop app uses to fill in the class and rate of a Canadian company's assets. The app reads them from `resources/downloads/assets/cca.json`, and only replaces its own copy with a file whose `revision` is higher.

Runs daily but does nothing outside the 10th to the 20th of December and June, the same windows as the Payroll Rate Reminder, so both are done in one sitting. CCA has no fixed changeover dates, since budgets change it when they choose, so this asks for a regular check rather than chasing a deadline.

### Behaviour Worth Knowing

Goes quiet as soon as the server's `cca.json` has a `reviewedOn` date in the current month. When nothing changed, raising `revision` and setting `reviewedOn` is the whole job.

Sends **once per window**: it checks `cron_runs` for a successful send naming the same month in the last 30 days.

### Logs

No daily log file. Activity is visible on `/admin/crons/`, and failures go to `error_log`.

Full instructions are in `docs/AssetRateUpdates.md` in the desktop repository.

---

## 18. Pixel Twin

**Script:** `cron/pixeltwin.php`
**Frequency:** every 5 minutes

```
*/5 * * * * /usr/bin/php /home/argorobots/public_html/cron/pixeltwin.php
```

### What It Does

Keeps Pixel Twin orders moving and cleans up after them. The game normally polls its own order, so this covers a player who closed the game.

1. Advances this environment's orders in `drawing` or `animating` that were not polled in the last 60 seconds: collects finished PixelLab jobs, starts queued ones and settles the order. A `failed` order whose other clips are still running is advanced too, so those clips are collected and not paid for twice.
2. Times out stuck jobs. A running job with no PixelLab id that has not changed for 10 minutes, or any running job that has not changed for 30 minutes, counts as one failed attempt: back to the queue while it has attempts left, failed after that. The affected orders are advanced again so a failed drawing gives the try back and a failed clip fails the order.
3. Asks Steam (`QueryTxn`) about this environment's `paying` orders unused for 24 hours. An approved purchase is finalized and a charged one becomes `paid` with three tries. One Steam took nothing for expires. One Steam cannot answer for stays `paying` and is asked again next run; after 7 days without an answer it expires. A website order is asked about in Stripe instead: a paid Checkout Session becomes `paid` with three tries, an expired one expires, and an open one stays `paying` until the same 7 days run out.
4. Asks Stripe about this environment's photo pet gifts still `open` five minutes after their checkout opened, at most 50 a run, oldest first. A paid one gets its code and its email to the buyer, and an expired one expires. A gift still `open` 25 hours after its checkout opened is expired without asking, since Stripe closes the page after 24 hours; the webhook still records a payment made before then. A paid gift whose email failed in the last 2 days is sent again.
5. Expires `checked` orders unused for 24 hours, in every environment, and `paying` sandbox orders when run in production, since no money moves in the sandbox.
6. Deletes the photo of any of this environment's orders unused for 24 hours. The order itself stays.
7. Deletes the clip folders under `storage/pixeltwin/` of this environment's `delivered` orders unused for 24 hours and of its `expired` orders.

### Behaviour Worth Knowing

Production and dev share the database but each has its own `storage/pixeltwin/` folder, so photos and folders are deleted only by the cron of their own environment. Only production has this cron entry today; if dev is ever used for Pixel Twin, add the same line for the dev folder, or dev photos stay on its disk. Job time-outs and the expiry of `checked` orders touch only the database and cover every environment. A production `paying` order is only ever settled by the production cron, because only production can ask Steam's live interface about it.

Polling runs before the timeouts, so a job that finished late is collected rather than failed.

Overlap protection: an exclusive lock on `cron/logs/pixeltwin.lock`. A run that cannot take it is recorded in `cron_runs` as skipped.

### Metrics

`jobs_timed_out` is the one to watch: a steady number means PixelLab is dropping work. `advance_failed` counts orders the run could not move along and should stay at zero. `payments_recovered` counts purchases the game never finished that Steam says were charged, now paid. `payments_unconfirmed` counts purchases Steam could not answer for this run; it should stay at zero, and a number that stays there means the Steam key or Steam itself is failing. `gifts_recovered` counts gifts paid at Stripe that the webhook missed; a steady number there means the webhook is not arriving. `gifts_checked` counts the open gift checkouts asked about at Stripe; a run at 50, the cap, means more were waiting and the rest are asked about on later runs.

### Logs

No daily log file. Metrics are on `/admin/crons/`, and failures go to `error_log`.

---

## 20. Mileage Rate Reminder

**Script:** `cron/mileage_rate_reminder.php`
**Frequency:** daily

```
5 8 * * * /usr/bin/php /home/argorobots/public_html/cron/mileage_rate_reminder.php
```

### What It Does

Reads `resources/downloads/mileage/mileage.json`, the rates the desktop app uses to price trips and to pay staff back for driving their own car, and emails the admin when any country's latest period ends within 30 days or has already ended. The email lists each such country with the end date of its latest period. Canada and the United States are read from their own `canada` and `unitedStates` lists, and every other country from `countries`; a country's latest period is the one with the last `to` date, so a country split by fuel type counts once.

After a country's last period ends, the app has no rate for trips there, so the reminder is driven by the dates in the file rather than by a fixed month.

### Behaviour Worth Knowing

Each country is mentioned **once per period end**. Every country in an email is recorded in `owner_reminders_sent` under `mileage:<country>:<end date>`, so the next email goes out only when another country comes due. Adding a later period moves the end date, which is what stops it for good; when a rate has not changed, extending the period's `to` date or adding a period with the same rate does the same.

Sends from production only, because the dev host shares the database. Elsewhere a run records "Not production, nothing sent".

A missing or unreadable `mileage.json` is an error on `/admin/crons/`.

### CLI Flags

```bash
php mileage_rate_reminder.php            # Normal run
php mileage_rate_reminder.php --dry-run  # Work out what would be sent; send nothing, record nothing in owner_reminders_sent
```

### Logs

No daily log file. Activity is visible on `/admin/crons/`, and failures go to `error_log`.

Full instructions are in `docs/MileageRateUpdates.md` in the desktop repository.

---

## 21. Shopify Sync

**Script:** `cron/shopify_sync.php`
**Frequency:** every 15 minutes, on each host

```
*/15 * * * * /usr/bin/php /home/argorobots/public_html/cron/shopify_sync.php
```

The dev site needs its own line with its own folder, the dev subdomain's document root as cPanel > Domains shows it, in place of `public_html`:

```
*/15 * * * * /usr/bin/php /home/argorobots/{dev folder}/cron/shopify_sync.php
```

Both hosts write to the same `cron_runs` table, so each records its runs under its own name: production's runs are the "Shopify sync" card on `/admin/crons/` and the dev site's are the "Shopify sync (dev)" card.

### What It Does

Keeps the Shopify app's data current for each store in this environment that has the app installed (read-me/Shopify-app.md):

1. Reads again, from the Partner API, the plan of each store whose billing cycle ends within the hour, so a renewal moves the end date of its Premium row and a cancelled plan ends it.
2. Reads again, from Shopify, the orders the webhooks queued, so the order index matches Shopify.
3. Finishes a past-order backfill whose `bulk_operations/finish` webhook did not arrive.
4. Starts a backfill when the order index does not reach back far enough: the merchant chose an earlier start date while another backfill ran, Shopify has since approved full order history, or the first backfill failed. A store without full order history is read from the first day Shopify allows, 59 days back in the store's own time zone.
5. Reads the store's Shopify Payments deposits into `shopify_payouts` when they were last read over 14 minutes ago. A store never read before, or whose backfill has finished since, is read back to the first day of its order index; otherwise the last 60 days, and back to any payout still scheduled. A store without Shopify Payments is skipped.
6. Deletes every row of a store uninstalled more than 30 days ago, in case Shopify's `shop/redact` never came.
7. Deletes webhook ids older than 7 days, pairing codes that expired over a day ago and `shopify_data_access_log` rows over a year old.

### Behaviour Worth Knowing

One store failing is logged and counted under "Store errors" and never stops the others. The run is an error only when every store failed, every plan check failed or the run itself failed. Every plan check failing points at `SHOPIFY_PARTNER_TOKEN` or `SHOPIFY_APP_GID`, since the store reads use each store's own token and keep working.

Shopify refuses every token of a store that uninstalled the app. When a token refresh is refused that way, the store is treated as uninstalled, as `app/uninstalled` would have done, so its data is still deleted 30 days later if that webhook was lost. A refusal can also mean this server's own app settings are wrong, so stores are marked uninstalled only when another store's token was renewed in the same run, or, when only one store was refused, when another store's token renews on a test. Otherwise, including when the refused store is the only one installed, no store is marked uninstalled, the run is an error and its note says to check the Shopify settings in `.env`. A store held back this way is deleted when Shopify's `shop/redact` arrives, if it was installed more than 49 hours before that request and holds no tokens. A store whose tokens are gone is counted under "Stores to reopen" and waits for the merchant to open the app again. When Shopify refuses this server's own client id or secret (`invalid_client`), every store keeps its tokens, the stores it stopped are counted under `shop_errors`, and the run is an error whose note says to check `SHOPIFY_API_KEY` and `SHOPIFY_API_SECRET`.

A run starts no new store and no new payout read after 10 minutes. The stores left over are counted under "Stores deferred", and the next run picks them up.

Overlap protection: an exclusive lock on `cron/logs/shopify_sync.lock`. A run that cannot take it is recorded in `cron_runs` as skipped.

### Metrics

`shop_errors` should stay at zero; it also counts plan checks that failed. `plans_rechecked` counts stores whose plan was read again near the end of a billing cycle. Plans are read before anything else in the run; `plans_deferred` counts plan checks left for the next run once the 10 minutes are spent, and should stay at zero. `backfills_failed` counts backfills given up, and `backfill_retries` result files that could not be read this time. `backfills_started` counts backfills the cron started to reach an earlier date. `shops_uninstalled` counts stores found uninstalled through a refused token; a steady number there means `app/uninstalled` webhooks are not arriving. `order_reads_failed` counts queued orders the run could not read. A read that failed because Shopify or the database was busy, or Shopify was out of reach, keeps its place and rests 10 minutes. `order_reads_dropped` counts orders taken off the queue after 5 failed reads for any other reason; such an order comes back only when it changes again in Shopify, so this should stay at zero.

A backfill that failed, or that Shopify refused to start, is started again 6 hours after the read began (`bulk_started_at`), at most 3 times for the same days. A start that fails for a short reason, such as a token that could not be renewed, a network error or a Shopify 503, is not counted and is tried again on the next run. After 3 counted tries the cron leaves the read, and the app asks the merchant to contact support when they open Settings or choose those days again. `backfills_failed` counts only reads that started and then finished failed, so a start Shopify refused is not in it. Choosing an earlier date starts a new read with its own 3 tries. Support can give a store a fresh set of tries from the Shopify page of the admin (read-me/Shopify-app.md).

### Logs

No daily log file. Metrics are on `/admin/crons/`, and failures go to `error_log`.

---

## 22. Onboarding Emails

**Script:** `cron/onboarding_emails.php` **Schedule:** Daily at 10:00 AM

```bash
0 10 * * * /usr/bin/php /home/argorobots/public_html/cron/onboarding_emails.php
```

### What It Does

Sends the setup series to people who typed their address into the optional Email field of the app's Create Company wizard. The app posts it to `api/onboarding/subscribe.php`, which adds a `marketing_subscribers` row with context `onboarding`, source `app` and status `confirmed`. Typing the address there is the consent, so there is no confirmation email.

| Step | Day | Email |
|---|---|---|
| `day0` | 0 | Welcome, and the three quickest ways to get records in: QuickBooks import, a bank statement, receipt scanning |
| `day2` | 2 | Sending the first invoice and taking payment online through the payment portal |
| `day5` | 5 | Payroll for a company in Canada or the US; the dashboard and reports for any other country |
| `day9` | 9 | Sales tax: for a country in `resources/downloads/sales-tax/index.json`, that its rates and due dates are built in; otherwise, adding your own tax codes |
| `day14` | 14 | What Premium adds, read from `config/plans.json` and `config/pricing.php`, and the free 14-day trial |

Days count from `confirmed_at`. Each run sends a person at most one email: the latest step they have reached, if it has not gone out. Each send is logged in `email_marketing_log` as `onboarding_<step>`, which is what stops a step going out twice.

### Behaviour Worth Knowing

- **A missed run passes steps over.** If the cron did not run for a few days, the person gets the step that is due now and the earlier ones are skipped, so nobody receives a welcome a week late. They count under "Steps skipped".
- **The series stops for Premium.** Before sending, the run looks for any row in `premium_subscriptions` with that email in the current environment, active or not. If there is one, it logs `onboarding_stopped` and never looks at that address again.
- **Unsubscribing stops it.** Every email links to `/unsubscribe/marketing.php?s=<token>` and carries a one-click `List-Unsubscribe` header. Only `confirmed` rows are read, and anyone suppressed under `onboarding` or `all_marketing` is left out. A repeat sign-up from the app never changes an existing row, so it cannot undo an unsubscribe.
- **Environment is filtered.** Rows carry the `environment` of the app that signed them up, and the run reads only `current_environment()`.
- **Window.** A subscriber whose sign-up is more than 30 days old is no longer read, so a long outage cannot send a two-week email months late.
- **Cap.** 200 emails per run. Anyone left over is first in line on the next run, since rows are read oldest first.
- **A failed send is not logged**, so the same step is tried again on the next run.
- Emails are written in English whatever the app language; `language` is stored for later.
- Links carry `?source=onboarding-<step>`. `/pricing/` records the visit, and `track_referral.php` adds the source to the referral links admin the first time it arrives.

### CLI Flags

```bash
php onboarding_emails.php            # Normal run
php onboarding_emails.php --dry-run  # Work out what would be sent; send nothing, log nothing to email_marketing_log
```

A dry run is still recorded on `/admin/crons/`, with a summary line beginning `[DRY RUN]` and no sent counts.

### Logs

`/cron/logs/onboarding_emails_YYYY-MM-DD.log`

A lock file (`/cron/logs/onboarding_emails.lock`) prevents overlapping runs.

---

## 23. Year-End Forms Reminder

**Script:** `cron/year_end_forms_reminder.php` **Schedule:** Daily at 8:10 AM

```bash
10 8 * * * /usr/bin/php /home/argorobots/public_html/cron/year_end_forms_reminder.php
```

### What It Does

Once a year, on the first run on or after September 1, emails the admin a checklist of the year-end filing specs to check for that tax year, with the official pages and the desktop app files each one affects:

1. SSA EFW2 and EFW2C, the W-2 and W-2c electronic files: `Efw2Writer.cs` and `Efw2cWriter.cs` in `ArgoBooks.Core/Services/Payroll/Us/Efw2/`.
2. CRA's T4 and T4A XML schema: `T4XmlWriter.cs`, `T4AXmlWriter.cs` and `PayrollXml.cs` in `ArgoBooks.Core/Services/Payroll/`, and the schemas in `ArgoBooks.Tests/Schemas/Cra/`.
3. Revenu Québec's RL-1 guide: `Rl1Service.cs` and `Rl1PdfRenderer.cs`, which produce worksheets rather than a filable RL-1.
4. The IRS 941, 940, 944, W-2 and W-3 revisions: `UsFormFigures.cs`, `W2PdfRenderer.cs` and `W2cPdfRenderer.cs` in `ArgoBooks.Core/Services/Payroll/Us/`.

Every other run does nothing.

### Behaviour Worth Knowing

Sends **once a year**, recorded in `owner_reminders_sent` under `year_end_forms:<year>`. From January to August it is idle. A first run late in the year, for example in December, still sends that year's checklist, since the returns are filed in January.

Sends from production only, because the dev host shares the database.

### CLI Flags

```bash
php year_end_forms_reminder.php            # Normal run
php year_end_forms_reminder.php --dry-run  # Say whether it would send; send nothing, record nothing
```

### Logs

No daily log file. Activity is visible on `/admin/crons/`, and failures go to `error_log`.

---

## 24. Expiry Reminders

**Script:** `cron/expiry_reminders.php` **Schedule:** Daily at 8:15 AM

```bash
15 8 * * * /usr/bin/php /home/argorobots/public_html/cron/expiry_reminders.php
```

### What It Does

Reads `config/expiry_reminders.php`, the certificates, provisioning profiles, domains and memberships that expire, each with its date and one line on what to do. Emails the admin 30 days before each date and again 7 days before, one email per entry.

| Entry | Expires |
|---|---|
| Apple Developer ID Application certificate (Mac app signing; update the `MACOS_CERTIFICATE_*` GitHub secrets after renewing) | 2027-02-01 |
| Apple Distribution certificate (iPhone apps) | 2027-11-28 |
| The four Slow Sunday game iOS provisioning profiles | 2027-11-28 |
| Domain argorobots.com | 2027-04-05 |
| Domain slowsundaygames.com | 2027-12-11 |
| Apple Developer Program membership | not known yet |

### Behaviour Worth Knowing

- **Each reminder goes once.** It is recorded in `owner_reminders_sent` under `expiry:<id>:<date>:<30 or 7>`. After renewing, put the new date in the config file: the date is part of the key, so the new one gets its own two reminders.
- **A missed window is passed over.** If the cron first sees an entry 5 days out, only the 7 day reminder goes. A date already past still gets the 7 day reminder once.
- **No date, no reminder.** An entry with a `null` date is skipped. The run's summary line and the "No date" metric say how many there are.
- Sends from production only, because the dev host shares the database.

### CLI Flags

```bash
php expiry_reminders.php            # Normal run
php expiry_reminders.php --dry-run  # List what would be sent; send nothing, record nothing
```

### Logs

No daily log file. Activity is visible on `/admin/crons/`, and failures go to `error_log`.

---

## 25. Cron Problem Alert

**Script:** `cron/cron_problem_alert.php` **Schedule:** Daily at 11:00 AM

```bash
0 11 * * * /usr/bin/php /home/argorobots/public_html/cron/cron_problem_alert.php
```

### What It Does

Reads `cron_runs` for every cron in `config/crons.php`, the same list the admin Crons page shows, and emails the admin one list of everything wrong:

- **Failed:** the cron's latest run, skips aside, ended with `error`. The email includes the start of its message.
- **Overdue:** the cron has not started for longer than its `expected_interval_hours`.
- **Never ran:** there is no run of it at all, usually a missing line in cPanel > Cron Jobs.
- **Never finished:** a run is still marked `running` after its expected interval (at least an hour). Each such run is reported for two days after that, then dropped.

When nothing is wrong it sends nothing.

### Behaviour Worth Knowing

- **The same list waits 3 days.** The list is identified by which crons have which kind of problem, recorded in `owner_reminders_sent` under `cron_alert:<hash>`. The same list is sent again only after 3 days, while a list that changes, such as a new cron failing or one recovering, is sent at once. Keys older than 30 days are deleted.
- **`expected_interval_hours`** in `config/crons.php` is the longest healthy gap: 1 for crons that run every few minutes, 2 for hourly ones, 36 for the nightly baseline recompute and 48 for daily ones. A new cron needs an entry there, or it is neither shown nor watched.
- **The dev host's Shopify sync is watched too**, under `shopify_sync_sandbox`, so its line in cPanel must be in place or it reads as never ran.
- It cannot report its own absence, but its own failures show on `/admin/crons/` like any other cron's.
- Sends from production only, because the dev host shares the database.

### CLI Flags

```bash
php cron_problem_alert.php            # Normal run
php cron_problem_alert.php --dry-run  # Work out the problem list; send nothing, record nothing
```

### Logs

No daily log file. Activity is visible on `/admin/crons/`, and failures go to `error_log`.

---

## 26. Catch-up Bookkeeping Purge

**Script:** `cron/catchup_purge.php` **Schedule:** Daily at 3:15 AM

```bash
15 3 * * * /usr/bin/php /home/argorobots/public_html/cron/catchup_purge.php
```

### What It Does

Deletes every `catchup_jobs` row whose `expires_at` has passed, with its `catchup_files` rows, in batches of 500. That removes what was read from the uploaded files and the books built from them. A preview expires 7 days after it starts and paid books 60 days after payment, which is what the catch-up pages promise.

### Behaviour Worth Knowing

- **Both environments are purged.** The dev host shares the database, so the production run deletes expired sandbox jobs too, each query filtered by its environment.
- **Starting a job also purges.** `cu_create_job()` deletes up to 200 expired jobs of its own environment first. The cron is what keeps the promise on days when nobody starts one.
- **A run fails when anything is left.** "Expired, still there" counts jobs that expired before the run started and are still in the table afterwards. It should be zero, and a run where it is not is marked `error` so the problem alert picks it up.

### Logs

No daily log file. Activity is visible on `/admin/crons/`, and failures go to `error_log`.

---

## 27. Refer a Friend Months

**Script:** `cron/refer_friend_months.php` **Schedule:** Daily at 5:20 AM

```bash
20 5 * * * /usr/bin/php /home/argorobots/public_html/cron/refer_friend_months.php
```

### What It Does

1. Marks a free month earned for each friend whose first payment has gone the affiliate hold period (`AFFILIATE_HOLD_DAYS`, 30 days) without a refund. A friend who used the sharer's own account, or whose key is used on the sharer's own computer, earns nothing and is marked `self`.
2. Gives each sharer their earned months:
   - **Paying through Stripe:** Stripe moves the next payment back one month per earned month. It does this by giving the subscription free days up to the new date (`trial_end`, with `proration_behavior` set to `none`), which is how Stripe changes a billing date. The plan and card stay the same, and `premium_subscriptions.end_date` moves with it.
   - **On the Free plan, with free months already running:** the free Premium runs one month longer per earned month.
   - **On the Free plan, with no free months yet:** nothing happens here. The months start the next time the person's app opens Refer a friend or starts up, because the key that switches Premium on is tied to their computer and only the app can say which computer that is.

### Behaviour Worth Knowing

- **Months wait rather than get lost.** A sharer whose Stripe subscription is set to cancel, is behind on a payment, or has a plan change waiting, and a sharer with Premium from somewhere else (a key, AppSumo, Shopify), keeps their months under "Months waiting". They are given once that settles, or once that Premium ends.
- **A Stripe date is never moved twice.** The new date is saved on the months before Stripe is asked. A run that stops after Stripe moved the date finishes the bookkeeping on the next run instead of moving it again.
- **Only this server's environment.** Moving a payment needs the environment's own Stripe key, so the production run handles production rows only. To test with sandbox rows, add the same line on the dev host.
- `--dry-run` counts what is due and what would be given, and changes nothing.

### Logs

No daily log file. Activity is visible on `/admin/crons/`, and failures go to `error_log`.

---

## 28. Argo accountants

**Script:** `cron/accountant_daily.php` **Schedule:** Daily at 3:30 AM

```bash
30 3 * * * /usr/bin/php /home/argorobots/public_html/cron/accountant_daily.php
```

### What It Does

Deletes the client copies and changes files sent through Argo once `accountant_transfers.expires_at` has passed: 14 days after the upload finished, or 1 day after an upload started and never finished. The file in `storage/accountant-transfers/` goes and the row is marked `deleted`. It then sweeps files with no live row that are more than a day old, and works out every verified accountant's level from their clients on Premium (Silver at 5, Gold at 20), storing it when it changed.

### Behaviour Worth Knowing

- **Both environments are covered.** The transfers of both share one folder and one table, and the level pass runs once for each environment.
- **Withdrawing also deletes.** A sender who withdraws a transfer deletes its file straight away; the cron keeps the 14-day promise for everything else.
- **Levels also change on the spot.** The dashboard, the licence screen and the admin refresh a level whenever they read it. The cron is what keeps the directory order right for accountants nobody has looked at.
- `--dry-run` counts what would go without deleting or changing anything, and shows "dry run" under Mode.

### Logs

No daily log file. Activity is visible on `/admin/crons/`, and failures go to `error_log`.

---

## 29. Partner Monthly Report

**Script:** `cron/partner_monthly_report.php` **Schedule:** Daily at 8:20 AM

```bash
20 8 * * * /usr/bin/php /home/argorobots/public_html/cron/partner_monthly_report.php
```

### What It Does

Emails each live partner's report contact the report for last month: its visits, claims, installs and new paying members, the totals since the partner's page went live with the share of the member list that has claimed, and the month's CSV attached. The CSV lists that month's claims by membership number, never by email. The email has one button to the partner dashboard.

### Behaviour Worth Knowing

- **It sends from the 1st to the 7th.** The cron runs daily, sends on the 1st, and a report that could not go out is tried again on each of the next six days. After the 7th a run does nothing and records "Past the 7th, nothing to do".
- **Once per partner per month.** Each send is recorded in `partner_report_sends` before the email goes out, and released again if the email fails, so a second run never sends twice.
- **Only partners with the report on.** A partner turns it off, or changes the name and email it goes to, on the dashboard's Settings tab. A partner whose page went live after the month ended is skipped and counted as "Not live yet".
- **Each environment sends its own.** The run reads only the partners of its own environment, so the production host sends production partners' reports.

### CLI Flags

```bash
php partner_monthly_report.php            # Normal run
php partner_monthly_report.php --dry-run  # List which reports would go; send nothing, record nothing in partner_report_sends
```

### Logs

No daily log file. Activity is visible on `/admin/crons/`, and failures go to `error_log`.

---

## 30. Checkout Code Reminders

**Script:** `cron/checkout_discount_reminders.php` **Schedule:** Daily at 8:35 AM

```bash
35 8 * * * /usr/bin/php /home/argorobots/public_html/cron/checkout_discount_reminders.php
```

### What It Does

Emails a buyer who started Premium with a checkout code's free months, such as a partner's "three months free, then 30% off the first year", a week before their first payment. The email gives the date and the amount, for example \$10.50 CAD a month, says sales tax is added where it applies, and links to the account page for anyone who wants to cancel before paying.

### Behaviour Worth Knowing

- **Only buyers who finished the checkout.** A use of a code counts once a Stripe subscription for the same account was created within a day of it, and that subscription is still active and renewing. A buyer who cancelled in the free months gets nothing.
- **Once each.** `checkout_discount_uses.reminder_sent_at` records the send, on every use of that buyer's with the same first payment date, so a buyer who opened checkout twice gets one email.
- **One day's window.** Each run covers first payments six to seven days away, so a day the cron misses is a day of reminders not sent.

### CLI Flags

```bash
php checkout_discount_reminders.php            # Normal run
php checkout_discount_reminders.php --dry-run  # Count the reminders due; send nothing, mark nothing
```

### Logs

No daily log file. Activity is visible on `/admin/crons/`, and failures go to `error_log`.

---

## 31. Razorpay Token Renewal

**Script:** `cron/razorpay_token_refresh.php`
**Frequency:** daily at 3:40 AM, on each host

```
40 3 * * * /usr/bin/php /home/argorobots/public_html/cron/razorpay_token_refresh.php
```

The dev site needs its own line with its own folder, the dev subdomain's document root as cPanel > Domains shows it, in place of `public_html`:

```
40 3 * * * /usr/bin/php /home/argorobots/{dev folder}/cron/razorpay_token_refresh.php
```

Both hosts write to the same `cron_runs` table, so each records its runs under its own name: production's runs are the "Razorpay token renewal" card on `/admin/crons/` and the dev site's are the "Razorpay token renewal (dev)" card.

### What It Does

Keeps each business's Razorpay connection alive (read-me/setup/Payment-provider-setup.md). Razorpay's access token lasts 90 days and its refresh token 180 days, and every renewal replaces both. Each run renews, through `razorpay_refresh_company()`, every company in this environment that is connected in this site's Razorpay mode (test on dev, live on production) and whose access token runs out within 15 days (`RAZORPAY_REFRESH_WITHIN_DAYS`) or has no expiry recorded. The soonest to run out go first.

### Behaviour Worth Knowing

- **A failed renewal keeps the connection.** When Razorpay does not answer, or refuses while the access token still has time left, the business stays connected, the failure is counted under "Failed, still connected" and the next day's run tries again, so a business gets about 15 tries before its token runs out.
- **A refusal after the token has run out disconnects.** The business's tokens are cleared and `razorpay_connect_error` is set to `disconnected`, so Argo Books tells the owner to connect again. A refusal while the token still works never disconnects anyone, so a wrong client secret in `.env` cannot end every connection at once.
- **One lock per business.** Two renewals at once would leave one holding a retired refresh token, so each takes a MySQL lock named after the company, which checkout's own renewal of an expired token takes too.
- **An error only when every renewal failed.** One business failing is counted and never stops the others; every one failing points at `RAZORPAY_TEST_CLIENT_ID` and `RAZORPAY_TEST_CLIENT_SECRET` on dev or the `RAZORPAY_LIVE_` pair on production, and the run's note says which.
- **Switched off is not an error.** While `RAZORPAY_ENABLED` is not `true`, or this mode's client id or secret is empty, a run asks Razorpay nothing and records an ok run with "Runs with Razorpay off" or "Runs with no client keys" at 1.

Overlap protection: an exclusive lock on `cron/logs/razorpay_token_refresh.lock`. A run that cannot take it is recorded in `cron_runs` as skipped.

### CLI Flags

```bash
php razorpay_token_refresh.php            # Normal run
php razorpay_token_refresh.php --dry-run  # Count the businesses due for renewal; ask Razorpay nothing, change nothing
```

### Logs

No daily log file. Metrics are on `/admin/crons/`, and failures go to `error_log`.

---

## 32. Square and Qonto Feed Tokens

**Script:** `cron/refresh_feed_tokens.php`
**Frequency:** daily at 3:50 AM, on each host

Add these lines on a host when `FEEDS_ENABLED` goes on there; until then the admin page and the problem alert leave the two cards out.

```
50 3 * * * /usr/bin/php /home/argorobots/public_html/cron/refresh_feed_tokens.php
```

The dev site needs its own line with its own folder, the dev subdomain's document root as cPanel > Domains shows it, in place of `public_html`:

```
50 3 * * * /usr/bin/php /home/argorobots/{dev folder}/cron/refresh_feed_tokens.php
```

Both hosts write to the same `cron_runs` table, so each records its runs under its own name: production's runs are the "Square and Qonto feed tokens" card on `/admin/crons/` and the dev site's are the "Square and Qonto feed tokens (dev)" card.

### What It Does

Keeps each Square sales sync connection alive ([Bank and sales feeds](Bank-and-sales-feeds.md)). Square's access token lasts 30 days and Square asks for a renewal at least every 7 days, so each run renews, through `feeds_refresh()`, every connected Square row in this environment whose token was last renewed more than 6 days ago, the oldest first. It also marks sign-ins still pending after 30 minutes as `expired`.

Qonto's tokens are left alone: its access token lasts an hour and is renewed when the desktop reads, and a renewal without a read would keep a connection alive that Qonto expects to end after 90 days without a sync.

### Behaviour Worth Knowing

- **A failed renewal keeps the connection.** When Square does not answer, or refuses while the business's access token still works, the business stays connected and the failure is counted under "Failed, still connected". The next day's run tries again, and the token has over three weeks left.
- **A refusal with a dead token removes.** When Square refuses the renewal and also refuses the access token itself, the business removed Argo Books, so the row is marked `revoked`, its tokens are wiped and the desktop shows the removed panel. A wrong client secret in `.env` is refused too but leaves the access token working, so it can never end every connection at once.
- **One lock per connection.** Each renewal takes a row lock (`SELECT ... FOR UPDATE`), which the desktop's own reads take too, so a renewal and a read never renew the same token twice.
- **An error only when every renewal failed.** That points at `SQUARE_FEED_SANDBOX_APP_ID` and `SQUARE_FEED_SANDBOX_APP_SECRET` on dev or the `SQUARE_FEED_LIVE_` pair on production, and the run's note says which.
- **Switched off is not an error.** While `FEEDS_ENABLED` is not `true`, a run does nothing and records an ok run with "Runs with feeds off" at 1.

Overlap protection: an exclusive lock on `cron/logs/refresh_feed_tokens.lock`. A run that cannot take it is recorded in `cron_runs` as skipped.

### Logs

No daily log file. Metrics are on `/admin/crons/`, and failures go to `error_log`.
