# Irish payroll rate editions

One gzipped file per calendar-year edition, served as a static download.

The desktop app fetches `{host}/resources/downloads/payroll/ie/{year}.json.gz` for a pay run's edition. Dropping a file in here is what makes a new year's tax credits, USC bands, PRSI rates, MyFutureFund rates or public holidays, or a correction, reach customers without an app release.

## Naming

`YYYY.json.gz` for the edition that covers January 1 to December 31. The edition id inside the file is `IE-YYYY`. The app derives the file name from the pay date's year, so it has to be exact.

## Before uploading

The app validates whatever it downloads and ignores anything that fails, and a rejected file is silent. Check before uploading.

The file must:

- carry the edition id that matches its filename
- carry a `revision` one higher than the copy it replaces when it corrects an uploaded edition, or apps that hold the edition keep their old copy
- hold the year's income tax bands and credits, the emergency tax figures, the USC bands, the PRSI classes, subclasses and rate periods for every pay frequency, the benefit in kind tables, the pension relief limits, the MyFutureFund rates and cap, the minimum wage, the year's public holidays, and Revenue's and NAERSA's deadlines
- keep every PRSI rate period, frequency and subclass the app's built-in copy of the edition has

## Building an edition

Build it with `dotnet run --project tools/ArgoBooks.IePayrollRates -- build {year} --website ...` in the desktop repository, as described in `tools/ArgoBooks.IePayrollRates/README.md`. Commit the file to `ArgoBooks.Core/Resources/Payroll/Ie/` as well as uploading it here, so a fresh install has it offline.
