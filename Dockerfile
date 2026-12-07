# WEB-004 — production image for songbook.linkero.sk
# Base image matches the verified Coolify production configuration.
# Verified digest of :latest = sha256:d767e533e0fc17296a51ed36caa4de265fc5b803707e318fc90094538b29a3b4
# (Ubuntu 18.04, nginx 1.14.0, PHP 7.2.24, amd64 only).
FROM webdevops/php-nginx:latest

# /app is the nginx document root; index.html is served for directory requests.
ENV WEB_DOCUMENT_ROOT=/app \
    WEB_DOCUMENT_INDEX=index.html

# Public web — only files required by the production site.
COPY --chown=application:application index.html navod.html rodic-zbor.html site.css site.js icon-192.png icon-512.png /app/
COPY --chown=application:application api/list-downloads.php /app/api/
# STEP-07 / Balik D — autorizovane publikovanie kategorii zbormajstrom.
COPY --chown=application:application api/publish-categories.php /app/api/
COPY --chown=application:application api/lib/ /app/api/lib/
COPY --chown=application:application api/tools/choirmaster-token.php /app/api/tools/
COPY --chown=application:application cs/ /app/cs/
COPY --chown=application:application en/ /app/en/
COPY --chown=application:application pl/ /app/pl/
COPY --chown=application:application img/ /app/img/
COPY --chown=application:application privacy/ /app/privacy/
COPY --chown=application:application review/ /app/review/

# Nginx: http-context maps for the D-SYNC feed cache headers. conf.d is
# included from main.conf inside the http block (map is not allowed in server).
COPY docker/nginx/00-songbook-sync-cache-map.conf /opt/docker/etc/nginx/conf.d/00-songbook-sync-cache-map.conf

# Nginx: directory index order, downloads CORS/range headers, dotfile protection.
COPY docker/nginx/20-songbook.conf /opt/docker/etc/nginx/vhost.common.d/20-songbook.conf

# Mount point for the external host bind mount:
#   /home/spevnik/songbook/downloads -> /app/downloads
RUN mkdir -p /app/downloads && chown application:application /app/downloads

# STEP-07 / Balik D — tokeny zbormajstrov. Adresar je MIMO web rootu
# (/var/lib/spevnik/choirmaster-auth), tokeny su ulozene iba ako SHA-256
# hash. V produkcii ho treba pripojit ako perzistentny bind mount alebo
# volume; bez neho sa tokeny pri redeployi stratia.
ENV CHOIRMASTER_AUTH_DIR=/var/lib/spevnik/choirmaster-auth
RUN mkdir -p /var/lib/spevnik/choirmaster-auth \
    && chown application:application /var/lib/spevnik/choirmaster-auth

EXPOSE 80
