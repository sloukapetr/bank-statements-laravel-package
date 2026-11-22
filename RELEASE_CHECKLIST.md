# Release Checklist

## Before Tagging

- Confirm the version (SemVer).
- Review `README.md` (supported formats and banks/dialects table).
- Review `composer.json` metadata, keywords and support links.
- Ensure no real statements are committed: `.ai/samples/` stays ignored and every file in `tests/fixtures/` is anonymized.

## Validation

- Run `composer validate --strict`.
- Run `composer test`.
- Run `vendor/bin/pint --test`.
- Run `composer outdated --direct` and confirm direct dependencies are current (`sloukapetr/bank-core-laravel-package`).

## Compatibility

- Laravel support target: 13 (`orchestra/testbench:^11`).
- PHP support target: 8.3, 8.4, 8.5 (CI runs 8.3 and 8.5).
- Verify the package against at least one Laravel 13 app before release (it-elektro, branch `dev`).

## Parser Coverage

- Every fixture parses, `isBalanced()` and `transactionsMatchTotals()` are true where the bank file is consistent.
- Autodetection picks the right parser for every fixture and rejects unrelated files (PDF, CSV, empty).
- Run the parsers once against all raw samples in `.ai/samples/` (local only) and compare totals with the PDF statements.

## Release

- Update `CHANGELOG.md` and write `RELEASE_NOTES_vX.Y.Z.md`.
- Commit the final diff.
- Tag the release (`git tag X.Y.Z`).
- Push and publish the release notes on GitHub.
- Update the package on Packagist.
