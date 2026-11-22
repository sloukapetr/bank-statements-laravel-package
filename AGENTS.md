# Agent Instructions for bank-statements-laravel-package

## Purpose
Laravel 13 package with own parsers for Czech bank statement files – GPC (ABO), CAMT.053 (ISO 20022) and MT940 (STA). Each parser returns `Statement` objects from `sloukapetr/bank-core-laravel-package` and registers itself into `Bank::parsers()`.

## Source of Truth
- `.ai/specs/formats/README.md` and the official documents stored next to it (ČBA national camt.053 standard, bank format descriptions, XSD).
- Real samples in `.ai/samples/<bank>/` (git-ignored, never commit); anonymized, byte-exact copies in `tests/fixtures/`.
- Anything not confirmed by a document or a sample is marked VERIFY – do not invent it.

## Working Rules
- Amounts are `int` minor units with sign, parsed from text, never via float.
- Parsers fill balances and totals; balance checks belong to bank-core-laravel-package and the app.
- `supports()` is cheap and never throws. Unknown records/elements go to `raw` instead of failing.
- Safe XML loading (no network, no external entities). Output is always UTF-8.
- No migrations, models, UI, storage, HTTP calls or payment matching.

## Testing Rules
- Run `composer test` and `vendor/bin/pint --test` after code changes.

## Detailed Rules and Tasks
- Detailed rules (Czech) are in `.ai/rules/package.md`; the index is `.ai/rules/index.md`. They take precedence over this summary.
- Work items are in `.ai/tasks/NNN-*.md`; status overview in `.ai/tasks/README.md`. Update the status when a task is done.
- Do not commit or tag; the maintainer does that.
