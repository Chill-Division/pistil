#!/bin/bash
# Runs PISTIL's JavaScript tests (tests/js/run.html) in a headless browser:
# Chrome or Chromium where there is one (CI), or Windows Edge from WSL.
# Prints each check and exits 1 if any failed.

set -u
here="$(cd "$(dirname "$0")" && pwd)"
page="$here/js/run.html"

browser=""
for candidate in google-chrome google-chrome-stable chromium chromium-browser; do
    if command -v "$candidate" >/dev/null 2>&1; then
        browser="$candidate"
        break
    fi
done
edge="/mnt/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe"
profile="$(mktemp -d)"
trap 'rm -rf "$profile"' EXIT

if [ -n "$browser" ]; then
    out="$("$browser" --headless=new --disable-gpu --no-first-run --user-data-dir="$profile" \
        --allow-file-access-from-files --dump-dom "file://$page" 2>/dev/null)"
elif [ -x "$edge" ] && command -v wslpath >/dev/null 2>&1; then
    out="$("$edge" --headless=new --disable-gpu --no-first-run --user-data-dir="$(wslpath -w "$profile")" \
        --allow-file-access-from-files --dump-dom "file:///$(wslpath -w "$page" | sed 's#\\#/#g')" 2>/dev/null)"
else
    echo "No Chrome, Chromium or Edge to run the JavaScript tests in." >&2
    exit 1
fi

# The tally is in <pre id="out">, written by tests/js/harness.js
text="$(printf '%s' "$out" | sed -n '/<pre id="out">/,/<\/pre>/p' | sed 's/<[^>]*>//g' | sed 's/&gt;/>/g; s/&lt;/</g; s/&quot;/"/g; s/&amp;/\&/g')"
echo "$text"
if printf '%s' "$out" | grep -q 'data-result="pass"'; then
    exit 0
fi
exit 1
