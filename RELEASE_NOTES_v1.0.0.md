# 1.0.0

Parsers for Czech account statements. `Bank::parse($content)` returns `Statement` objects from `sloukapetr/bank-core-laravel-package`.

## Formats

- **GPC (ABO)** — fixed 128-character records `074` and `075`, Windows-1250 or UTF-8. Dialect `StandardDialect` follows Fio API chapter 5.3.1.3 (accounting codes 1, 2, 4, 5). The account’s own bank code is not in the file; pass it to `GpcParser` when the application knows it.
- **CAMT.053** — namespace `camt.053.001.02` (ČBA 2018, Fio, KB). Symbols from `RmtInf` (`VS:` / `SS:` / `KS:`, including Fio’s concatenated string and the older `/VS/` form) and, when those are absent, from `EndToEndId`, `InstrId` and `PmtInfId`.
- **MT940 (STA)** — SWIFT tags, with or without a `{1:}{2:}{4:` envelope. Fio `:86:` subfields when the account bank code is `2010`. Other banks keep `:86:` as the message.

Registration order is CAMT.053, MT940, GPC. `config/bank-statements.php` replaces the list.

## Banks

| Bank | What is implemented |
|---|---|
| Fio | GPC layout, CAMT symbol string, MT940 `:86:` and pohybID as `externalId` |
| ČBA / others | CAMT.053.001.02 and the standard GPC layout. A different GPC or `:86:` dialect waits for a sample |

## Known limits

- No real Moneta or Fio statement was available. Fixtures in `tests/fixtures/` follow the official documents and use account `2000000018/2010` and counter-account `1000000005/0100`.
- GPC `externalId` is null. CAMT uses `AcctSvcrRef`. Fio MT940 uses the id after `//`.
- GPC is CZK only. Two-digit years use 1970–2069.
- CAMT versions other than `001.02` are rejected. The ISO XSD is not in the repository, so fixture validation against the schema is skipped until `xsd/camt.053.001.02.xsd` is added.
- `Bank::parse()` needs `sloukapetr/bank-core-laravel-package` `dev-main` until that package is on Packagist at `1.0.0` and this constraint can move back to `^1.0`.

## Install

See `README.md`. Publish `bank-statements-config` for the parser list.
