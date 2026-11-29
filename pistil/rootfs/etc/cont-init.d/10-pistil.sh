#!/usr/bin/with-contenv sh
# Runs once at start-up, before nginx, PHP-FPM and the background loop.
# Makes sure PISTIL's folders exist in /data (the only folder that survives
# updates) and brings the database up to date, so any upgrade problem shows
# in the app's log straight away.
set -e
mkdir -p /data/photos
/usr/local/bin/php /opt/pistil/bin/migrate.php
