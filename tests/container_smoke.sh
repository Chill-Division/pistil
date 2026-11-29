#!/bin/bash
# Starts the app image the way Home Assistant does (s6 running nginx,
# PHP-FPM and the background loop, with /data mounted), and checks it works:
# once as a new install, then once from every release's saved database
# (tests/fixtures/db), as an in-place upgrade.
#
#   bash tests/container_smoke.sh IMAGE [amd64|arm64]
#
# CI runs it on every image it builds. It needs Docker.

set -euo pipefail
image="$1"
platform="${2:-amd64}"
repo="$(cd "$(dirname "$0")/.." && pwd)"
failures=0

php_in_image() {
    docker run --rm --platform "linux/$platform" -v "$repo:/repo:ro" "$@"
}

check() {
    local label="$1"
    shift
    if "$@"; then
        echo "[PASS] $label"
    else
        echo "[FAIL] $label"
        failures=$((failures + 1))
    fi
}

latest="$(php_in_image --entrypoint /usr/local/bin/php "$image" -r 'require "/repo/pistil/rootfs/opt/pistil/src/bootstrap.php"; echo Pistil\Schema::LATEST;')"
echo "The latest database step is $latest"

run_case() {
    local name="$1" fixture="$2" data cid up="" step from=""
    data="$(mktemp -d)"
    if [ -n "$fixture" ]; then
        from="$(sed -n 's/^PRAGMA user_version = \([0-9]*\);$/\1/p' "$repo/$fixture")"
        docker run --rm --platform "linux/$platform" -v "$data:/data" -v "$repo:/repo:ro" --entrypoint /usr/local/bin/php "$image" \
            -r 'require "/repo/tests/lib/database.php"; loadDatabase(file_get_contents($argv[1]), "/data/pistil.db");' "/repo/$fixture"
    fi

    cid="$(docker run -d --platform "linux/$platform" -v "$data:/data" "$image")"
    for _ in $(seq 1 90); do
        if docker exec "$cid" wget -qO- http://127.0.0.1:8420/health 2>/dev/null | grep -qx ok; then
            up=yes
            break
        fi
        sleep 2
    done
    check "$name: the app starts and answers" test -n "$up"
    for page in today rooms cultivars settings logs; do
        check "$name: the $page page opens" sh -c "docker exec $cid wget -qO- 'http://127.0.0.1:8420/?p=$page' | grep -q PISTIL"
    done
    step="$(docker exec "$cid" /usr/local/bin/php -r 'echo (new PDO("sqlite:/data/pistil.db"))->query("PRAGMA user_version")->fetchColumn();')"
    check "$name: the database is on the latest step (it says $step)" test "$step" = "$latest"
    check "$name: the photo folder is there" docker exec "$cid" test -d /data/photos
    if [ -n "$from" ] && [ "$from" -lt "$latest" ]; then
        check "$name: a copy was kept from before the upgrade" sh -c "docker exec $cid sh -c 'ls /data/backups/pistil-step$from-*.db' >/dev/null"
    fi
    # Only Home Assistant's ingress may get in: the container's own network
    # address is refused, like any other device on the network would be
    check "$name: nothing on the network but Home Assistant gets in" sh -c "! docker exec $cid sh -c 'wget -qO- http://\$(hostname -i | cut -d\" \" -f1):8420/health' >/dev/null 2>&1"

    # The background loop's first pass comes 30 seconds after start-up
    sleep 40
    local logs
    logs="$(docker logs "$cid" 2>&1)"
    check "$name: start-up is in the log" grep -q 'PISTIL INFO (start-up): PISTIL .* started' <<< "$logs"
    check "$name: no errors in the log" sh -c '! printf "%s" "$1" | grep -q "PISTIL ERROR"' _ "$logs"
    check "$name: no PHP warnings in the log" sh -c '! printf "%s" "$1" | grep -q "PHP: "' _ "$logs"
    check "$name: still running after the background loop's first pass" sh -c "docker exec $cid wget -qO- http://127.0.0.1:8420/health | grep -qx ok"

    if [ "$failures" -gt 0 ]; then
        echo "--- the container's log"
        printf '%s\n' "$logs" | tail -60
    fi
    docker rm -f "$cid" >/dev/null
}

run_case "new install" ""
for fixture in tests/fixtures/db/pistil-*.sql; do
    run_case "upgrade from $(basename "$fixture" .sql)" "$fixture"
done

echo
if [ "$failures" -gt 0 ]; then
    echo "$failures CHECKS FAILED"
    exit 1
fi
echo "ALL PASSED"
