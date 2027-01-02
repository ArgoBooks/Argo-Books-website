# Exchange rates

The desktop app converts every transaction to USD at the rate for the transaction's own date (see `docs/Calculations.md`, Rule 4, in the app repo). It gets those rates from this server, through `api/exchange-rates.php` (one date) and `api/exchange-rates-batch.php` (up to 500 dates). The profit analyzer reads the same rates. So do the Premium prices on the website and in the app's upgrade window. About 70 countries have Premium's own price in their currency (`config/local_prices.php`), shown and charged exactly. Every other country is shown the CAD price converted at the latest stored day's rates plus 3%, the middle of what Stripe adds when it charges in the buyer's currency, but only where Stripe's Adaptive Pricing does charge in that currency; elsewhere the CAD price shows (`premium_display_prices()` in `config/pricing.php`). Premium paid in any currency but CAD is stored in CAD at the latest stored day's rate, with the amount charged kept beside it in `charged_amount` and `charged_currency`. The admin's Local prices page compares each local price's CAD value today with its value on the day it was set, so a price in a falling currency shows up.

## Storage

Every date, today included, is fetched once and stored in the `exchange_rates` table for good, one row per date with every currency's rate against USD. A stored date is never fetched or changed again, so every transaction on a date converts at the same rate, whichever request priced it first. Each row records where its rates came from in the `source` column.

A day is only stored when it has a rate for every currency the app supports (`shared/currencies.php`), apart from currencies that did not exist yet on that day (GHS before July 2007, BYN before July 2016), or that no source published yet (ZWG before September 2024). Otherwise the next source is asked. The Bulgarian lev is filled in from the euro at its fixed rate of 1.95583 when a source does not publish it, as Frankfurter stopped doing when Bulgaria adopted the euro.

## Sources

All of this lives in `api/_exchange_rate_sources.php`. Each source is asked only for the dates the one before it could not price.

1. **Frankfurter** (`api.frankfurter.dev/v2`): official reference rates from about 100 central banks, free, no key, history back to 1999 or earlier for every supported currency. On weekends and holidays a currency's rate is the latest one its central bank published, up to 7 days old. For today, Frankfurter only counts once most supported currencies have a rate published today, so the server never stores an earlier day's rates as today's. Until then, and all weekend, today comes from the next sources.
2. **Open Exchange Rates**, on the free plan: 1,000 requests a month, all currencies, history back to 1999. It is used while the server's own allowance lasts.
3. **fawazahmed0 currency API**, free, no key, served from jsDelivr with a Cloudflare mirror. It has every supported currency, but only from 2 March 2024, and a day's file appears some hours into that UTC day.

A date that no source can price comes back unavailable, and the app keeps the transaction pending until it can.

## The Open Exchange Rates allowance

The server allows itself `OER_MONTHLY_BUDGET` Open Exchange Rates requests (default 900) in any 31 days. Every request counts: the rows it stored from that source, plus a row in `exchange_rate_oer_misses` for each answer that was not stored (one missing a supported currency, a failed request, or one another request beat to the date). 31 days covers any billing month, whatever day the plan resets on, and the headroom below 1,000 leaves room for requests made outside the server.

A date Open Exchange Rates could not price is not sent to it again for 24 hours, so a day it lacks a currency for costs one request a day however often it is asked for. Dates before 1999, where its history starts, are never sent to it.

With Frankfurter first, Open Exchange Rates is mostly asked only for today's rate on weekends and early in the UTC day, about 30 requests a month. To change the allowance, set `OER_MONTHLY_BUDGET` in `.env`.

Both rate endpoints limit each device to 1,000 requests in 15 minutes, and each IP address to 2,000 across both, so changing the device id does not get past the limit.
