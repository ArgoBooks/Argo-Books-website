# Singapore payroll rate editions

One gzipped file per calendar-year edition, served as a static download.

The desktop app fetches `{host}/resources/downloads/payroll/sg/{year}.json.gz` once per app run for today's edition. Dropping a file in here is what makes a new year's CPF rates or public holidays, or a correction, reach customers without an app release.

## Naming

`YYYY.json.gz` for the edition that covers January 1 to December 31. The edition id inside the file is `SG-YYYY`. The app derives the file name from the wage month's year, so it has to be exact.

## Before uploading

The app validates whatever it downloads and ignores anything that fails, and a rejected file is silent. Check before uploading.

The file must:

- carry the edition id that matches its filename
- carry a `revision` one higher than the copy it replaces when it corrects an uploaded edition, or apps that hold the edition keep their old copy
- hold CPF's Tables 1 to 5, the CDAC, ECF, MBMF and SINDA tables, the SDL rates, the Employment Act figures, the year's public holidays, and IRAS's IR8A and IR21 rules
- keep every CPF table, age band and fund the app's built-in copy of the edition has

## Building an edition

Build it with `dotnet run --project tools/ArgoBooks.SgPayrollRates -- build {year} --website ...` in the desktop repository, as described in `tools/ArgoBooks.SgPayrollRates/README.md`. Commit the file to `ArgoBooks.Core/Resources/Payroll/Sg/` as well as uploading it here, so a fresh install has it offline.
