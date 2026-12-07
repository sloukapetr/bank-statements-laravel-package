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
| Moneta | GPC (`ABO_MMB`, `ABO_KB`, `ABO_IPB`), XML (camt.053), PDF | jeden měsíční výpis | **první a zatím jediný reálný vzorek** (Petr nemá účet u Fio, 22. 11. 2026) |
| Fio | GPC, ČBA XML (camt.053), SBA XML, STA (MT940), JSON | jeden měsíční výpis | až bude token nebo výpis od zákazníka; do té doby fixtures podle dokumentace Fio |
| Moneta | GPC | výpis **bez pohybů** (pokud existuje) | hraniční případ |
| KB nebo ČSOB (od zákazníka nebo z jiného tvého účtu) | camt.053 + GPC | jeden měsíc | třetí banka – podle ČBA standardu |
| jakákoli | MT940 od jiné banky než Fio | jeden měsíc | druhý dialekt `:86:` |

Ve výpisech by mělo být: příchozí a odchozí tuzemská platba s VS, platba kartou, poplatek, ideálně storno a platba v EUR / ze zahraničí. Ke každé bance stačí i PDF výpisu za stejné období (kontrola součtů ručně).

## Ověřeno na vzorcích (7. 12. 2026)

`.ai/samples/` je prázdné (jen prázdná složka `fio/`). Reálný výpis Monety ani Fio v repu není. Fixtures v `tests/fixtures/` jsou **podle dokumentace**, účet `2000000018/2010`, protiúčet `1000000005/0100`. Zdroj: `tests/fixtures/<formát>/README.source.md`.

| Banka | Formát | Zjištění |
|---|---|---|
| Fio | GPC | podle dokumentace, kap. 5.3.1.3. Windows-1250, CRLF, věta 128 znaků + CRLF. Kódy 1/2/4/5. Pole KS `0020100558` v příkladu = banka `2010` + KS `0558` (dvě vodící nuly, 4 číslice banky, 4 číslice KS). Znaménko obratu je značka sloupce, číslice jsou absolutní (příklad 195,00 + 1,01 − 1,00 = 195,01). Vlastní kód banky ve větě 074 není. |
| Fio | CAMT.053 | podle dokumentace, kap. 5.3.1.9, namespace `camt.053.001.02`. Od 6. 4. 2020 symboly `VS:…SS:…KS:…`, dřív `/VS/…/SS/…/KS/…`. Dokument neříká, ve kterém elementu řetězec leží. |
| ČBA | CAMT.053 | podle standardu 2018, kap. 7.3: `RmtInf/Strd/CdtrRefInf/Ref` začíná `VS:`, `SS:` nebo `KS:`. Dřívější umístění TPS: `EndToEndId`, `InstrId`, `PmtInfId`. |
| KB | CAMT.053 | PDF potvrzuje `camt.053.001.02` a symboly v `EndToEndId` (`VS…`), `InstrId` (`KS…`), `PmtInfId` (`SS…`). Vlastní fixture KB není. |
| Fio | MT940 | podle dokumentace, kap. 5.3.1.7. UTF-8, obálka `{1:}{2:}{4:` / `-}`, `:25:` je IBAN, `:86:` má podpole `?` (010 tuzemsko, 020 zahraničí, 030 ostatní). `//` za `:61:` je pohybID. Text u `:62a:` říká „počáteční stav“, příklady ho používají jako konečný. |

Body označené OVĚŘIT výše zůstávají otevřené: žádný reálný vzorek je nepotvrdil. Dokumentace Fio odpovídá na kódování GPC (Windows-1250) a MT940 (UTF-8) a na tvar `:86:`, ale jen jako popis, ne jako soubor z banky.

Chybí v `.ai/specs/formats/`: `xsd/camt.053.001.02.xsd`, `<banka>-gpc.pdf` a `<banka>-mt940.pdf` jiných bank než Fio. PDF Fio, ČBA a KB na disku jsou.
