# 003 – CAMT.053 parser

## Cíl
XML výpis CAMT.053 (národní formát ČBA a jeho bankovní varianty) se převede na `list<Statement>` jádra včetně symbolů a reference banky.

## Kontext
- `.ai/specs/formats/README.md`, sekce CAMT.053; národní standard ČBA `.ai/specs/formats/cba-camt053-v2018.pdf` (mapování symbolů, kódy transakcí), `kb-xml-vypis.pdf`, Fio kap. 5.3.1.8–9, XSD v `xsd/`.
- Fixtures `tests/fixtures/camt/*` a `*.expected.json`.

## Kroky
1. `src/Support/SafeXml.php`: načtení přes `DOMDocument` s `LIBXML_NONET | LIBXML_NOCDATA`, bez `LIBXML_NOENT`, odmítnutí `<!DOCTYPE`, limit 20 MB; chyba → `InvalidStatement`.
2. `src/Camt/Camt053Parser.php`:
   - `format()` = `camt.053`,
   - `supports()`: v prvních 2 kB je `urn:iso:std:iso:20022:tech:xsd:camt.053.` a `BkToCstmrStmt`,
   - namespace verze čti z dokumentu a pracuj přes XPath s registrovaným prefixem (ne natvrdo `.001.02`); podporované verze = ty, které jsou ve vzorcích, ostatní → `UnsupportedStatementFormat`.
   - Každý `Stmt` → `Statement`: číslo (`LglSeqNb`, jinak `ElctrncSeqNb`, jinak `Id`), období `FrToDt`, účet (`IBAN` → `AccountRef` přes `Iban::toCzech()`; `Othr/Id`), měna, `OPBD`/`CLBD` se znaménkem podle `CdtDbtInd`, obraty z `TxsSummry` (když chybí, spočítat z pohybů a zapsat do `raw`, že jde o dopočet).
   - Každý `Ntry` → `Transaction`: částka `Amt` přes `MinorAmount::fromDecimal()`, znaménko z `CdtDbtInd`, `isReversal` z `RvslInd`, status (`BOOK` → booked, `PDNG` → pending), `bookedOn` z `BookgDt`, `valueOn` z `ValDt`, `externalId` = `AcctSvcrRef`, protistrana podle směru (`Dbtr`/`DbtrAcct` u příjmu, `Cdtr`/`CdtrAcct` u výdaje; IBAN i `Othr/Id`), zpráva `RmtInf/Ustrd` (spojit víc výskytů mezerou), symboly podle standardu ČBA a dialektu banky (`src/Camt/SymbolExtractor.php`), `type` = kód transakce (`BkTxCd`), `raw` = vybrané hodnoty jako pole (ne celé XML).
   - `Ntry` s více `TxDtls` (souhrnné pohyby): částka z `Ntry`, detaily z prvního `TxDtls`, počet do `raw` (do shrnutí, pokud se ve vzorcích vyskytne).
3. Test validace fixture proti XSD (jen v testech, ne v parseru).

## Nedělat
- Autodetekci a registraci (005). camt.052 a camt.054.

## Hotovo když (`composer test`)
- Každá CAMT fixture odpovídá `.expected.json`; `isBalanced()` a `transactionsMatchTotals()` true.
- Symboly VS/KS/SS se načtou podle standardu ČBA i dialektu Fio (test na obě varianty, pokud jsou ve vzorcích).
- XML s `<!DOCTYPE>` nebo externí entitou → `InvalidStatement`, bez síťového přístupu.
- Soubor se dvěma `Stmt` → dva výpisy.
- `supports()` false pro GPC, MT940, jiné XML (např. ISDOC) a prázdný řetězec.
- `composer validate --strict` a `vendor/bin/pint --test` projdou.

## Po dokončení
Stav do `.ai/tasks/README.md`, CHANGELOG, shrnutí, necommitovat.

## Zpráva pro Clauda
_Doplněno zpětně 18. 12. 2026._
- **Stav:** done
- **Co je hotové:** XML výpis CAMT.053 (národní formát ČBA a jeho bankovní varianty) se převede na list<Statement> jádra včetně symbolů a reference banky.
- **Odchylky:** nesoulad — stav v README je done, commit `^003:` v gitu není (doplněno zpětně)
- **Commit:** nenalezen
