# 005 – Autodetekce, registrace do jádra, kontrola na všech vzorcích

## Cíl
Aplikace zavolá `Bank::parse($obsah)` a dostane výpisy bez ohledu na formát. Parsery jsou ověřené na všech vzorcích od Petra.

## Kontext
- Jádro: `Bank::parsers()->register()`, `Bank::parse()` vybírá první parser, jehož `supports()` vrátí true.
- Pořadí registrace: CAMT → MT940 → GPC (od nejpřísnější detekce).

## Kroky
1. `BankStatementsServiceProvider::boot()`: registrace tří parserů do jádra (přes `callAfterResolving`, ať nezáleží na pořadí providerů). Config `bank-statements.parsers` (seznam tříd) pro vypnutí nebo přidání parseru v aplikaci.
2. Test: každá fixture přes `Bank::parse()` → správný formát a stejný výsledek jako přímé volání parseru.
3. Test: PDF, CSV, ISDOC XML, prázdný soubor, UTF-8 BOM před GPC → buď správný parser (BOM), nebo `UnsupportedStatementFormat`.
4. Lokální příkaz pro ověření (jen `tools/`, ne v balíčku): `php tools/check-samples.php` projde `.ai/samples/**` a vypíše tabulku soubor × formát × počet výpisů × `isBalanced` × `transactionsMatchTotals`. Výsledek do shrnutí (bez skutečných dat).
5. README: použití `Bank::parse()`, tabulka formátů a bank.

## Hotovo když
- `composer test`, `composer validate --strict`, `vendor/bin/pint --test` projdou.
- Tabulka z kroku 4 je ve shrnutí a všechny vzorky, které banka vydala jako konzistentní, mají `isBalanced = true`.
- Porovnání Moneta: pohyby stejného výpisu z GPC (všech variant) a XML mají stejné částky a VS; do shrnutí napiš, zda se shoduje reference banky s `entryReference` z Moneta API (pokud máš JSON výpis z API) – to rozhoduje o deduplikaci API vs. výpis v aplikaci. Stejné porovnání pro Fio až s reálnými vzorky.

## Po dokončení
Stav do `.ai/tasks/README.md`, CHANGELOG, shrnutí, necommitovat.

## Zpráva pro Clauda
_Doplněno zpětně 18. 12. 2026._
- **Stav:** done
- **Co je hotové:** Aplikace zavolá Bank::parse($obsah) a dostane výpisy bez ohledu na formát. Parsery jsou ověřené na všech vzorcích od Petra.
- **Odchylky:** nesoulad — stav v README je done, commit `^005:` v gitu není (doplněno zpětně)
- **Commit:** nenalezen
