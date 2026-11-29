# WEB-001 – Otvorené úlohy a obmedzenia

## 1. Git repozitár a commit

- Projekt je lokálny Git repozitár na vetve `main`; prvý čistý úvodný commit bol vytvorený v rámci nadväzujúcej úlohy WEB-003.
- `origin` je nastavený na `https://github.com/linkero-sk/songbook.git`; push ani produkčné nasadenie zatiaľ neboli vykonané.
- `.gitignore` vylučuje `Zalohy/`, `.songbook-meta/` a `downloads/`; citlivé a dočasné súbory nie sú sledované.
- Pôvodná ochrana stránky Spevníky bola v WEB-003 odstránená; web je verejný.

## 2. Produkčné nasadenie

- Produkčný web nebol nasadený.
- Zmena je pripravená na kontrolu v pracovnom priečinku.
- Nasadenie na server sa nevykonávalo.

## 3. Screenshoty

- Screenshoty boli zachytené z aktuálnej PWA/WebView zostavy `v-1.45` v testovacom profile, nie interaktívne z telefónu. UI je rovnaké, ale ak je požiadavka výhradne na natívne Android screenshoty, je potrebné povolenie na interakciu s telefónom alebo dodanie podkladov.
- Dáta v screenshotoch sú ukážkové a neobsahujú osobné údaje. Ak majú screenshoty zobrazovať konkrétny produkčný repertoár, je potrebné ho dodať.
- `02-spodna-lista-light.webp` zobrazuje výber rozsahov cez spodný sheet; spodná lišta je za ním rozmazaná.
- `14-import-kategorie-light.webp` je posunutý na sekciu konfliktov; horná časť výberu kategórií nie je v zábere.
- `04-viacstranove-light.webp` zobrazuje stranu 1/2; strana 2/2 je opísaná textom.

## 4. Overené obmedzenia návodu

- Návod opisuje aktuálnu verziu `v-1.45`; pri ďalšej zmene aplikácie bude potrebné skontrolovať názvy tlačidiel, poradie kariet a screenshoty.
- Niektoré texty v aplikácii môžu mať v konkrétnom jazyku fallback na slovenčinu; webový návod používa vlastné preklady, preto sa môže líšiť od interného fallbacku aplikácie.
- Ukážkové názvy spevníkov, piesní a kategórií zostávajú v pôvodnom jazyku testovacieho profilu; to zodpovedá správaní používateľských dát pri prepnutí jazyka.

## 5. Bez známeho problému

- Neboli zistené chýbajúce odkazy, duplicitné ID, horizontálne pretekanie ani nenačítané screenshoty.
- Android projekt `C:\Appky\spevnk-free` nebol zmenený; všetky informácie z neho boli iba čítané ako obsahový podklad.
- V Android projekte boli pri záverečnej kontrole zistené existujúce necommitnuté zmeny (`src/index.html`, `src/locales/*.js`, `src/styles/components/*.css`). Tieto zmeny neboli vytvorené touto úlohou a neboli menené.
