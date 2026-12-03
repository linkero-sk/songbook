# WEB-005 – Publikovanie kategórií zbormajstrom

Dátum: 3. 12. 2026  
Repozitár: `C:\Appky\songbook.linkero.sk`  
Stav: **pripravené a predprodukčne overené, NENASADENÉ**  
(produkčný deployment čaká na schválenie vlastníkom; STEP-07B)  
Súvisiaci balík: STEP-07 / Balík D (aplikácia `C:\Appky\spevnk-free`)

## 1. Rozsah

Pridaný je jeden autorizovaný endpoint, ktorý umožní zbormajstrovi
publikovať **iba vybrané kategórie** svojho spevníka. Všetko ostatné zostáva
bez zmeny:

- SFTP upload administrátora a existujúci publikačný ZIP sa nemenia.
- Formát manifestu, `feeds.json`, SPV ani databázová schéma sa nemenia.
- Nevzniká databáza, registrácia ani systém používateľských účtov.
- Tokeny nie sú v repozitári ani vo verejnom manifeste.

## 2. Endpoint

```
POST /api/publish-categories.php
Authorization: Bearer <feedId>.<secret>
Content-Type: application/json
```

Telo je manifest typu `spevnik-sync` s **inline kategóriami**. Server ho
overí, doplní identitu feedu a zapíše do:

```
downloads/sync/v1/<feedId>/manifest.json
downloads/sync/v1/feeds.json            (merge vlastného záznamu)
```

Odpoveď `200`:

```json
{ "ok": true, "feedId": "daniela", "name": "Daniela - kategorie",
  "revision": 1796327956923, "generatedAt": "2026-12-03T20:59:16+00:00",
  "categories": 2, "songs": 3 }
```

Chyby: `400` (`invalid-json`, `invalid-manifest`, `invalid-body`),
`401` (`invalid-token`), `403` (`feed-mismatch`, `kind-forbidden`,
`feed-owned`), `405`, `413`, `500` (`write-failed`, `catalog-invalid`).

### Validácia rozsahu

- Povolený je iba `app: spevnik-sync`, `type: manifest`, `schemaVersion: 1`.
- `kinds.pages`, `kinds.annotations`, `kinds.audio` musia mať **0 položiek**;
  akákoľvek položka alebo `path` je odmietnutá (`kind-forbidden`).
- Kategórie musia byť `inline`; `sha256`/`rev` sa prepočítava z kanonického
  JSON a musí sedieť.
- `songs[]` smie obsahovať iba piesne použité vo vybraných kategóriách.
- `feedId` v manifeste sa musí zhodovať s feedom tokenu (`feed-mismatch`).
- Telo má limit 1 MiB, kategórií max 100, piesní max 1000.

### Oddelenie vydavateľov

- Feed je určený **tokenom**, nie klientom.
- Každý feed má marker `.choirmaster.json` s `publisherId`.
- Ak feed existuje bez markera (SFTP feed administrátora) alebo s iným
  `publisherId`, publikovanie je odmietnuté (`feed-owned`).
- `feeds.json` sa mení pod `flock` a zachováva záznamy ostatných feedov.
- `revision` prideľuje server (predchádzajúca + 1, minimálne čas v ms);
  `generatedAt` je čas servera.

## 3. Tokeny

Formát: `<feedId>.<64 hex secret>`. `feedId` je ASCII slug (`a-z`, `0-9`,
`-`). Na serveri sa ukladá **iba SHA-256 hash** tajnej časti.

Adresár: `CHOIRMASTER_AUTH_DIR` (predvolene
`/var/lib/spevnik/choirmaster-auth` v kontajneri, mimo web rootu).
Jeden JSON na zbormajstra, napr. `daniela.json`:

```json
{ "app": "spevnik-choirmaster", "feedId": "daniela",
  "feedName": "Daniela - kategorie", "tokenSha256": "…",
  "active": true, "createdAt": "…", "revokedAt": null }
```

### Pridelenie tokenu (vlastník servera)

```bash
docker exec -it <kontajner> php /app/api/tools/choirmaster-token.php \
  create --feed daniela --name "Daniela - kategorie"
```

Nástroj vypíše token **iba raz**. Vlastník ho odovzdá zbormajstrovi, ktorý
ho vloží do aplikácie: Nastavenia → Zbormajster → Token zbormajstra.

**Voľba `feedId`:** musí byť jedinečný a nesmie sa zhodovať s existujúcim
feedom administrátora v `downloads/sync/v1/feeds.json`. Endpoint chráni
existujúci cudzí feed (`feed-owned`), ale nový admin feed s rovnakým
`feedId` by po SFTP nahraní kolidoval; preto `feedId` voliť odlišný od
admin slugov.

### Zoznam, rotácia a zneplatnenie

```bash
docker exec -it <kontajner> php /app/api/tools/choirmaster-token.php list
docker exec -it <kontajner> php /app/api/tools/choirmaster-token.php \
  create --feed daniela --name "Daniela - kategorie" --force
docker exec -it <kontajner> php /app/api/tools/choirmaster-token.php \
  revoke --feed daniela
```

Rotácia (`--force`) zneplatní predchádzajúci token. `revoke` nastaví
`active: false`; ďalšie publikovanie vráti `401`.

## 4. Zmenené súbory servera

- `api/publish-categories.php` – HTTP endpoint.
- `api/lib/choirmaster-publish.php` – autentifikácia, validácia, zápis.
- `api/tools/choirmaster-token.php` – CLI správa tokenov (web zakázaný).
- `docker/nginx/20-songbook.conf` –
  `POST` a `Authorization` v CORS, `fastcgi_param HTTP_AUTHORIZATION`,
  `deny` pre `/choirmaster-auth/` a `/api/tools/`. Vlastný
  `client_max_body_size` sa nepridáva – základný image už má `50m`
  a PHP endpoint má vlastný limit 1 MiB.
- `Dockerfile` – samostatné COPY endpointu, `api/lib/` a CLI,
  `CHOIRMASTER_AUTH_DIR`, vytvorenie adresára pre tokeny.
- `tests/choirmaster-publish-test.php` – izolované testy knižnice (28).
- `tests/choirmaster-http-test.mjs` – izolovaný HTTP test (27).

## 4.1 Overenie v produkčnom Docker image (STEP-07B)

Testované s `webdevops/php-nginx` digestom `d767e533…` (PHP 7.2.24,
nginx 1.14.0) a aktuálnym Dockerfile:

| Overenie | Výsledok |
|---|---|
| `docker build` + spustenie | PASS |
| `nginx -t` v kontajneri | PASS |
| CORS preflight `OPTIONS /api/publish-categories.php` | 204, `POST` + `Authorization` |
| Endpoint bez tokenu / zlý token | 401 `invalid-token` |
| Endpoint s platným tokenom | 200 + zápis feedu |
| PHP 7.2 testy knižnice v kontajneri | 28/28 PASS |
| Zápis do `/app/downloads/sync` ako `application` | PASS; súbory `application:application 644` |
| Reštart kontajnera s rovnakými mountmi | token, feed aj katalóg prežili; publish 200 |
| Starý image (`songbook-web:test`) s novými dátami | web/admin feed funguje, endpoint 404, dáta bez poškodenia |

Zápis do bind mountu bol overený na Windows Docker Desktop (9p), kde sú
hostiteľské UID permisívne. Produkčný Linux host vyžaduje kontrolu podľa
bodu 5.2; to je nasadzovacia podmienka, nie chyba endpointu.

## 5. Postup nasadenia cez Coolify (NEBOL vykonaný)

Poradie: najprv server (commit + deploy), potom aplikácia 1.46. Staršia
aplikácia endpoint nepoužíva a funguje bez zmeny.

### 5.1 Príprava hostiteľa (pred deployom)

```bash
# 1. Perzistentný adresár tokenov; vlastník = PHP-FPM user (UID 1000).
sudo mkdir -p /home/spevnik/songbook/choirmaster-auth
sudo chown 1000:1000 /home/spevnik/songbook/choirmaster-auth
sudo chmod 750 /home/spevnik/songbook/choirmaster-auth

# 2. Overenie UID application v bežiacom kontajneri.
docker exec <kontajner> id application

# 3. Zápis PHP do existujúceho downloads mountu (bez zmeny vlastníka SFTP).
sudo setfacl -R -m u:1000:rwx /home/spevnik/songbook/downloads/sync
sudo setfacl -d -m u:1000:rwx /home/spevnik/songbook/downloads/sync
# Alternatíva bez ACL: pridať aplikáciu do skupiny adresára s g+w.
```

Ak `sync/` ešte neexistuje, vytvorí ho endpoint; pred nasadením ho môže
vytvoriť administrátor a nastaviť ACL rovnako.

### 5.2 Coolify – Persistent Storage

Existujúci mount nesmie byť odstránený:

| Mount | Source | Destination | RW |
|---|---|---|---|
| existujúci | `/home/spevnik/songbook/downloads` | `/app/downloads` | áno |
| **nový** | `/home/spevnik/songbook/choirmaster-auth` | `/var/lib/spevnik/choirmaster-auth` | áno |

- Typ: **Directory Mount**, „Add suffix for PR deployments“ vypnuté.
- Coolify upozorňuje, že Delete pri Directory Mount môže zmazať zdrojový
  adresár; mount sa nesmie mazať, mení sa iba Destination.
- Environment premenná nie je potrebná (`CHOIRMASTER_AUTH_DIR` je v
  Dockerfile). Ak by ju Coolify prepísal, musí ukazovať na mount.

### 5.3 Deploy a kontrola

1. Po schválení vlastníkom commitnúť a pushnúť server do `main`; Coolify
   auto-deploy je zapnutý. Build Pack `Dockerfile`, port 80.
2. `nginx -t` v novom kontajneri.
3. Kontroly:

```bash
curl -i -X OPTIONS https://songbook.linkero.sk/api/publish-categories.php
curl -i -X POST https://songbook.linkero.sk/api/publish-categories.php
curl -I https://songbook.linkero.sk/downloads/sync/v1/feeds.json
curl -I https://songbook.linkero.sk/api/list-downloads.php
```

Očakávané: preflight 204 s `POST` + `Authorization`; POST bez tokenu 401;
admin feed a `feeds.json` 200 a nezmenené; `list-downloads.php` 200.

4. Vydať token podľa sekcie 3; token sa zobrazí iba raz a neposiela sa
   do logov ani dokumentácie.

### 5.4 Rollback

1. Coolify → Application → **Deployments** → posledný známy dobrý deploy
   (`dbd27fe`) → **Rollback** (ak chýba, **Redeploy** tohto commitu).
2. Nové mounty a dáta sa NEMAŽÚ. Starý image ich ignoruje; `downloads`
   aj `choirmaster-auth` zostanú.
3. Po rollbacku: web 200, `api/list-downloads.php` 200, admin feed 200,
   endpoint 404. D-SYNC a SFTP fungujú ďalej; publikovanie kategórií
   zbormajstrom je nedostupné, aplikácia zobrazí „server neobsahuje
   publikovanie kategórií“.
4. Voliteľne zneplatniť tokeny cez CLI, ak sa má publikovanie vypnúť
   natrvalo.

Odporúčanie: pinúť základný image digestom (`d767e533…`) namiesto
`:latest`, aby bol rollback reprodukovateľný.

## 6. Izolované testy

```bash
php tests/choirmaster-publish-test.php     # 28/28 PASS
node tests/choirmaster-http-test.mjs       # 27/27 PASS
```

Testy používajú dočasný adresár, nevstupujú na produkciu a po behu ho
zmažú. Overujú platný/neplatný/zrušený token, cudzí feed, zakázané typy,
ochranu admin feedu, merge katalógu, CORS preflight a existujúci
`api/list-downloads.php`.

STEP-07B navyše spustil kompletný staging publish a import z aplikácie
proti izolovanému Docker kontajneru s produkčným image: **17/17 PASS**.
Rovnaký beh prešiel po odstránení a znovuvytvorení kontajnera (perzistencia
tokenu, feedu aj katalógu).

## 7. Rollback

Postup v Coolify je v sekcii 5.4. Pri rollbacku sa nové mounty a dáta
nemažú; starý image ich ignoruje. Dáta feedov `downloads/sync/v1/<feedId>/`
možno ponechať; admin feedov sa rollback netýka. Ak sa má endpoint
odstrániť z kódu, odstránia sa `COPY` riadky a nové súbory endpointu,
libu a CLI a vrátia sa nginx hlavičky a `deny` bloky.
