# Catch-up bookkeeping

A paid, one-time service on the website. A visitor uploads a year of bank statements, card statements, receipts and spreadsheets, and gets back finished books: every transaction sorted into a category, checked against the balances the statements print, with a profit figure, an Excel workbook and a file the Argo Books app can import. The preview is free. Unlocking the full books is one payment.

It is not part of the desktop app and needs no account. Everything lives in `catch-up-bookkeeping/`, and every function and constant starts with `cu_` or `CU_`.

## Pages

| Address | File | What it is |
|---|---|---|
| `/catch-up-bookkeeping/` | `index.php` | Landing page for business owners, with the uploader |
| `/catch-up-bookkeeping/for-accountants/` | `for-accountants/index.php` | The same page worded for bookkeepers doing a client's backlog |
| `/catch-up-bookkeeping/books/?job=TOKEN` | `books/index.php` | The results page: preview before payment, full books after |
| `/catch-up-bookkeeping/books/?sample=1` | `books/index.php` | The finished sample, open to everyone |
| `/admin/catchup/` | `admin/catchup/index.php` | Who started, who reached the preview, who paid |

Both landing pages are drawn by `cu_render_landing()` in `lib/page.php` from an array of wording, so a third audience is a new small file and no new markup. The price is the same on both.

## How a job runs

1. **Start.** The first file a visitor adds calls `api/start.php`, which creates a row in `catchup_jobs` and returns a secret token. The token is the only key to the job. Only its SHA-256 is stored, so the link cannot be rebuilt from the database.
2. **Read each file.** The page sends files to `api/file.php` three at a time. Each one is read, its transactions are stored encrypted in `catchup_files`, and the uploaded file is gone when the request ends. The same file sent twice is recognised by its hash and read once.
3. **Build.** `api/build.php` is called until it says it is finished. The first call merges the files. Each later call sorts up to 200 distinct wordings. No single request runs long.
4. **Preview.** `api/books.php` returns the totals, the checks, the monthly chart and the first 12 transactions. Category names are shown, but only the top three carry their amounts.
5. **Pay.** `api/checkout.php` opens a Stripe payment page. Stripe returns the buyer to the results page with `paid=cs_...`, which unlocks the books at once. The webhook does the same thing in case the buyer closes the tab first.
6. **Use.** A paid job shows every transaction, lets the owner change any category, and offers three downloads. More files can be added later at no extra cost: the uploader reopens the job with `?job=TOKEN`, and rebuilding keeps every line already sorted and every change made by hand. The files a payment covered cannot be removed, and a new file joins only when its statement is for one of the accounts already in the paid books, by account name or by the last digits of the account number. Any other file is turned away with a message saying to start new books for it.

`api/build.php`, `api/edit.php` and `api/currency.php` each read the books, change them and save them, so they run inside `cu_with_books_lock()`, a MySQL lock per job (`catchup_books_<id>`) released in a `finally`. The work reads the job again once the lock is held. A second build call, from another tab, does not wait: it answers "not done yet" and the page checks back in 3 seconds. An edit or a currency change waits up to 10 seconds, then asks the owner to try again. `cu_save_books()` takes the status the books were read in and moves the job on only from that status, so a file added or removed during a long sorting step still sends the job back to uploading.

## Endpoints

All under `catch-up-bookkeeping/api/`, all JSON, all rate limited per IP. Every endpoint except `start.php` takes the job token.

| File | Method | Does |
|---|---|---|
| `start.php` | POST | Creates a job, returns its token |
| `file.php` | POST | Reads one uploaded file into the job |
| `remove.php` | POST | Takes a file back out |
| `files.php` | GET | Lists a job's files, for returning visitors |
| `build.php` | POST | Runs one step of the build |
| `books.php` | GET | The books for the results page. Also confirms a `paid=` session, and serves the sample with `sample=1` |
| `edit.php` | POST | Changes how a line is sorted, alone or with every line worded the same. Paid jobs only |
| `currency.php` | POST | Sets the currency of books whose files print none. Kept on the job, so a rebuild keeps it |
| `checkout.php` | POST | Returns the address of the Stripe payment page |
| `download.php` | GET | `kind=books`, `argo` or `csv`. Paid jobs and the sample only |
| `email.php` | POST | Emails the visitor the link to their books |

## Reading files

`cu_read_file()` in `lib/read.php` decides what a file is from its first bytes, never from its name, and never throws: a file that cannot be read comes back with a plain reason the page shows.

- **PDFs and photos** go to Gemini with one prompt that asks whether the document is a statement, a receipt or something else, and reads it accordingly. A statement comes back with its transactions and the opening and closing balances it prints.
- **The balance check.** `bs_check_balance()` (shared with the app's bank import) adds the transactions to the opening balance and compares the result with the closing balance. When they differ, the statement is read a second time with the first reading attached, and the second reading is kept only if it adds up. A statement that still does not add up is marked `off` and shown to the visitor as such.
- **Long statements.** A PDF over 10 pages, or one whose answer is cut off, is read six pages at a time in parallel and checked as a whole. PDFs over 120 pages are turned away. When the page count cannot be read from the PDF, it is read four runs of six pages at a time until a run comes back empty or repeats one already read, so the last page and the closing balance are always reached.
- **CSV and Excel files** are read by `lib/tables.php` without the model when the columns can be recognised, which covers the usual bank exports: signed amounts, separate in and out columns, files with no header row, day-first and month-first dates, comma decimals, and card exports that list purchases as positive. Only when the columns cannot be found is the model asked to name them, for at most three sheets of one workbook. A spreadsheet that is not a bank export goes through the Profit Analyzer's importer.
- **Decimal style** is decided once per column by `cu_decimal_style()`, from the cells only one reading explains, so `12,5` and `1.234` in a comma column read as 12.50 and 1,234.
- **A Type column** (Debit, Credit and the like) sets the direction only when no amount in the file carries a sign. When the amounts are signed, they are kept as printed.
- **Adds up.** A table with a running balance is marked as adding up only when every row follows the balance. Nine rows in ten are enough to settle which way the signs run, but not to claim the check.
- **A sheet over 6,000 rows** is turned away with a message to split it, rather than read in part.

## Building the books

`lib/books.php`, in this order:

1. **Overlaps.** When two files cover the same days of the same account (a statement and an export, say), the shared lines are counted once. Lines are dropped only when at least three match and they make up at least 80% of the overlap, so two accounts that happen to share an amount are both kept.
2. **Receipts.** Two copies of one receipt (same supplier, date and total) count once, and the second file says so. Each receipt is attached to the bank line that paid for it: same amount, from one day before to five days after, preferring a line that names the supplier. A receipt paid in cash never matches a bank line and becomes a transaction of its own. Any other receipt or invoice with no bank line, such as a supplier invoice paid a month later, is listed under needs a look and not counted.
3. **Hand changes.** A line the owner changed keeps that change over a sheet's own category, and is left out of transfer pairing.
4. **Transfers.** The same amount leaving one uploaded account and arriving in another within three days is paired and set aside when the wording on both sides says money moved: a transfer, a move to or from savings, or a payment that lands on a card. So a card payment or a move to savings is not counted as spending. Files of one account never pair with each other: the same account name or last digits (months, years and words such as "statement" or "export" in a file name are ignored), or two files of the same kind of account where one ends before the other starts, as monthly downloads do. A pair that only shares an amount and a few days, such as a purchase on the card and a customer payment into the bank, is sorted like any other line and marked for the owner to check. An e-transfer is never taken as proof, since it usually goes to someone else. Pairs are decided again on every rebuild.
5. **Sorting.** Lines are grouped by wording with the numbers, dates and order codes removed, so 60 postage purchases are one question. Each group is sent to Gemini 50 at a time and comes back with a type, a category and a cleaned payee name. A batch whose call fails is asked again up to four times in all, with the page waiting 5, 15 and then 30 seconds between tries. After that, keyword rules sort its lines, each marked as a guess, the page says how many, and a later rebuild sends them back to the model. A category a spreadsheet names that is not on the list is swapped for the nearest listed one and marked for a check.

**Currency.** The books take the currency printed on the statements and sheets, weighted by their number of lines. Receipts do not decide it, since the model often guesses a currency from a bare dollar sign, and a receipt it calls any dollar currency (`CU_DOLLAR_CURRENCIES`) is counted in the books' currency. When no file prints one, the books are shown in US dollars with a picker beside them to change it (`api/currency.php`). Lines in a second currency are listed with their own currency and flagged, and are left out of every total rather than added one to one.

Every line ends up as one of seven types (`CU_TYPES`): income, expense, transfer, owner money, tax payment, loan, or needs a look. Only income and expense count toward profit. Expense categories are the Profit Analyzer's list (`pa_expense_categories()`). Income is Sales, Interest or Other income. A refund counts against the side it belongs to, so money back from a supplier lowers spending and is not income.

## Payment

One payment through Stripe Managed Payments, on the same Stripe account and the same webhook as Premium (`webhooks/stripe-premium.php`). No new webhook, key or event is needed.

- The price is `CATCHUP_PRICE` in the site's currency (`config/pricing.php`), 99 by default.
- The checkout session carries `metadata.argo_product = catchup`, the job id and the environment. The webhook routes on `argo_product`, so Premium's handlers never see these sessions.
- A job has one open payment page at a time. `cu_start_checkout()` holds a MySQL lock per job, reuses the open page while it has at least 15 minutes left, and otherwise expires it at Stripe before opening a new one. A page lasts 2 hours, and the job is kept until an hour after its page closes, so a payment never arrives for a job that is gone.
- The buyer types their email at Stripe. The address given on the page is not passed to Stripe, so a mistyped one can be corrected there, and the address from Stripe replaces it once paid.
- `cu_fulfil_checkout()` marks the job paid, records the payment intent and which files the payment covered, extends its life to 60 days, and on the first call only sends the buyer their link and tells the admin. A job is unlocked only by a session that is paid, in `payment` mode, for this environment, and in the matching Stripe mode.
- When the webhook brings a paid session that cannot unlock its job (the job expired, was refunded, or was already paid by another payment), the admin is emailed through `admin_notification_email()` to refund or sort it out.
- `charge.refunded` with a full refund of the payment that unlocked the books locks them again. The refund itself is made in the Stripe dashboard. The refund policy page promises 30 days. A refunded job cannot be bought again: the page asks the visitor to email support.
- The referral code the visitor arrived with is stored on the job and sent to Stripe as `source_code`.

## Privacy and retention

- The uploaded file is never stored. It is read and discarded in the same request.
- What is read from it (the transactions), the finished books and the visitor's note about their business are stored compressed and encrypted with `portal_encrypt()`.
- An unpaid job is deleted 7 days after it was started and a paid one 60 days after payment. `cron/catchup_purge.php` deletes expired jobs every day in both environments (see `Cron-jobs.md`), and `cu_purge_expired()` also runs whenever a new job is created.
- The privacy policy has a Catch-up Bookkeeping section saying what is kept and for how long. Keep it in step with these numbers.
- The results page is `noindex`, sends no referrer and is never cached. The admin page shows counts, the email and the amount paid, never a transaction. Its funnel (started, reached the preview, paid, files read) counts the jobs started in the last 7 days, and its takings the payments of the last 60 days, since every job in those spans is still kept. A job that is paid counts as having reached the preview, and only a file that failed counts as unread, not one turned away for being another account.

## Downloads

Built in `lib/export.php` with the Profit Analyzer's `pa_write_xlsx()`.

- **Books workbook** (`kind=books`): Summary, By month, By category, Transactions, Needs a look, Files.
- **CSV** (`kind=csv`): the transactions as one flat list. Text a spreadsheet would run as a formula is quoted.
- **Argo Books file** (`kind=argo`): Suppliers, Customers, Products, Expenses and Revenue sheets with the headers the desktop app exports, so its spreadsheet import needs no column mapping. Each category becomes a product, because the app takes an expense's category from its product. The bank's wording goes in Reference. Only income and expenses are included, and a refund is entered on the opposite side so every amount is positive. The page tells the buyer to import it into a new company.

## Limits

| What | Limit | Where |
|---|---|---|
| Files in a job | 60 | `CU_MAX_FILES` |
| Size of one file | 15 MB | `CU_MAX_FILE_BYTES` |
| Pages in one PDF | 120 | `CU_MAX_PAGES` |
| Transactions in a job | 6,000, refused above that | `CU_MAX_LINES` |
| Rows in one sheet | 6,000, refused above that | `CU_TABLE_MAX_ROWS` |
| Sheets of a workbook shown to the model | 3 | `CU_TABLE_AI_SHEETS` |
| Unpacked Excel file | 24 MB a part, 48 MB in all, 10,000 rows, 100 columns | `PA_XLSX_*` in `profit-analyzer/lib/import/xlsx_reader.php` |
| Jobs started per IP | 4 a day | `catchup_jobs` |
| Files read per IP | 80 a day | `catchup_files` |
| Files read site-wide | 600 a day | `catchup_files_site` |
| Requests per IP | 600 an hour | `catchup_requests` |
| Payment pages opened per IP | 12 an hour | `catchup_checkout` |
| Link emails per IP | 5 an hour | `catchup_email` |

The rate limits are in `config/rate_limits.php` and each can be changed with `RL_CATCHUP_..._MAX` and `RL_CATCHUP_..._WINDOW` in `.env`. The site-wide file limit is the ceiling on what the free preview can cost in a day.

`catch-up-bookkeeping/.htaccess` raises `upload_max_filesize` to 16M and `post_max_size` to 17M for these pages, above the 10M the root `.htaccess` sets. The size the page offers comes from `cu_max_file_bytes()`, which reads PHP's real limits, so if the server ignores that file the page offers the smaller size instead of letting a file through that PHP will drop. A file over `post_max_size` arrives with no fields at all, and `api/file.php` answers it as too large before it looks for the job.

## Environment variables

| Name | Default | Meaning |
|---|---|---|
| `CATCHUP_PRICE` | `99` | The one-time price, in the site's currency |
| `GEMINI_API_KEY` | | The same key the rest of the site uses |
| `GEMINI_MODEL_EXTRACTION` | `gemini-3.5-flash` | The model that reads the files and sorts the lines |
| `CATCHUP_FAKE_AI` | off | `1` on a sandbox server makes up a year of banking from the file names, so the pages can be worked on with no Gemini key |
| `CATCHUP_FAKE_PAY` | off | `1` on a sandbox server takes pretend payments, so the paid pages can be worked on with no Stripe key |

Both stand-ins are refused in production whatever `.env` says. Leave them off on `dev.argorobots.com`, which has real keys.

## Tables

`catchup_jobs` holds one row per set of books and `catchup_files` one row per uploaded file. Both are in `mysql_schema.sql`. `catchup_jobs` has an `environment` column and every query filters on it. `catchup_files` rows are only ever reached through their job.

```sql
CREATE TABLE IF NOT EXISTS catchup_jobs (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    environment ENUM('production','sandbox') NOT NULL DEFAULT 'production',
    token_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the secret in the link the visitor keeps. The secret itself is never stored.',
    audience ENUM('owner','accountant') NOT NULL DEFAULT 'owner' COMMENT 'Which page the job started on, which sets the price.',
    status ENUM('uploading','building','ready') NOT NULL DEFAULT 'uploading',
    business TEXT DEFAULT NULL COMMENT 'What the visitor said the business does, encrypted with portal_encrypt().',
    books MEDIUMTEXT DEFAULT NULL COMMENT 'The finished books as compressed JSON, encrypted with portal_encrypt().',
    line_count INT NOT NULL DEFAULT 0,
    currency CHAR(3) DEFAULT NULL,
    chosen_currency CHAR(3) DEFAULT NULL COMMENT 'The currency the owner picked on the books page, for files that print none.',
    email VARCHAR(255) DEFAULT NULL COMMENT 'Where the link to the books was sent, from the visitor or from Stripe.',
    ip_hash CHAR(64) NOT NULL,
    source_code VARCHAR(64) DEFAULT NULL COMMENT 'Referral code the visitor arrived with.',
    stripe_session_id VARCHAR(255) DEFAULT NULL COMMENT 'The payment page opened for the job, or once paid the one that paid for it.',
    stripe_payment_intent VARCHAR(255) DEFAULT NULL COMMENT 'The payment that unlocked the books. Only its refund locks them again.',
    amount_cents INT DEFAULT NULL,
    paid_currency CHAR(3) DEFAULT NULL,
    paid_at DATETIME DEFAULT NULL,
    refunded_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL COMMENT 'When the job and everything read from its files is deleted.',
    UNIQUE KEY uq_cuj_token (token_hash),
    INDEX idx_cuj_env_created (environment, created_at),
    INDEX idx_cuj_env_expires (environment, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS catchup_files (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    job_id BIGINT NOT NULL,
    name VARCHAR(200) NOT NULL,
    bytes INT NOT NULL,
    content_hash CHAR(64) NOT NULL COMMENT 'SHA-256 of the file, so the same file is not read twice in one job.',
    kind ENUM('statement','receipt','sheet','other') NOT NULL,
    status ENUM('done','failed','skipped') NOT NULL,
    line_count INT NOT NULL DEFAULT 0,
    check_status VARCHAR(20) DEFAULT NULL COMMENT 'balanced, off or unchecked: whether a statement adds up to the balances it prints.',
    message VARCHAR(255) DEFAULT NULL,
    detail MEDIUMTEXT DEFAULT NULL COMMENT 'What was read from the file as compressed JSON, encrypted with portal_encrypt().',
    paid_for TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Set when a payment covers this file. A paid file cannot be removed, and only files for the same accounts can join it.',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cuf_job_hash (job_id, content_hash),
    CONSTRAINT fk_cuf_job FOREIGN KEY (job_id) REFERENCES catchup_jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

## The sample

The sample on the landing page and at `books/?sample=1` is `fixtures/sample-books.json`: one invented year of a small coffee roaster. It is not hand-written. `fixtures/build_sample.php` invents the statements and receipts and runs them through the real merge, matching, pairing and sorting steps, so the sample only ever shows what the product does. The numbers on the landing page are read from the file. To rebuild it after a change to those steps:

```
php catch-up-bookkeeping/fixtures/build_sample.php
```

## Tests

`tests/Unit/Catchup/` covers the bank export reader, the statement and receipt reader with a stand-in model, the build steps, the downloads, and payment, refunds and expiry against the test database. `ColumnsTest`, `MergeRulesTest` and `PageRunsTest` need no database: decimal style, the Type column, the balance fit, currency picking, receipt copies, account matching, sorting retries, hand changes and the page reading loop. No test calls Gemini or Stripe.

## What it costs to run

See the catch-up bookkeeping entry in `Api-costs.md`. The preview is free to the visitor and is where nearly all of the cost falls, since every file is read before anyone pays.

## Before it goes live

These could not be checked on a machine with no Gemini or Stripe key, and need one pass on `dev.argorobots.com`:

1. Run the SQL block above in HeidiSQL.
2. Upload a real year of statements, including a scanned one and a long one, and compare the totals with the statements.
3. Pay with a Stripe test card and confirm the books unlock, the buyer's email arrives and the sale shows on `/admin/catchup/`.
4. Refund that payment in the Stripe dashboard and confirm the books lock again.
5. Download the Argo Books file and import it into a new company in the desktop app.
