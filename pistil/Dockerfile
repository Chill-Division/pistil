ARG BUILD_FROM=ghcr.io/home-assistant/base:latest
FROM $BUILD_FROM

# nginx serves the pages and PHP-FPM runs them, only while a page is being
# asked for. PISTIL needs nothing past PHP's core with PDO and SQLite, and
# tests/php/test_static_checks.php stops other extensions creeping in.
#
# Home Assistant moves its base image to newer Alpine releases over time, and
# Alpine drops older PHP (8.2 went in Alpine 3.23). So this takes PHP 8.4 if
# the Alpine has it, then 8.3, then 8.5, rather than failing to build on
# someone's Home Assistant. CI tests PISTIL on every one of them.
#
# Whichever it is, it's linked as /usr/local/bin/php and
# /usr/local/sbin/php-fpm. Home Assistant's base images have no
# /usr/local/sbin, so that's made first.
RUN set -eu; \
    for v in 84 83 85; do \
        if apk add --no-cache "php$v" "php$v-fpm" "php$v-pdo" "php$v-pdo_sqlite"; then \
            echo "php$v" > /etc/pistil-php; \
            break; \
        fi; \
    done; \
    test -s /etc/pistil-php; \
    php="$(cat /etc/pistil-php)"; \
    apk add --no-cache nginx; \
    mkdir -p /usr/local/bin /usr/local/sbin; \
    ln -sf "/usr/bin/$php" /usr/local/bin/php; \
    ln -sf "/usr/sbin/php-fpm${php#php}" /usr/local/sbin/php-fpm; \
    ln -sf /etc/pistil/php.ini "/etc/$php/conf.d/50-pistil.ini"; \
    rm -rf /etc/nginx/http.d/* "/etc/$php/php-fpm.d"/*

COPY rootfs /
# The changelog, for the What's new page
COPY CHANGELOG.md /opt/pistil/CHANGELOG.md

WORKDIR /opt/pistil
