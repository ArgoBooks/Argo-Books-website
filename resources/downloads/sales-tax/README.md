# Sales tax rules

One gzipped rules file per country, `{CC}.json.gz`, and an `index.json` listing the checked countries. Both are served as plain static files.

The desktop app fetches `{host}/resources/downloads/sales-tax/{CC}.json.gz` to pick up a rules correction without an app release, and the website page reads `index.json` to list the countries and what each covers.

## Naming

`{CC}` is the two letter country code in capitals, such as `CA` or `GB`. `index.json` is the only other file read here.

## Preparing a country

Full process, including where the rules come from, is in `docs/SalesTaxRuleUpdates.md` in the desktop repository. Raise `revision` in the country's `rules.json` first: installs that already hold a revision never fetch a file with the same number.

Build from the desktop repository. Only `build all` writes `index.json`, so use it even when one country changed:

```
dotnet run --project tools/ArgoBooks.SalesTaxRules -- build all --website C:\laragon\www\argo-books-website\resources\downloads\sales-tax
```

Upload the changed `{CC}.json.gz` files and `index.json` to this folder on the server, and commit the embedded copy in the desktop repository so a fresh install has it offline.

## Reminder

The Payroll Rate Reminder cron checks this folder from the 10th of each month. It emails once a month when an index entry has no file, a file will not open, or a country's `reviewBy` date is past or within 30 days. It stays quiet while this folder or `index.json` does not exist yet.
