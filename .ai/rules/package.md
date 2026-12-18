# Pravidla pro vývoj balíčku bank-statements-laravel-package

Balíček: `sloukapetr/bank-statements-laravel-package`, namespace `SloukaPetr\BankStatements`. Parsery bankovních výpisů **GPC (ABO)**, **CAMT.053** a **MT940 (STA)**. Každý parser vrací `Statement` z jádra `sloukapetr/bank-core-laravel-package`; service provider je zaregistruje do `Bank::parsers()`.

Podpora: PHP `^8.3` (ext-dom, ext-libxml, ext-iconv, ext-mbstring), Laravel 13 (`illuminate/support: ^13.0`, `orchestra/testbench: ^11.0`), `sloukapetr/bank-core-laravel-package: ^1.0`. CI na PHP 8.3 a 8.5. Vydané verze: `1.0.0`. SemVer.

Rozhodnutí Petra (20. 11. 2026): **vlastní parsery**, žádná závislost na cizích parserech výpisů (např. `webwingscz/bank-statements` jen jako inspirace, kód nekopírovat).

## Zdroje pravdy
- `.ai/specs/formats/README.md` – přehled formátů, odkazy na oficiální popisy a seznam vzorků.
- Oficiální dokumenty v `.ai/specs/formats/` (ČBA standard camt.053, dokumentace bank, XSD).
- Reálné vzorky v `.ai/samples/<banka>/` (mimo git). Anonymizované kopie v `tests/fixtures/<formát>/<banka>-*.{gpc,xml,sta}`.
- Co v nich není, nevymýšlej. Napiš otázku do shrnutí.

## Struktura (drž se jí)
- `src/Gpc/GpcParser.php` + `src/Gpc/Dialects/*` (rozdíly bank: kódy účtování, pozice symbolů, kódování; výchozí `StandardDialect`, dialekt podle kódu banky z věty 074 nebo z volby)
- `src/Camt/Camt053Parser.php` (+ pomocné třídy pro symboly a strany)
- `src/Mt940/Mt940Parser.php` + `src/Mt940/Field86/*` (rozbor `:86:` podle banky)
- `src/Support/` – `Encoding` (detekce a převod windows-1250 → UTF-8), `LineReader`, `SafeXml` (bezpečné načtení XML)
- `src/BankStatementsServiceProvider.php` – registrace parserů do jádra v pořadí CAMT → MT940 → GPC
- `tests/` – testy na fixture soubory, `tests/fixtures/` byte-přesně (`.gitattributes` má `-text`)

## Pravidla parsování
- Výstup vždy `list<Statement>` (jeden soubor může nést víc výpisů). Pohyby jako `Transaction` z jádra: částka v haléřích **se znaménkem**, směr, `isReversal`, symboly přes `Symbols::normalize()`, `externalId` jen když ho formát spolehlivě nese (CAMT `AcctSvcrRef`; u GPC a MT940 jen tam, kde to dokumentace banky potvrdí), jinak `null`.
- Částky převádět z textu (`MinorAmount::fromDecimal()` nebo celé haléře z GPC), nikdy přes `float`.
- Kontrolu zůstatků **nedělá parser**, jen naplní `opening`, `closing`, `credits`, `debits`. Ověřuje jádro (`isBalanced()`, `transactionsMatchTotals()`) a aplikace.
- `supports()` je rychlé (prvních pár set bajtů), nikdy nevyhazuje výjimku a nepoužívá příponu souboru.
- Chyby: `InvalidStatement` z jádra s číslem řádku (GPC, MT940) nebo cestou v XML (CAMT). Zpráva nesmí obsahovat celý řádek se jménem nebo číslem účtu protistrany – jen číslo řádku, typ věty a pole.
- Neznámé věty/elementy nesmí shodit parser: uložit do `raw`.
- XML: `LIBXML_NONET`, žádné externí entity, žádné `LIBXML_NOENT`, odmítnout soubor nad 20 MB.
- Kódování: výstup vždy UTF-8. Vstup GPC/MT940 detekovat (platné UTF-8 → beze změny, jinak windows-1250 přes `iconv`).

## Bezpečnost a data
- Do gitu nikdy nesmí jít skutečné výpisy. `.ai/samples/` je v `.gitignore`. Fixtures anonymizovat: vlastní účet `2000000018/2010`, protiúčty `1000000005/0100` atd., IBAN dopočítat, jména „Firma A s.r.o.“, zprávy „Platba 1“. **Zachovat délky polí** (GPC je pevná šířka) a součty (upravit hlavičku, aby výpis seděl).
- Žádné logování obsahu výpisů.

## Co balíček nedělá
- Žádné migrace, modely, UI, ukládání souborů ani párování. CSV výpisy ne (řeší aplikace v rámci importů).
- Žádné HTTP volání.

## Testy
- Po každé změně `composer test` a `vendor/bin/pint --test`. PHPUnit styl `test_…`, Orchestra Testbench.
- Každý fixture soubor má test: počet výpisů, číslo, období, zůstatky, počet pohybů, `isBalanced()` a `transactionsMatchTotals()` true (pokud výpis od banky sedí), kontrola 2–3 konkrétních pohybů (částka se znaménkem, VS, protiúčet, storno).

## Vydání
- Postup v `RELEASE_CHECKLIST.md`, release notes `RELEASE_NOTES_vX.Y.Z.md`. Necommituj a netaguj. To dělá Petr.

## Zpráva pro Clauda
- Po dokončení úkolu, nebo když se zastavíš, připiš na konec jeho souboru `.ai/tasks/NNN-*.md` sekci `## Zpráva pro Clauda` a dej ji do commitu úkolu (při zastavení do commitu `NNN: zastaveno – zpráva pro Clauda`, jen soubor zadání, a push).
- Obsah v bodech, krátce: **stav** (hotovo / zastaveno), **co je hotové**, **odchylky** od zadání nebo návrhu a proč, **otázky pro Petra**, **nové chyby** (`BNNN`), **commit** (hash).
- Claude zprávu čte sám při kontrole bloku. Petr nic nepřeposílá.
