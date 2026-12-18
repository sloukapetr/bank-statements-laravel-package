# 001 – Kostra repa, závislost na `bank-core-laravel-package`, dokumentace formátů, anonymizace vzorků

Stav: done

## Cíl
Funkční kostra balíčku, oficiální popisy formátů v repu a anonymizované fixture soubory, na kterých budou stát parsery 002–004.

## Kontext
- Repo je nové (`C:\Users\slouka\bank-statements-laravel-package`). Už v něm je `.ai/` (pravidla, `specs/formats/README.md`, úkoly), `.cursor/`, `AGENTS.md`, `CHANGELOG.md`, `RELEASE_CHECKLIST.md`, CI, `.gitignore` (ignoruje `.ai/samples/`), `.gitattributes` (`tests/fixtures/** -text`). Neměň je.
- Vzor: `C:\Users\slouka\bank-core-laravel-package` (composer, `phpunit.xml`, `pint.json`, `LICENSE`).
- Anonymizace podle `.ai/rules/package.md` („Bezpečnost a data“). GPC má pevnou šířku vět: nahrazený text musí mít stejnou délku.

## Kroky
1. `composer.json`: `name: sloukapetr/bank-statements-laravel-package`, popis „Czech bank statement parsers (GPC/ABO, CAMT.053, MT940) for sloukapetr/bank-core-laravel-package.“, `require`: `php: ^8.3`, `ext-dom`, `ext-libxml`, `ext-iconv`, `ext-mbstring`, `illuminate/support: ^13.0`, `sloukapetr/bank-core-laravel-package: ^1.0`; `require-dev`: `orchestra/testbench: ^11.0`, `laravel/pint: ^1.0`; autoload `SloukaPetr\\BankStatements\\`; provider `SloukaPetr\\BankStatements\\BankStatementsServiceProvider`; skripty `test`, `lint`.
2. Prázdný `BankStatementsServiceProvider`, `phpunit.xml`, `pint.json`, `LICENSE`, `tests/TestCase.php`, test načtení provideru.
3. Zkontroluj, že v `.ai/specs/formats/` jsou dokumenty z ručního kroku 1. Chybějící vypiš do shrnutí.
4. Projdi `.ai/samples/` a pro každou banku a formát (Petr zatím dodá **Monetu**; Fio nemá – pro Fio připrav fixture GPC, ČBA XML a STA ručně podle příkladů a popisu v `fio-API_Bankovnictvi.pdf`, kap. 5.3.1.3, 5.3.1.7–9, se zdrojem v `*.source.md` a v tabulce „Ověřeno na vzorcích“ je označ „podle dokumentace“):
   - zjisti kódování, konce řádků, délku vět (GPC), verzi a namespace (CAMT), obálku a tvar `:86:` (MT940),
   - doplň do `.ai/specs/formats/README.md` sekci „Ověřeno na vzorcích (datum)“ – tabulka banka × formát × zjištění (bez skutečných dat), a odškrtni body OVĚŘIT, které vzorek potvrdil.
5. Napiš lokální skript `tools/anonymize.php` (není součástí balíčku, `export-ignore` přidej do `.gitattributes` jen pro `/tools`) a vytvoř anonymizované kopie do `tests/fixtures/{gpc,camt,mt940}/<banka>-<obdobi>.<ext>` podle pravidel. Součty v hlavičce nech platné.
6. Ke každé fixture `tests/fixtures/<formát>/<soubor>.expected.json`: číslo výpisu, období, zůstatky, obraty, počet pohybů, 2–3 kontrolní pohyby (částka se znaménkem, VS, protiúčet). Hodnoty z anonymizovaného souboru, ověřené ručně proti PDF výpisu.

## Nedělat
- Žádné parsery (002–004).
- Nic z `.ai/samples/` do gitu.

## Hotovo když
- `composer validate --strict`, `composer test`, `vendor/bin/pint --test` projdou.
- `git status` neukazuje `.ai/samples/`; `grep` skutečného čísla účtu a jmen ze vzorků v `tests/fixtures/` nic nenajde (výsledek do shrnutí).
- Ke každé fixture existuje `.expected.json`.

## Ruční kroky pro Petra
1. **Dokumentace formátů** (PowerShell):
   ```powershell
   cd C:\Users\slouka\bank-statements-laravel-package\.ai\specs\formats
   Invoke-WebRequest https://www.fio.cz/docs/cz/API_Bankovnictvi.pdf -OutFile fio-API_Bankovnictvi.pdf
   Invoke-WebRequest https://www.cbaonline.cz/journal_files_storage/633-standard-xml-statement-cba-c-25-cz-v2018-ext-web.pdf -OutFile cba-camt053-v2018.pdf
   Invoke-WebRequest https://mojebanka.kb.cz//file/cs/KB-podminky_format_XML_vypis.pdf -OutFile kb-xml-vypis.pdf
   ```
   XSD `camt.053.001.02.xsd` stáhni z katalogu ISO 20022 (https://www.iso20022.org, Message Definitions → camt.053) do `xsd/`. Popis GPC a MT940 od dalších bank (Moneta, KB, ČSOB…) najdeš v jejich internetovém bankovnictví u formátů výpisů – ulož jako `<banka>-gpc.pdf`, `<banka>-mt940.pdf`.
2. **Vzorky** do `C:\Users\slouka\bank-statements-laravel-package\.ai\samples\<banka>\`: teď **Moneta** – jeden měsíční výpis ve všech variantách ABO/GPC (`ABO_MMB`, `ABO_KB`, `ABO_IPB`), XML (camt.053) a PDF do `moneta\`. Fio, KB/ČSOB a MT940 jiné banky doplníš, až budou (od zákazníků, s jejich souhlasem a před uložením do `.ai/samples/` mimo git).
3. Na GitHubu založ repo `sloukapetr/bank-statements-laravel-package` a nastav `origin`.

## Po dokončení
Stav do `.ai/tasks/README.md`, shrnutí, necommitovat.

## Zpráva pro Clauda
_Doplněno zpětně 18. 12. 2026._
- **Stav:** done
- **Co je hotové:** Funkční kostra balíčku, oficiální popisy formátů v repu a anonymizované fixture soubory, na kterých budou stát parsery 002–004.
- **Odchylky:** nesoulad — stav v README je done, commit `^001:` v gitu není (doplněno zpětně)
- **Commit:** nenalezen
