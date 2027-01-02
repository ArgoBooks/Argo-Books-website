# South African payroll rate editions

One gzipped file per tax year edition, served as a static download. A South African tax year runs from 1 March to the end of February.

The desktop app fetches `{host}/resources/downloads/payroll/za/{year}.json.gz` for the tax year today is in, once per run of the app, when payroll first opens. Dropping a file in here is what makes the Budget's new tax tables, or a correction, reach customers without an app release.

## Naming

`YYYY.json.gz` for the tax year that ends in February of `YYYY`, so `2027.json.gz` covers 1 March 2026 to 28 February 2027. The edition id inside the file is `ZA-YYYY`. The app derives the file name from the pay date, so it has to be exact.

## What is here

- `2026.json.gz`: `ZA-2026`, 1 March 2025 to 28 February 2026, revision 1.
- `2027.json.gz`: `ZA-2027`, 1 March 2026 to 28 February 2027, revision 1.
- `2028.json.gz`: `ZA-2028`, 1 March 2027 to 29 February 2028, revision 0, carried forward. It repeats the 2027 figures until SARS publishes the 2028 tables, so March 2027 pay runs work before the new figures are in.

Each file holds the income tax brackets, rebates, thresholds and medical credits, the allowance and fringe benefit rates, UIF, SDL and the Employment Tax Incentive, the national minimum wage, the BCEA earnings threshold, COIDA, the year's public holidays, and the filing due dates.

The app ships the same three files built in, byte for byte, so a fresh install works offline. They are uploaded here as well so the download path is live before the February 2027 update needs it.

## Before uploading

The app validates whatever it downloads and ignores anything that fails, and a rejected file is silent. Check before uploading.

The file must:

- carry the edition id that matches its filename
- carry a `revision` one higher than the copy it replaces when it corrects an uploaded edition, or apps that hold the edition keep their old copy
- keep every income tax bracket, ETI band and public holiday the app's built-in copy of the edition has

## Building an edition

Build it with `dotnet run --project tools/ArgoBooks.ZaPayrollRates -- build {year} --website C:\laragon\www\argo-books-website` in the desktop repository, as described in `tools/ArgoBooks.ZaPayrollRates/README.md`. It writes the file here and the built-in copy in `ArgoBooks.Core/Resources/Payroll/Za/` at the same time, and it refuses to replace a file here that has different figures at the same or a higher revision. Commit the built-in copy as well, so a fresh install has it offline.

## The February 2027 update

Once the Budget is out and SARS publishes the 2028 tables, in the desktop repository:

1. Edit the files in `tools/ArgoBooks.ZaPayrollRates/Editions/2028/` with the new figures, and add each page you read to that file's `sources`. The tool's README lists which file holds which figures and where each comes from.
2. In `edition.json`, set `revision` to 1 and `carriedForward` to false.
3. Run `check 2028` until it passes, then `build 2028 --website C:\laragon\www\argo-books-website`.
4. Commit the edition files and the rebuilt `ArgoBooks.Core/Resources/Payroll/Za/2028.json.gz`, together with the rate tests that expect revision 0, which the tool's README names.
5. Commit the new `za/2028.json.gz` in this repository and push it to `main`, which deploys it. Installed apps download revision 1 the next time payroll opens and correct the tax on March's pays in the next pay run.
