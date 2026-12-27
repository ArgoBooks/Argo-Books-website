# Mileage rates

CRA's automobile allowance rates, the IRS standard mileage rates and the rates other countries' tax authorities publish, served as plain static JSON. Countries whose rate depends on the car's size and the distance driven in the year, Ireland, France and Poland, are under `bandedCountries`, a key older versions of the app skip.

The desktop app fetches `{host}/resources/downloads/mileage/mileage.json` once per run, the first time the Mileage page, the Pay back window or the pay run window opens. It prices each trip at the rate for its date from this file. Uploading a new file here is what makes a new year's rate reach customers without an app release.

## Before uploading

The app ignores a file that fails its check, and nothing tells the customer, so check it first. The file must:

- have a `revision` higher than the copy built into the app and the last file uploaded here, or the app keeps what it has
- give every period a rate above 0, with no two periods in one list covering the same date
- keep the past periods, because trips and summaries for earlier years still read them

`MileageRateValidator` in the desktop repository is the same check the app runs, and `MileageRateTests` shows what each failure looks like.

## Preparing an update

The full process, including where the figures come from, is in `docs/MileageRateUpdates.md` in the desktop repository. Commit the file there as well as uploading it here: the upload reaches existing installs, the commit means a fresh install has it offline.

The reminder email (`cron/mileage_rate_reminder.php`) goes out when a country's latest period ends within 30 days, once per period end, so adding the next period is what stops it.
