# Changelog

All notable changes to this project will be documented in this file.

The format is based on Keep a Changelog, and this project adheres to Semantic Versioning.

## [Unreleased]

## [1.0.0] - 2026-12-08

### Added

- Parsers for Czech statements in GPC (ABO), CAMT.053 and MT940 (STA).
- Each parser returns `list<Statement>` from `sloukapetr/bank-core-laravel-package`. Amounts are minor units parsed from text.
- `BankStatementsServiceProvider` registers the parsers into `Bank::parsers()` in the order CAMT.053, MT940, GPC. `config/bank-statements.php` can replace that list.
