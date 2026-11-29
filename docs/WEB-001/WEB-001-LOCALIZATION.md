# WEB-001 – Lokalizácia

## Jazykové verzie

| Jazyk | Hlavná stránka | Návod | Spevníky | Screenshoty | Sekcie | Obrázky | FAQ | Karty funkcií |
|---|---|---|---|---:|---:|---:|---:|---:|
| SK | `/index.html` | `/navod.html` | `/rodic-zbor.html` | `/img/navod/` | 18 | 21 | 12 | 16 |
| CZ | `/cs/index.html` | `/cs/navod.html` | `/cs/rodic-zbor.html` | `/img/navod/cs/` | 18 | 21 | 12 | 16 |
| PL | `/pl/index.html` | `/pl/navod.html` | `/pl/rodic-zbor.html` | `/img/navod/pl/` | 18 | 21 | 12 | 16 |
| EN | `/en/index.html` | `/en/navod.html` | `/en/rodic-zbor.html` | `/img/navod/en/` | 18 | 21 | 12 | 16 |

## Stav

- SK, CZ, PL a EN majú rovnakú štruktúru návodu: 18 sekcií a 18 položiek obsahu.
- Každá jazyková verzia má 21 screenshotov; všetky majú lokalizovaný `alt` a `figcaption`.
- Hlavná stránka má v každom jazyku 16 kariet funkcií a 12 FAQ položiek.
- Prepínanie jazyka bolo overené SK → CZ → PL → EN → SK; `html lang`, cesta a titulok sa menia správne.
- `hreflang` a `canonical` odkazy zostali zachované.
- Opravený odkaz SK v jazykovom prepínači na stránke návodu: `/navod.html` (predtým `/`).

## Terminológia použitá v návode

| Pojem | SK | CZ | PL | EN |
|---|---|---|---|---|
| Spevník (aplikácia) | Spevník | Spevník | Spevník | Songbook |
| Viac spevníkov | Moje spevníky | Moje zpěvníky | Moje śpiewniki | My songbooks |
| Správa dát | Správa piesní a nastavení | Správa písní a nastavení | Zarządzanie pieśniami i ustawieniami | Songs and settings |
| Zálohovať | Zálohovať | Zálohovat | Kopia zapasowa | Back up |
| Obnova zo zálohy | Obnova zo zálohy | Obnova ze zálohy | Przywracanie z kopii | Restore from backup |
| Import piesní | Importovať piesne | Importovat písně | Importuj pieśni | Import songs |
| Iba kategórie | Iba kategórie | Pouze kategorie | Tylko kategorie | Categories only |
| Iba anotácie | Iba anotácie | Pouze anotace | Tylko adnotacje | Annotations only |
| Anotovať | Anotovať | Anotovat | Adnotuj | Annotate |
| Hotovo | Hotovo | Hotovo | Gotowe | Done |
| Uložené | Uložené | Uloženo | Zapisano | Saved |
| Kategória | Kategória | Kategorie | Kategoria | Category |
| Zvýraznenie čísiel | Zvýraznenie čísiel piesní | Zvýraznění čísel písní | Wyróżnienie numerów pieśni | Song number emphasis |
| Ohraničenie čísiel | Ohraničenie čísiel | Ohraničení čísel | Obramowanie numerów | Number outline |

## Poznámky k prekladom

- Názvy ovládacích prvkov vychádzajú z aktuálnych lokalizačných reťazcov aplikácie `v-1.45` (SK/CZ/PL/EN). Texty návodu sú prispôsobené webovej forme, nie sú doslovnou kópiou interných reťazcov.
- Ukážkové dáta v screenshotoch (názvy spevníkov, piesní a kategórií) zostávajú v pôvodnom jazyku testovacieho profilu. To zodpovedá reálnemu použitiu: používateľské dáta sa pri prepnutí jazyka neprekladajú. Rovnaký prístup používali aj pôvodné screenshoty webu.
- Všetky nové sekcie majú v každom jazyku vlastný text, `alt` a popis obrázka; nejde o anglické texty vložené do iných jazykov.
- Návod používa jazykové kódy `SK`, `CZ`, `PL`, `EN` podľa konvencie webu; aplikácia v nastaveniach zobrazuje názvy jazykov (Slovenčina, Čeština, Polski, English).

## Overenie

- Počet sekcií, položiek obsahu a obrázkov je vo všetkých jazykoch rovnaký.
- HTML `lang` je `sk`, `cs`, `pl`, `en`.
- Jazykové odkazy smerujú na správne stránky; overené kliknutím a kontrolou `location.pathname` a `document.documentElement.lang`.
- Žiadny odkaz na obrázok nevedie do iného jazykového priečinka.
