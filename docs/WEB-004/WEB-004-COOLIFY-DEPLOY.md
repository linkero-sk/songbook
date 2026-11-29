# WEB-004 — Príprava GitHub deploymentu pre Coolify

Dátum: 29. 11. 2026
Repozitár: `linkero-sk/songbook`, vetva `main`
Doména: `https://songbook.linkero.sk`

## 1. Stav

- Dockerfile, `.dockerignore` a Nginx konfigurácia sú pripravené v repozitári.
- Lokálny build a funkčné testy prešli (sekcia 4).
- Produkčná konfigurácia na VPS bola overená a zhoduje sa s prípravou (sekcia 2.1).
- Deployment na VPS nebol vykonaný.
- Existujúci produkčný kontajner nebol menený ani zastavený.

VERDICT: PASS — príprava deploymentu je overená. Cutover domény zostáva prevádzkový krok (sekcia 6.1).

## 2. Overená základná zostava

Hodnoty zistené priamo z image (`docker pull`, `docker image inspect`, `docker run`):

| Parameter | Hodnota |
|---|---|
| Image | `webdevops/php-nginx:latest` |
| Digest | `sha256:d767e533e0fc17296a51ed36caa4de265fc5b803707e318fc90094538b29a3b4` |
| Vytvorený | 2020-04-10T22:36:11Z |
| Architektúra | `amd64` (Docker Hub neuvádza inú) |
| OS | Ubuntu 18.04.4 LTS |
| Nginx | 1.14.0 (Ubuntu) |
| PHP | 7.2.24 (FPM) |
| Document root | `WEB_DOCUMENT_ROOT=/app` |
| HTTP port | 80 (image exponuje aj 443 a 9000) |
| Runtime užívateľ PHP-FPM | `application` (UID/GID 1000) |
| Nginx worker | `www-data`, číta statické súbory |

Poznámka: tag `latest` tohto image je z roku 2020 a je EOL. Zodpovedá však overenej produkčnej konfigurácii, preto ho Dockerfile nemení.

### 2.1 Potvrdené z produkčného VPS

Kontrola produkčného kontajnera na VPS potvrdila zhodu s prípravou:

| Parameter | Produkcia | Príprava | Zhoda |
|---|---|---|---|
| Image digest | `sha256:d767e533e0fc17296a51ed36caa4de265fc5b803707e318fc90094538b29a3b4` | rovnaký | PASS |
| Document root | `/app` | `/app` | PASS |
| CORS | prítomné | prítomné | PASS |
| `Accept-Ranges` | prítomné | prítomné | PASS |
| `OPTIONS` | 204 | 204 | PASS |
| Directory index | `index index.html index.php` | `index index.html index.php` | PASS |
| PHP/Nginx základný image | `webdevops/php-nginx:latest` | rovnaký | PASS |
| SFTP bind mount | `/home/spevnik/songbook/downloads` | `/app/downloads` | PASS |

## 3. Vytvorené súbory

| Súbor | Účel |
|---|---|
| `Dockerfile` | Build produkčného image z `webdevops/php-nginx:latest` |
| `.dockerignore` | Vylúčenie `downloads/`, `Zalohy/`, `.songbook-meta/`, `cgi-bin/`, `docs/`, `.git`, záloh |
| `docker/nginx/20-songbook.conf` | Nginx doplnok: `index index.html index.php`, CORS, range, ochrana adresára `downloads` |
| `docs/WEB-004/WEB-004-COOLIFY-DEPLOY.md` | Tento dokument |

Upravené produkčné súbory: žiadne. `api/list-downloads.php` ani HTML/CSS/JS neboli zmenené.

### Dockerfile

- Kopíruje iba produkčné súbory: 3 koreňové HTML stránky, `site.css`, `site.js`, ikony, `api/list-downloads.php`, jazykové adresáre `cs/`, `en/`, `pl/` a `img/`.
- `api/` sa nekopíruje ako celok, aby sa do image nedostal lokálny `api/list-downloads.php.bak` (gitignored).
- Vytvára mount point `/app/downloads` pre externý bind mount.
- Nenastavuje `WEB_DOCUMENT_INDEX` na viac hodnôt — image vkladá hodnotu do `try_files` v `10-location-root.conf`, viac hodnôt by vytvorilo neplatný fallback. Preto je `WEB_DOCUMENT_INDEX=index.html` a poradie `index.html` → `index.php` je doplnené v `20-songbook.conf`.

### Nginx konfigurácia

Súbor sa kopíruje do `/opt/docker/etc/nginx/vhost.common.d/20-songbook.conf`, ktorý image vkladá do každého `server` bloku.

| Požiadavka | Implementácia | Test |
|---|---|---|
| `index index.html index.php` | `index index.html index.php;` v `20-songbook.conf` + `WEB_DOCUMENT_INDEX=index.html` | PASS |
| `Access-Control-Allow-Origin: *` | `add_header ... always` v `location ^~ /downloads/` | PASS |
| `Access-Control-Allow-Methods: GET, HEAD, OPTIONS` | `add_header ... always` | PASS |
| `Access-Control-Expose-Headers: Last-Modified, ETag, Content-Length` | `add_header ... always` | PASS |
| `Accept-Ranges: bytes` | natívne správanie nginx pre statické súbory (overené) | PASS |
| Preflight `OPTIONS` | `return 204` s CORS hlavičkami | PASS |
| Bez výpisu adresára | `autoindex off` (direktíva `^~` zabráni `/downloads/`) | PASS — 403 |
| Skryté súbory | `location ~ /\.` → `deny all` | PASS — 403 |
| PHP v `downloads` | `location ~ \.php$` → `return 403` | PASS — 403, nevykonané |
| Cache-Control pre archivy | `public, max-age=300` (pôvodné `.htaccess`) | PASS |
| Rozsahové požiadavky | nginx range handling | PASS — 206 + `Content-Range` |

`downloads/.htaccess` nginx ignoruje. Jeho pravidlá sú preto implementované v Nginx. Zámerne sa neblokujú ne-ZIP prílohy, pretože API oprávnene vracia aj `.spv` súbory (napr. `downloads/JKS/JKS_komplet_piesne.spv`); pôvodné `.htaccess` pravidlo „iba ZIP“ by ich zablokovalo.

## 4. Výsledky lokálnych testov

Prostredie: Docker 29.9.3, image `songbook-web:test` postavený z tohto Dockerfile, bind mount lokálneho `downloads/` (528 MB, 1036 súborov) na `/app/downloads:ro`.

| Test | Výsledok |
|---|---|
| Build image | PASS |
| `nginx -t` | PASS |
| Obsah image vs. produkčné súbory v gite | PASS — 101/101, žiadne extra súbory |
| `/`, `/index.html`, `/navod.html`, `/rodic-zbor.html` | PASS — 200 |
| `/cs/`, `/pl/`, `/en/` + `navod.html`, `rodic-zbor.html` | PASS — 200 |
| `site.css`, `site.js`, `icon-*.png`, `img/navod/*.webp` | PASS — 200, správne MIME |
| `api/list-downloads.php` | PASS — 200, JSON zhodný s PHP CLI baseline (553 B) |
| `api/list-downloads.php?folder=JKS` | PASS — 200, zoznam `.spv` |
| `api/list-downloads.php?folder=<diakritika/medzery>` | PASS — 200 |
| `api/list-downloads.php?folder=../` | PASS — 400 |
| `api/list-downloads.php?folder=Neexistuje` | PASS — 404 |
| `GET /downloads/JKS/JKS_komplet_piesne.spv` | PASS — 200, `Content-Length`, `ETag`, `Last-Modified`, CORS, `Accept-Ranges: bytes` |
| `HEAD` na ten istý súbor | PASS — 200, rovnaké hlavičky |
| `OPTIONS` na ten istý súbor | PASS — 204 + CORS |
| `Range: bytes=0-99` | PASS — 206, 100 B, `Content-Range: bytes 0-99/357254` |
| `GET /downloads/` | PASS — 403 (bez výpisu) |
| `GET /downloads/.htaccess` | PASS — 403 |
| `GET /downloads/evil.php` (testovací fixture) | PASS — 403, skript sa nevykonal |
| `GET /downloads/test.zip` (testovací fixture) | PASS — 200, `Content-Type: application/zip` |
| `GET /downloads/sub/index.html` (testovací fixture) | PASS — 200 |
| Chýbajúci súbor | PASS — 404, s CORS hlavičkami |

## 5. Presná konfigurácia pre Coolify (4.7.10)

### 5.1 Nová aplikácia

| Pole | Hodnota |
|---|---|
| Project / Environment | podľa existujúceho projektu |
| Resource type | Application |
| Source | GitHub App `linkero-sk/songbook` |
| Branch | `main` |
| Build Pack | `Dockerfile` |
| Dockerfile Location | `/Dockerfile` |
| Base Directory | `/` |
| Ports Exposes | `80` |
| Domains | `https://songbook.linkero.sk` (pri prvom nasadení dočasná doména, viď 6.1) |
| Watch Paths | prázdne (deploy pri každom pushi do `main`) |
| Preview Deployments | vypnuté (odporúčané pre produkčný web) |
| Environment Variables | žiadne (všetko je v Dockerfile) |

### 5.2 Persistent Storage — externý bind mount

| Pole | Hodnota |
|---|---|
| Typ | **Directory Mount** (nie Volume Mount) |
| Source Directory | `/home/spevnik/songbook/downloads` |
| Destination Directory | `/app/downloads` |
| Add suffix for PR deployments | **vypnuté** (dáta sú read-only, zdieľané medzi behmi) |

Nepripája sa celý pôvodný volume do `/app`. Mountuje sa iba podadresár `downloads` do `/app/downloads`, čo zodpovedá `dirname(__DIR__) . '/downloads'` v `api/list-downloads.php`.

Upozornenie Coolify: **Delete pri Directory Mount môže zmazať obsah zdrojového adresára na serveri.** Mount sa nesmie mazať. Pri úprave sa mení iba Destination, nie Source.

### 5.3 Healthcheck

| Pole | Hodnota |
|---|---|
| Enabled | áno |
| Scheme | `http` |
| Host | `localhost` |
| Port | `80` |
| Path | `/` |
| Return Code | `200` |
| Interval / Timeout / Retries | `10` / `5` / `5` |

### 5.4 Deploy

| Pole | Hodnota |
|---|---|
| Auto Deploy | zapnuté pre `main` |
| Force HTTPS | áno (Traefik) |
| Gzip / Brotli | voliteľné, nemení funkcionalitu |

## 6. Riziká

### 6.1 Riziko — konflikt domény pri cutoveri

Existujúci produkčný kontajner už obsluhuje `https://songbook.linkero.sk`. Ak sa nová aplikácia nasadí s rovnakou doménou, vznikne konflikt Traefik routerov. Bezpečný postup:

1. Novú aplikáciu nasadiť s dočasnou doménou, napr. `https://new.songbook.linkero.sk`.
2. Overiť podľa sekcie 7.
3. Až potom prepnúť doménu: starej aplikácii odobrať `songbook.linkero.sk` a novej ju prideliť.
4. Starý kontajner nezastavovať ani nemazať bez samostatného súhlasu.

### 6.2 Riziká

| Riziko | Dopad | Zmiernenie |
|---|---|---|
| `webdevops/php-nginx:latest` je z 2020, PHP 7.2 a Ubuntu 18.04 sú EOL | bezpečnostné zraniteľnosti | zodpovedá produkcii; upgrade image je samostatná úloha |
| Coolify Directory Mount môže pri Delete zmazať obsah | strata `downloads` | mount nemazať; pred zmenou záloha |
| Bind mount je v Coolify read-write | web môže teoreticky zapisovať | aplikácia zapisuje iba cez SFTP; kód je read-only |
| `latest` tag je teoreticky premenlivý | iný image pri budúcom builde | digest je zdokumentovaný v Dockerfile; pri zmene overiť |
| Chýbajúca stránka vracia 200 `index.html` | SPA fallback image | rovnaké správanie ako default vhost image; nemení sa |

## 7. Overenie po nasadení

```bash
curl -sSI https://songbook.linkero.sk/ | head -5
```

```bash
curl -sS https://songbook.linkero.sk/api/list-downloads.php
```

```bash
curl -sSI https://songbook.linkero.sk/downloads/JKS/JKS_komplet_piesne.spv
```

Očakávané hlavičky: `HTTP/1.1 200 OK`, `Access-Control-Allow-Origin: *`, `Access-Control-Allow-Methods: GET, HEAD, OPTIONS`, `Access-Control-Expose-Headers: Last-Modified, ETag, Content-Length`, `Accept-Ranges: bytes`, `ETag`, `Last-Modified`, `Content-Length`.

```bash
curl -sS -X OPTIONS -D - -o /dev/null https://songbook.linkero.sk/downloads/JKS/JKS_komplet_piesne.spv
```

Očakávané: `HTTP/1.1 204 No Content` + CORS hlavičky.

```bash
curl -sS -H "Range: bytes=0-99" -o /dev/null -w "%{http_code} %{size_download}\n" https://songbook.linkero.sk/downloads/JKS/JKS_komplet_piesne.spv
```

Očakávané: `206 100`.

```bash
curl -sS -o /dev/null -w "%{http_code}\n" https://songbook.linkero.sk/downloads/
```

Očakávané: `403`.
