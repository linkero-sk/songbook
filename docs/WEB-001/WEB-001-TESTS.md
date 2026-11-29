# WEB-001 – Testy a overenie

Dátum: 29. 11. 2026
Prostredie: Windows 11 Pro, Node.js 24.19, headless Chrome, Python 3.14
Web: statické HTML/CSS/JS, bez build systému

## 1. Statické kontroly

| Kontrola | Výsledok |
|---|---|
| HTML stránky (12: 4 jazyky × index/navod/rodic-zbor) – duplicitné `id` | PASS – žiadne |
| Lokálne `href` a `src` – existencia cieľa | PASS – žiadne chýbajúce |
| `navod.html` – počet sekcií / TOC / screenshotov | PASS – 18 / 18 / 21 v každom jazyku |
| Obrázky v `img/navod` – formát a rozmer | PASS – 84 × WebP 390 × 844 |
| `site.css?v=12` vo všetkých 12 HTML | PASS |
| Ikonka stránky (`link rel="icon"`) vo všetkých 12 HTML | PASS |
| Odkazy jazykového prepínača | PASS – SK/CZ/PL/EN smerujú na správne stránky |

## 2. Prehliadačové testy

Testované všetkých 12 stránok v dvoch režimoch:

- mobil: 390 × 844 px
- desktop: 1280 × 900 px

| Kontrola | Výsledok |
|---|---|
| Horizontálne pretekanie (`scrollWidth > innerWidth`) | PASS – 0 prípadov z 24 |
| Nenačítané obrázky (`naturalWidth = 0`) | PASS – 0 |
| Console errors | PASS – 0 |
| HTTP odpovede ≥ 400 | PASS – 0 |
| Svetlá a tmavá téma návodu | PASS – čitateľné, `body` farby sa menia podľa `prefers-color-scheme` |
| TOC kotvy nových sekcií (`#kategorie-prenos`, `#anotacie`, `#anotacie-prenos`, `#nastavenia`, `#zaloha`) | PASS – správny nadpis a pozícia |
| Prepnutie jazyka SK → CZ → PL → EN → SK | PASS – správny `lang`, cesta a titulok |

Poznámka: pôvodne sa na stránkach zobrazoval 404 pre `/favicon.ico`; doplnením `link rel="icon"` na `/icon-192.png` bol tento stav odstránený.

## 3. Testy aplikačných postupov (testovací profil PWA)

Testy prebiehali v oddelenom testovacom profile prehliadača, nie v telefóne a nie v produkčnom nasadení.

| Scenár | Výsledok |
|---|---|
| Export kategórií | PASS – súbor `.spv` vytvorený |
| Import kategórií (merge) | PASS – `4` kategórie, `6` priradených piesní, `0` nenájdených |
| Export anotácií | PASS – súbor `.spv` vytvorený |
| Import anotácií (add to mine) | PASS – `1` importovaná, `0` preskočených |
| Univerzálny import CSV | PASS – `2` piesne, nový spevník, `2` nové kategórie |
| Kompletná záloha | PASS – `3` spevníky, `11` piesní, `9` obrázkov |
| Obnova kompletnej zálohy | PASS – `3` spevníky, `11` piesní, `9` obrázkov; pri existujúcich spevníkoch vytvorené kópie po potvrdení |
| Automatické ukladanie anotácií | PASS – stav `Uložené` |
| Katalóg na stiahnutie | PASS – načítaných 5 priečinkov z API |

## 4. Screenshoty

| Kontrola | Výsledok |
|---|---|
| Počet screenshotov | PASS – 84 (21 × 4 jazyky) |
| Rozmer a formát | PASS – WebP 390 × 844 |
| `alt` a `figcaption` | PASS – 21/21 v každom jazyku, `alt` lokalizovaný |
| Načítanie v prehliadači | PASS – 0 broken images |
| Veľkosť | PASS – približne 1,29 MB celkom, priemer ~15 KB/súbor |

## 5. Nespustené testy

- Produkčné nasadenie – podľa zadania zakázané.
- Android build/testy – mimo rozsahu a zakázané.
- Interaktívne testovanie na telefóne – telefón bol použitý iba na čítanie obrazovky; testovacie dáta boli vytvorené v oddelenom PWA profile.
- Git commit – vytvorený v rámci WEB-003; pozri `WEB-001-OPEN-ISSUES.md`.

## 6. Záver

Všetky vykonateľné testy prešli. Web je pripravený na kontrolu; produkčné nasadenie nebolo vykonané.
