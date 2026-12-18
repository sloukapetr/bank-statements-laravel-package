# 004 – MT940 parser

## Cíl
Výpis MT940 (STA) se převede na `list<Statement>` jádra; české údaje z `:86:` (VS, KS, SS, protiúčet, zpráva) se rozeberou podle banky.

## Kontext
- `.ai/specs/formats/README.md`, sekce MT940; Fio kap. 5.3.1.7, `<banka>-mt940.pdf`.
- Fixtures `tests/fixtures/mt940/*` a `*.expected.json`.

## Kroky
1. `src/Mt940/Mt940Parser.php`:
   - `format()` = `mt940`,
   - `supports()`: obsahuje `:20:` a `:25:` a `:60F:` nebo `:60M:` v prvních 2 kB (případně po SWIFT obálce `{1:`),
   - tokenizace na značky (víceřádková pole spojit), obálka `{1:…}{2:…}{4:` a `-}` se odstraní,
   - zůstatky `:60F:/:60M:` a `:62F:/:62M:` (`C`/`D`, datum RRMMDD, měna, částka s desetinnou čárkou),
   - `:61:` → datum valuty, volitelné datum zaúčtování (MMDD, přechod roku!), `C`/`D`/`RC`/`RD`, částka, typ, reference,
   - `:86:` → `src/Mt940/Field86/Field86Parser.php` (rozhraní) + `GenericField86` (celý text do `message`, z textu vytáhne `VS:`, `KS:`, `SS:` jen pokud jsou ve tvaru, který potvrdí vzorek) + dialekty bank podle vzorků (např. `FioField86` s podpoli `?..`),
   - obraty spočítat z pohybů (MT940 je nemá povinné), do `raw` poznámka o dopočtu.
2. Dialekt `:86:` se vybere podle kódu banky z `:25:` (pokud tam je), jinak obecný.
3. `externalId`: reference banky z `:61:` jen pokud dokumentace banky potvrdí jedinečnost, jinak `null` (do shrnutí).

## Nedělat
- Autodetekci a registraci (005). MT942.

## Hotovo když (`composer test`)
- Každá MT940 fixture odpovídá `.expected.json`; `isBalanced()` true.
- Storno (`RC`/`RD`) → `isReversal` a správné znaménko.
- Datum zaúčtování přes přelom roku (`:61:261231…0102`) dává rok + 1.
- Víc výpisů v souboru → víc `Statement`.
- `supports()` false pro GPC, CAMT, PDF a prázdný řetězec.
- `composer validate --strict` a `vendor/bin/pint --test` projdou.

## Po dokončení
Stav do `.ai/tasks/README.md`, CHANGELOG, shrnutí, necommitovat.

## Zpráva pro Clauda
_Doplněno zpětně 18. 12. 2026._
- **Stav:** done
- **Co je hotové:** Výpis MT940 (STA) se převede na list<Statement> jádra; české údaje z :86: (VS, KS, SS, protiúčet, zpráva) se rozeberou podle banky.
- **Odchylky:** nesoulad — stav v README je done, commit `^004:` v gitu není (doplněno zpětně)
- **Commit:** nenalezen
