# 002 – GPC (ABO) parser

## Cíl
Výpis ve formátu GPC (ABO) z kterékoli podporované banky se převede na `list<Statement>` jádra se správnými znaménky, symboly a zůstatky.

## Kontext
- `.ai/specs/formats/README.md`, sekce GPC a „Ověřeno na vzorcích“; popis pozic polí v dokumentaci konkrétní banky (`.ai/specs/formats/fio-API_Bankovnictvi.pdf` kap. 5.3.1.3, `<banka>-gpc.pdf`).
- Fixtures `tests/fixtures/gpc/*` a `*.expected.json` z úkolu 001.
- Banky se liší kódem účtování, umístěním KS/kódu banky protiúčtu a kódováním → dialekty.

## Kroky
1. `src/Support/Encoding.php` (detekce UTF-8, jinak windows-1250 → UTF-8 přes `iconv`), `LineReader` (CRLF i LF, prázdné řádky přeskočit, číslo řádku).
2. `src/Gpc/GpcParser.php` implementuje `StatementParser`:
   - `format()` = `gpc`,
   - `supports()`: první neprázdný řádek začíná `074` a má délku podle dokumentace (± konec řádku),
   - `parse()`: věta `074` začne nový `Statement`, věty `075` pohyby, ostatní věty do `raw` posledního pohybu,
   - pozice polí jako konstanty s odkazem na kapitolu dokumentace.
3. `src/Gpc/Dialects/GpcDialect.php` (rozhraní: kód účtování → směr a storno, rozbor pole KS/kód banky, kódování) a `StandardDialect`; další dialekty jen pro banky, kde vzorek nebo dokumentace ukáže rozdíl (název podle banky, např. `FioDialect`). Výběr dialektu podle kódu banky účtu z `074`/`075`, jinak standard.
4. Mapování na jádro: znaménko podle kódu účtování (debet záporný), `isReversal` u storna, `bookedOn` = datum zaúčtování, `valueOn` = datum splatnosti/valuty, protiúčet `prefix-číslo` + kód banky, symboly přes `Symbols::normalize()`, `message` = zpráva/název z `075`, `externalId` jen pokud dokumentace banky potvrdí jedinečné ID (jinak `null`; uveď do shrnutí), `raw` = rozparsovaná pole.
5. Zůstatky z `074` se znaménkem, `creditsMinor`/`debitsMinor` z obratů v `074`.
6. README: tabulka podporovaných bank (dialektů).

## Nedělat
- Autodetekci mezi formáty a registraci (005).
- Kontrolu zůstatků v parseru.

## Hotovo když (`composer test`)
- Každá GPC fixture odpovídá `.expected.json`; `isBalanced()` a `transactionsMatchTotals()` true.
- Soubor se dvěma výpisy → dva `Statement`.
- Výpis bez pohybů → `Statement` s prázdným seznamem.
- Diakritika z windows-1250 je v UTF-8 správně (test na konkrétní znaky „ěščřžýáíéůú“).
- Poškozená věta (krátká) → `InvalidStatement` s číslem řádku, zpráva bez obsahu řádku.
- `supports()` je false pro CAMT, MT940, PDF a prázdný řetězec.
- `composer validate --strict` a `vendor/bin/pint --test` projdou.

## Po dokončení
Stav do `.ai/tasks/README.md`, CHANGELOG, shrnutí (vč. zjištění o `externalId` v GPC), necommitovat.

## Zpráva pro Clauda
_Doplněno zpětně 18. 12. 2026._
- **Stav:** done
- **Co je hotové:** Výpis ve formátu GPC (ABO) z kterékoli podporované banky se převede na list<Statement> jádra se správnými znaménky, symboly a zůstatky.
- **Odchylky:** nesoulad — stav v README je done, commit `^002:` v gitu není (doplněno zpětně)
- **Commit:** nenalezen
