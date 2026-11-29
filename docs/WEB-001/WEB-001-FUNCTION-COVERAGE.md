# WEB-001 – Pokrytie funkcií

Projekt: `C:\Appky\songbook.linkero.sk`
Dátum: 29. 11. 2026
Referenčná verzia aplikácie: `v-1.45` (PWA/WebView, testovací profil)

## Legenda

- **Pokryté** – funkcia má v návode vlastnú sekciu a/alebo screenshot.
- **Sekcia** – kotva v `navod.html` (rovnaké ID vo všetkých jazykoch).
- **Screenshot** – súbor v `img/navod/` (SK) a `img/navod/{cs,pl,en}/`.

## A. Viacero spevníkov

| Funkcia | Sekcia | Screenshot | Stav |
|---|---|---|---|
| Vytvorenie spevníka | `#spevniky` | `07-moje-spevniky-light.webp` | Pokryté |
| Prepínanie spevníkov | `#spevniky` | `07-moje-spevniky-light.webp` | Pokryté |
| Premenovanie a odstránenie | `#spevniky` | `07-moje-spevniky-light.webp` | Pokryté |
| Vlastné skratky (max. 8 znakov) | `#spevniky`, `#rychly-start` | `07-moje-spevniky-light.webp`, `01-rychly-start-light.webp` | Pokryté |
| Samostatné piesne a kategórie | `#spevniky` | `07-moje-spevniky-light.webp` | Pokryté |
| Oddelené anotácie | `#spevniky`, `#anotacie` | `07-moje-spevniky-light.webp`, `15-anotacie-editor-light.webp` | Pokryté |

## B. Piesne

| Funkcia | Sekcia | Screenshot | Stav |
|---|---|---|---|
| Pridávanie a úprava piesní | `#pridanie`, `#swipe` | `05-pridanie-piesne-light.webp` | Pokryté |
| Obrázkové piesne (PNG/JPG/WebP) | `#pridanie` | `05-pridanie-piesne-light.webp` | Pokryté |
| PDF piesne a delenie na strany | `#pridanie`, `#strany` | `05-pridanie-piesne-light.webp` | Pokryté |
| Textové piesne | `#pridanie`, `#import` | `06-import-piesni-light.webp` | Pokryté |
| Viacstránkové piesne | `#strany` | `04-viacstranove-light.webp` | Pokryté |
| Vyhľadávanie | `#rychly-start`, `#spodna-lista` | `01-rychly-start-light.webp`, `02-spodna-lista-light.webp` | Pokryté textom |
| Číselné a abecedné zobrazenie | `#rychly-start`, `#spodna-lista` | `01-rychly-start-light.webp`, `02-spodna-lista-light.webp` | Pokryté |
| Číselné rozsahy | `#spodna-lista` | `02-spodna-lista-light.webp` | Pokryté |
| Vlastné poradie piesní | `#kategorie` | `12-kategorie-light.webp` | Pokryté |
| Prehliadač piesní, zoom a posúvanie | `#otvorena-piesen` | `03-otvorena-piesen-light.webp` | Pokryté |

## C. Kategórie

| Funkcia | Sekcia | Screenshot | Stav |
|---|---|---|---|
| Vytvorenie a správa kategórií | `#kategorie` | `12-kategorie-light.webp` | Pokryté |
| Priradenie piesní | `#kategorie` | `12-kategorie-light.webp` | Pokryté |
| Vlastné poradie | `#kategorie` | `12-kategorie-light.webp` | Pokryté |
| Samostatný export kategórií | `#kategorie-prenos` | `13-export-kategorie-light.webp` | Pokryté |
| Samostatný import kategórií | `#kategorie-prenos` | `14-import-kategorie-light.webp` | Pokryté |
| Výber cieľového spevníka | `#kategorie-prenos` | `14-import-kategorie-light.webp` | Pokryté |
| Párovanie piesní a konflikty | `#kategorie-prenos` | `14-import-kategorie-light.webp` | Pokryté |

## D. Anotácie

| Funkcia | Sekcia | Screenshot | Stav |
|---|---|---|---|
| Otvorenie editora anotácií | `#anotacie` | `15-anotacie-editor-light.webp` | Pokryté |
| Rámiky, zvýrazňovanie, podčiarkovanie | `#anotacie` | `15-anotacie-editor-light.webp` | Pokryté |
| Textové poznámky | `#anotacie` | `15-anotacie-editor-light.webp` | Pokryté |
| Výber, úprava a mazanie | `#anotacie` | `15-anotacie-editor-light.webp` | Pokryté |
| Späť a Znova | `#anotacie` | `15-anotacie-editor-light.webp` | Pokryté |
| Farby, hrúbky a veľkosť textu | `#anotacie` | `15-anotacie-editor-light.webp` | Pokryté |
| Automatické ukladanie | `#anotacie` | `15-anotacie-editor-light.webp` | Pokryté |
| Samostatný export anotácií | `#anotacie-prenos` | `16-export-anotacii-light.webp` | Pokryté |
| Samostatný import anotácií | `#anotacie-prenos` | `17-import-anotacii-light.webp` | Pokryté |
| Export piesne / spevníka / všetkých | `#anotacie-prenos` | `16-export-anotacii-light.webp` | Pokryté |
| Konflikty pri importe | `#anotacie-prenos` | `17-import-anotacii-light.webp` | Pokryté |

## E. Import, export a záloha

| Funkcia | Sekcia | Screenshot | Stav |
|---|---|---|---|
| Univerzálny import piesní | `#import` | `06-import-piesni-light.webp`, `18-import-nahlad-light.webp` | Pokryté |
| Podporované formáty | `#import` | `06-import-piesni-light.webp` | Pokryté |
| Mapovanie údajov | `#import` | `18-import-nahlad-light.webp` | Pokryté |
| Náhľad pred importom | `#import` | `18-import-nahlad-light.webp` | Pokryté |
| Import do nového/existujúceho spevníka | `#import` | `18-import-nahlad-light.webp` | Pokryté |
| Export piesní | `#zaloha` | `11-zaloha-light.webp` | Pokryté |
| Šifrovaná záloha `.spv` | `#zaloha` | `11-zaloha-light.webp` | Pokryté |
| Obnova zálohy | `#zaloha` | `19-obnova-zalohy-light.webp` | Pokryté |
| Online katalóg a sťahovanie | `#premium` | `09-premium-katalog-light.webp` | Pokryté |

## F. Nastavenia a dizajn

| Funkcia | Sekcia | Screenshot | Stav |
|---|---|---|---|
| Rozbaľovacie Nastavenia | `#nastavenia` | `08-nastavenia-light.webp` | Pokryté |
| Výber jazyka | `#nastavenia` | `08-nastavenia-light.webp` | Pokryté |
| Svetlá a tmavá téma | `#nastavenia` | `08-nastavenia-light.webp` | Pokryté |
| Akcentové farby | `#nastavenia` | `08-nastavenia-light.webp` | Pokryté |
| Veľkosť písma aplikácie 100–150 % | `#nastavenia` | `20-velkost-pisma-light.webp` | Pokryté |
| Samostatná veľkosť názvov piesní | `#nastavenia` | `20-velkost-pisma-light.webp` | Pokryté |
| Tri intenzity zvýraznenia čísiel | `#nastavenia` | `21-zvyraznenie-cisel-light.webp` | Pokryté |
| Voliteľný obrys čísiel | `#nastavenia` | `21-zvyraznenie-cisel-light.webp` | Pokryté |
| Nové usporiadanie ovládacích prvkov | `#rychly-start`, `#spodna-lista`, `#nastavenia` | `01-rychly-start-light.webp`, `02-spodna-lista-light.webp`, `08-nastavenia-light.webp` | Pokryté |

## Závery

- Všetkých 13 povinných screenshotových oblastí má obrazový podklad.
- Všetky nové funkcie z poľa A–F majú vysvetlenie v návode.
- Zastarané údaje boli opravené: predvolená kategória `Moje obľúbené`, formáty vrátane WebP, nová štruktúra Nastavení, obnova zálohy a samostatné prenosy.
- Android projekt nebol zmenený; informácie o aplikácii boli iba obsahovým podkladom.
