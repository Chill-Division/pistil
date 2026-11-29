# AGENTS.md

Rules for AI coding assistants and people working on PISTIL. AI tools read this file automatically (Claude Code through `CLAUDE.md`). [DEVELOPMENT.md](DEVELOPMENT.md) covers running PISTIL on a dev PC and the tests, and [docs/spec.md](docs/spec.md) is how it works.

PISTIL runs on cultivation facilities' own Home Assistant boxes, some of them a Raspberry Pi or a Home Assistant Green. It has to stay small, steady and easy to keep up for years.

## 1. Only /data survives (absolute rule)

PISTIL runs as a Home Assistant app in a container. Everything outside `/data` is wiped on every update.

- The database is `/data/pistil.db` and photos are under `/data/photos/<grow id>/`. These paths must never change.
- `Config::dataDir()` refuses to run without `/data`, rather than save somewhere that's wiped. `PISTIL_DATA_DIR` points tests and dev PCs at a scratch folder. The app never sets it.
- The app's slug is `pistil` and must never change. Home Assistant would treat a new slug as a different app, cut off from every install's data.

## 2. The database upgrades itself, from any older version

People can't run an upgrade by hand, and they skip versions (0.1 straight to 0.4). Every release must upgrade every older database in place, safely, as well as making a new one.

- `src/Schema.php` holds numbered steps (`steps()`), and every start runs any still to do, in order. Never edit or renumber a released step. Add a new one at the end, and keep every grow, photo and climate reading.
- An upgrade is all or nothing. A copy of the database goes in `/data/backups` first, every step runs in one transaction with foreign keys off (so a step can rebuild a table), and every foreign key and the file are checked before anything is saved. Don't work around any of that.
- A database from a newer PISTIL is refused, never touched.
- At each release, save that version's database with `php tests/make_fixture.php` and commit it. `tests/php/test_upgrades.php` upgrades every saved release to the current one and checks rows, shape, rules and pages, and CI starts the real image on each of them. A released fixture never changes.
- Times are stored with their offset (`Clock::stamp()`), dates as `Y-m-d`. Ask `Clock` for now and today, never `date()` or SQLite's `CURRENT_TIMESTAMP`.

## 3. The schedule rule

Every checkpoint that isn't ticked off sits exactly `offset_days` from what it hangs off. Ticked-off checkpoints never move.

- Change dates only through `Schedule` (`move`, `complete`, `reopen`, `anchorTo`, `remove`), via `Checkpoints` and `Grows`. Never `UPDATE checkpoints SET planned_date` anywhere else.
- When a change would move other checkpoints, the person chooses first. Never move dates they haven't seen.
- `tests/php/test_schedule*.php` check the rule after every step, including a few thousand random ones. Run them after any change near dates.

## 4. Home Assistant

- Only the Supervisor (ingress) can reach PISTIL. nginx allows `172.30.32.2` and nothing else, so there's no login of its own. Who did what comes from the ingress headers.
- Every address in a page is relative (`?p=grow&id=3`, `css/pistil.css`). Home Assistant shows PISTIL under a deep ingress path, and anything starting with `/` leaves it.
- No framing rules (`X-Frame-Options`, `frame-ancestors`). Home Assistant shows PISTIL in a frame.
- Calls to Home Assistant go through `src/HomeAssistant.php` and must never break a page or the background loop when Home Assistant is slow or restarting.
- Say "app" to the people using it, and Settings → Apps. Keep "add-on" for the technical side (the add-on image, `config.yaml`).

## 5. PHP, and nothing else to install

- PHP 8.1 or newer on dev PCs. The image takes PHP 8.4, or 8.3 or 8.5 when its Alpine has no 8.4, so it keeps building as Home Assistant's base image moves on. CI tests 8.1 to 8.5. The code must run on all of them, and the tests fail on any PHP warning or deprecation.
- The image has PHP's core with PDO and SQLite only. No mbstring, ctype, curl, GD, intl or sessions. `tests/php/test_static_checks.php` fails on any of them. PHP's config lives in `/etc/pistil`, not a version's own folder.
- No Composer packages, no build step, no framework. Pages are made on the server and the JavaScript is small, plain and optional.
- Nothing loads from the internet. Pico CSS, Inter and the icons ship with the app, so it works on a box that's offline.
- The phone shrinks photos before sending them, so the box never has to.
- The only background work is one short PHP run a minute (`bin/worker.php`).

## 6. Logging

- Problems go through `src/Log.php`, which writes `/data/logs/pistil.log` (rotated so it stays near 2 MB) and Home Assistant's Log tab. Never call `error_log()` directly, and never `echo` from the background loop.
- An unexpected error is logged with its reference, and the person sees that reference on the error page.
- Log what someone fixing a problem needs: what failed, where, and why. Never passwords, tokens or form contents. A problem that repeats every minute is logged once, then again when it's fixed.
- Logging must never break anything. If the log can't be written, carry on.

## 7. Words and looks

- New Zealand English, with macrons on te reo Māori words.
- No semicolons and no em or en dashes in anything people read, on screen or in the docs. Few colons. The static checks look.
- Say something "takes precedence" or "has priority", never that it "wins".
- The Chill Division brand guide has priority. PISTIL's colour is Rose (#BE185D buttons, #9D174D hover and small text, #F472B6 on dark), on the GRACe layout with Inter and pill buttons.
- Use made-up cultivar names (Cultivar A, B, C) in tests, demo data and screenshots. Never real ones.

## 8. Tests and releases

- Every fix gets a test that fails without it. Run `php tests/run.php` and `bash tests/run_js.sh` before every commit. CI runs everything on every pull request and weekly. That's PHP 8.1 to 8.5, and the app image on an older and the latest Home Assistant base, x86 and ARM, started as a new install and as an upgrade from every release.
- A release bumps the version in `pistil/config.yaml` and `src/bootstrap.php`, with a new entry at the top of `pistil/CHANGELOG.md`, written for growers (what changed for them, not how).
- Batch IDs (`src/Batches.php`) follow their format and dates only until the batch starts. After that, or once typed, they never change by themselves.
- PISTIL is under the Apache 2.0 licence ([LICENSE](LICENSE)). Anything added from elsewhere must allow that, and keeps its own notice (Pico CSS, Inter's OFL.txt, the Lucide note in src/Web/Icons.php).
