# Úkoly – bank-statements-laravel-package

Jeden úkol = jeden soubor `.ai/tasks/NNN-nazev.md` = jeden commit. Části: Cíl, Kontext, Kroky, Nedělat, Hotovo když, Ruční kroky pro Petra, Po dokončení.

V Cursoru: *„Udělej úkol @.ai/tasks/NNN-….md“*. Dělej jen to, co je v zadání; další nálezy napiš do shrnutí. Necommituj.

Stavy: `todo` · `doing` · `done` · `blocked`

| # | Úkol | Stav |
|---|------|------|
| 001 | Kostra repa, závislost na `bank-core-laravel-package`, dokumentace formátů, anonymizace vzorků | blocked (čeká na `bank-core-laravel-package` 1.0.0 a vzorky od Petra) |
| 002 | GPC (ABO) parser | todo (po 001) |
| 003 | CAMT.053 parser | todo (po 001) |
| 004 | MT940 parser | todo (po 001) |
| 005 | Autodetekce, registrace do jádra, kontrola na všech vzorcích | todo (po 002–004) |
| 006 | Vydání 1.0.0 | todo (po 005) |

Pořadí: 001 → 002, 003, 004 (libovolně) → 005 → 006.
