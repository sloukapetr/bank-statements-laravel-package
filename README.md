# bank-statements-laravel-package

Czech bank statement parsers for [sloukapetr/bank-core-laravel-package](https://github.com/sloukapetr/bank-core-laravel-package). A file in GPC (ABO), CAMT.053 or MT940 (STA) becomes a list of `Statement` objects. The package registers the parsers into `Bank::parsers()`.

It does not store files, pair payments, or call a bank.

## Installation

`sloukapetr/bank-core-laravel-package` is not on Packagist yet. This package requires `dev-main` (the `1.0.x-dev` alias). `^1.0` does not resolve while Composer’s `minimum-stability` is `stable` and the core checkout is `dev-main`.

```json
{
    "repositories": [
        {
            "type": "path",
            "url": "../bank-core-laravel-package",
            "options": { "symlink": true }
        }
    ],
    "require": {
        "sloukapetr/bank-statements-laravel-package": "dev-main",
        "sloukapetr/bank-core-laravel-package": "dev-main"
    }
}
```

Laravel discovers `SloukaPetr\BankStatements\BankStatementsServiceProvider`.

Publish the parser list:

```bash
php artisan vendor:publish --tag=bank-statements-config
```

`config/bank-statements.php` lists the parser classes. Replace the list to turn a parser off or add one. Detection order is CAMT.053, then MT940, then GPC.

## Usage

```php
use SloukaPetr\Bank\Facades\Bank;

$statements = Bank::parse(file_get_contents($path));
```

`supports()` looks at the start of the file and does not use the extension. A UTF-8 BOM before a GPC file is ignored. PDF, CSV, ISDOC and an empty file throw `UnsupportedStatementFormat`.

Amounts are integers in minor units (`MinorAmount` or GPC hellers). A credit is positive and a debit is negative. `Statement::isBalanced()` and `transactionsMatchTotals()` belong to bank-core; this package only fills the figures.

## Formats

| Format | `format()` | Recognition |
|---|---|---|
| CAMT.053 | `camt.053` | `urn:iso:std:iso:20022:tech:xsd:camt.053.` and `BkToCstmrStmt` in the first 2 KB |
| MT940 / STA | `mt940` | `:20:`, `:25:` and `:60F:` or `:60M:` in the first 2 KB |
| GPC (ABO) | `gpc` | first non-empty line starts with `074` and is 128 characters |

Supported CAMT.053 namespace version: `001.02` (ČBA 2018, Fio, KB). Another version throws `UnsupportedStatementFormat`.

| Bank | GPC | CAMT.053 | MT940 |
|---|---|---|---|
| Fio (`2010`) | `StandardDialect`. Fio API kap. 5.3.1.3 is the layout this dialect implements. | Symbol string `VS:…SS:…KS:…` and the older `/VS/…/SS/…/KS/…` (kap. 5.3.1.9), plus the ČBA `Ref` fields. | `FioField86` when `:25:` is a Czech IBAN or `account/2010`. `:86:` subfields `?00`…`?33`. `externalId` is the pohybID after `//`. |
| Any other | Same `StandardDialect` until a sample shows a difference. | ČBA 2018 `Ref` prefixes `VS:` / `SS:` / `KS:`. Legacy `EndToEndId`, `InstrId`, `PmtInfId` when the whole value is the symbol. | `GenericField86`: the whole `:86:` is the message. `externalId` is null. |

GPC does not contain the account’s own bank code. `new GpcParser('2010')` sets it and builds the IBAN. Without that argument `AccountRef::$bankCode` stays null. The counterparty bank code is in record `075`, bytes 72–81.

## Identifiers

| Format | `externalId` |
|---|---|
| GPC | `null`. The document number is not described as a unique movement id. It is kept in `raw['documentNumber']`. |
| CAMT.053 | `AcctSvcrRef` |
| MT940, Fio | the bank reference after `//` in `:61:` (pohybID) |
| MT940, other banks | `null` (the reference stays in `raw['bankReference']`) |

## Limits

- One GPC statement is in CZK (`0203`). Fio’s GPC chapter is the crown statement.
- Two-digit years use 1970–2069. The Fio PDF does not name the century.
- On a GPC movement, bytes 123–128 are `bookedOn` and bytes 92–97 are `valueOn`. Fio labels both as the due date; `000000` in the value field falls back to the booking date.
- CAMT status `PDNG` is pending. `BOOK` and any other code, including `INFO`, are booked. The original code is in `raw['status']`.
- An entry with several `TxDtls` keeps the entry amount and the first detail. The count is `raw['txDetailsCount']`.
- MT940 pages that share `:28C:` statement number and account are one `Statement`. `:62F:` / `:62M:` is the closing balance.
- XML is loaded with `LIBXML_NONET`, without a document type, and rejected above 20 MB.
- Error text names the line or the XML path and the field. It does not include the line or a counterparty name.

Fixtures under `tests/fixtures/` were built from the Fio and ČBA documents, not from a bank file. `.ai/samples/` stays empty of real statements.
