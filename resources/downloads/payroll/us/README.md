# US payroll rate editions

One gzipped file per half-year edition, served as a static download.

The desktop app fetches `{host}/resources/downloads/payroll/us/{fileId}.json.gz` the first time a pay run needs an edition it does not hold. Dropping a file in here is what makes a changeover reach customers without an app release.

## Naming

`YYYY-01.json.gz` for the edition effective January 1, `YYYY-07.json.gz` for July 1. The edition id inside the file is `US-YYYY-01` or `US-YYYY-07`. The app derives the file name from the pay date, so it has to be exact.

## Before uploading

The app validates whatever it downloads and ignores anything that fails, and a rejected file is silent. Check before uploading.

The file must:

- carry the edition id that matches its filename
- carry a `revision` one higher than the copy it replaces when it corrects an uploaded edition, or apps that hold the edition keep their old copy
- hold the federal rates and all 50 states and DC

## Building an edition

Build it with `dotnet run --project tools/ArgoBooks.UsPayrollRates -- build {fileId} --website ...` in the desktop repository, as described in `docs/UsPayrollRateUpdates.md`. Commit the file to `ArgoBooks.Core/Resources/Payroll/Us/` as well as uploading it here, so a fresh install has it offline.

## Reminders

The payroll rate reminder cron emails when the file for the coming edition is missing, lacks states, or still carries states forward from the previous half-year.
