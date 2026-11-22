# Formáty výpisů – zdroje a ověřená fakta

Sepsal Claude 20. 11. 2026. Zdroj pravdy jsou **oficiální dokumenty bank a ČBA** (uložit do této složky, viz ruční kroky v úkolu 001) a **reálné vzorky** v `.ai/samples/` (mimo git). Co tu není potvrzené dokumentem nebo vzorkem, je označené **OVĚŘIT**. Nevymýšlet.

## Přehled
| Formát | Oficiální popis | Soubor v této složce |
|---|---|---|
| GPC (ABO) – věty 074, 075 | Není jednotná norma. Popis dávají banky. Pro Fio: dokumentace Fio API, kap. 5.3.1.3 (GPC). Další banky: dokument „formát GPC/ABO výpisu“ z jejich internetového bankovnictví (dodá Petr se vzorkem). | `fio-API_Bankovnictvi.pdf`, `<banka>-gpc.pdf` |
| CAMT.053 (ISO 20022) | Národní standard ČBA „Elektronický výpis z účtu – národní formát XML – Česká republika“, verze 2018: https://www.cbaonline.cz/journal_files_storage/633-standard-xml-statement-cba-c-25-cz-v2018-ext-web.pdf ; banky z něj vycházejí (např. KB: https://mojebanka.kb.cz//file/cs/KB-podminky_format_XML_vypis.pdf). ISO 20022 katalog a XSD: https://www.iso20022.org (Message Definition Report, `camt.053.001.xx.xsd`). Fio: kap. 5.3.1.8–9 (ČBA XML a SBA XML, obojí `camt.053.001.02`). | `cba-camt053-v2018.pdf`, `kb-xml-vypis.pdf`, `xsd/camt.053.001.02.xsd` (+ další verze podle vzorků) |
| MT940 (STA) | SWIFT Standards MT, kategorie 9 (MT940) – placené, nepoužívat jako zdroj. Prakticky: popis od banky. Fio: kap. 5.3.1.7 (STA). | `fio-API_Bankovnictvi.pdf`, `<banka>-mt940.pdf` |

## GPC (ABO)
- Textový soubor s **pevnou délkou vět** (128 znaků + CRLF), kódování obvykle **windows-1250** (OVĚŘIT u každé banky ze vzorku; některé banky dávají UTF-8 nebo ASCII bez diakritiky).
- Věta `074` = hlavička výpisu (účet, název, počáteční a konečný zůstatek se znaménkem, obraty, číslo výpisu, datum). Věta `075` = pohyb (účet, protiúčet, číslo dokladu, částka v haléřích, **kód účtování**, VS, KS (s kódem banky protiúčtu), SS, datum splatnosti, zpráva/název, měna, datum zaúčtování).
- Kód účtování v 075: běžně `1` = debet, `2` = kredit, `4` = storno debetu, `5` = storno kreditu. **U některých bank se liší** (proto „dialekty“ podle banky). Přesné pozice polí a kódy převzít z dokumentace konkrétní banky, ne odsud.
- Některé banky přidávají doplňkové věty (např. `076`, `078`, `079` se zprávou, adresou, zahraničními údaji) – OVĚŘIT ve vzorcích, neznámé věty nesmí shodit parser (uložit do `raw`).
- Jeden soubor může obsahovat **víc výpisů** (víc `074`).
- Pozor: `https://www.fio.cz/docs/cz/struktura-abo.pdf` popisuje **vstupní** ABO soubor pro zadávání plateb, **ne výpis**.

## CAMT.053
- Kořen `Document/BkToCstmrStmt`, v něm `GrpHdr` a jeden nebo víc `Stmt` (jeden soubor může nést víc výpisů nebo účtů).
- `Stmt`: `Id`, `ElctrncSeqNb` / `LglSeqNb` (číslo výpisu), `FrToDt`, `Acct/Id/IBAN` (nebo `Othr/Id`), `Acct/Ccy`, `Bal` (kódy `OPBD` počáteční, `CLBD` konečný; `CdtDbtInd` určuje znaménko), `TxsSummry` (součty), `Ntry`.
- `Ntry`: `Amt@Ccy`, `CdtDbtInd` (`CRDT`/`DBIT`), `RvslInd` (storno), `Sts` (`BOOK`, …), `BookgDt/Dt`, `ValDt/Dt`, `AcctSvcrRef` (reference banky → `externalId`), `NtryDtls/TxDtls`: `Refs` (`EndToEndId`, `InstrId`…), `RltdPties` (`Dbtr`/`Cdtr`, `DbtrAcct`/`CdtrAcct`), `RltdAgts`, `RmtInf/Ustrd` (zpráva), `RmtInf/Strd/CdtrRefInf/Ref` (symboly).
- **Symboly:** národní standard ČBA určuje, kde jsou VS, KS a SS – převzít z dokumentu ČBA (kap. o mapování symbolů), ne odhadem. U Fio se od 6. 4. 2020 VS/KS/SS oddělují dvojtečkou (podle dokumentace Fio, kap. 5.3.1.8) – OVĚŘIT na vzorku.
- Verze: Fio a národní standard ČBA používají `camt.053.001.02`. Novější verze (`.04`–`.08`) mají jiný namespace, ale stejné jádro elementů; podporovat namespace podle vzorků od bank, ostatní verze jen tehdy, když bude vzorek.
- XML se načítá bezpečně: `LIBXML_NONET`, bez externích entit, limit velikosti souboru.

## MT940 (STA)
- Textový formát se značkami: `:20:` reference, `:25:` účet, `:28C:` číslo výpisu, `:60F:`/`:60M:` počáteční zůstatek (`C`/`D` + datum + měna + částka s **desetinnou čárkou**), `:61:` pohyb, `:86:` doplňující informace k pohybu, `:62F:`/`:62M:` konečný zůstatek, volitelně `:64:`.
- `:61:` = datum valuty (RRMMDD) + volitelně datum zaúčtování (MMDD) + `C`/`D`/`RC`/`RD` (storno) + částka + typ + reference.
- `:86:` nemá jednotný obsah – český obsah (VS, KS, SS, protiúčet, název, zpráva) se liší podle banky (u Fio podpole s `?` – OVĚŘIT na vzorku podle kap. 5.3.1.7). Neznámé části zůstanou ve zprávě.
- Soubor může mít úvodní blok `{1:…}{2:…}{4:` a koncový `-}` (SWIFT obálka), nebo jen značky. Kódování OVĚŘIT (windows-1250 / UTF-8).

## Jaké vzorky potřebujeme (dodá Petr)
Všechny do `.ai/samples/<banka>/` (složka je v `.gitignore`). Ideálně **stejné období** ve všech formátech, aby šlo porovnat výsledky.

| Banka | Formát | Období | Proč |
|---|---|---|---|
| Fio | GPC, ČBA XML (camt.053), SBA XML, STA (MT940), JSON | jeden měsíční výpis (např. říjen 2026) | základ všech tří parserů + porovnání s JSON z API (stejná ID pohybů?). Stáhne skript z úkolu 001 ve `fio-laravel-package` |
| Fio | GPC | výpis **bez pohybů** (pokud existuje) | hraniční případ |
| Moneta | GPC (nabízí `ABO_MMB`, `ABO_KB`, `ABO_IPB`), XML (camt.053) | stejný měsíc | druhá banka; dialekty GPC; párovat s JSON výpisem z Moneta API |
| KB nebo ČSOB (od zákazníka nebo z jiného tvého účtu) | camt.053 + GPC | jeden měsíc | třetí banka – podle ČBA standardu |
| jakákoli | MT940 od jiné banky než Fio | jeden měsíc | druhý dialekt `:86:` |

Ve výpisech by mělo být: příchozí a odchozí tuzemská platba s VS, platba kartou, poplatek, ideálně storno a platba v EUR / ze zahraničí. Ke každé bance stačí i PDF výpisu za stejné období (kontrola součtů ručně).
