# Payroll rate editions

CRA's payroll deduction tables, one file per edition, served as plain static JSON.

The desktop app fetches `{host}/resources/downloads/payroll/{edition}.json` the first time a pay run needs an edition it does not hold, and checks the edition a pay run is using once per run of the app. Dropping a file in here is what makes a CRA changeover reach customers without an app release.

## Naming

`YYYY-01.json` for the edition effective January 1, `YYYY-07.json` for July 1. The app derives the name from the pay date, so it has to be exact. Nothing else in this directory is read.

## Before uploading

The app validates whatever it downloads and ignores anything that fails, so a bad file here is not dangerous, but it IS invisible: the customer just keeps seeing "no tables loaded" and nothing says why. Check before uploading rather than after.

The file must:

- carry the same `editionId` as its filename, or the app refuses it
- when it corrects an edition already uploaded, carry a `revision` one higher than the copy it replaces, or apps that hold the edition keep their old copy (a file with no `revision` counts as 0)
- have every derived maximum reproduce from its own rate (`CPP max = (YMPE − exemption) × rate`, and the same shape for CPP2, EI, QPP and QPIP)
- have tax brackets that ascend, end open, and meet at every boundary

`PayrollRateValidator` in the desktop repository is the same check the app runs, and `PayrollRateValidatorTests` shows what each failure looks like.

## Preparing an edition

Full process, including where the numbers come from and how to verify them against CRA, is in `docs/PayrollRateUpdates.md` in the desktop repository. Commit the file there as well as uploading it here: the upload reaches existing installs, the commit means a fresh install has it offline.

## United States

The US rates live in the `us/` folder next to this one, as gzipped files named `{edition}.json.gz`. See `us/README.md`.

## South Africa

The South African rates live in the `za/` folder next to this one, as gzipped files named `{year}.json.gz`, one per tax year. The app ships the same files built in. See `za/README.md`, which also has the steps for the February 2027 update.

## Singapore

The Singapore rates live in the `sg/` folder next to this one, as gzipped files named `{year}.json.gz`. See `sg/README.md`.

## Ireland

The Irish rates live in the `ie/` folder next to this one, as gzipped files named `{year}.json.gz`, one per calendar year. See `ie/README.md`.

## What is here

The 2026 editions, which every current build already carries embedded. They are uploaded anyway so the path is live and provably working rather than first exercised on a deadline.
