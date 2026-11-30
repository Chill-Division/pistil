# Developing PISTIL

How to run PISTIL on your own PC with made-up grows, run the tests, and put out a release. No Home Assistant needed. Read [AGENTS.md](AGENTS.md) first for the rules every change follows, and [docs/spec.md](docs/spec.md) for how PISTIL works.

## What's where

```
pistil/                      the Home Assistant app (its slug is pistil)
  config.yaml, Dockerfile    what Home Assistant builds and runs
  CHANGELOG.md, DOCS.md      What's new, and the app's Documentation tab
  rootfs/                    copied into the image as it is
    etc/                     nginx, PHP-FPM, start-up and the background loop
    opt/pistil/
      public/                the web folder: index.php, CSS, JS, fonts, icons
      src/                   the PHP, one class per file (Pistil\Schedule is src/Schedule.php)
      views/                 the page templates
      bin/                   start-up (migrate.php) and the background loop (worker.php)
tests/
  run.php                    runs every PHP test
  run_js.sh                  runs the JavaScript tests in a headless browser
  container_smoke.sh         starts the real image, new and upgraded (CI, needs Docker)
  make_fixture.php           saves this version's database, at each release
  fixtures/db/               every release's saved database, for the upgrade tests
  fixtures/photos/           drawings that stand in for grow photos (draw_demo_photos.py)
  php/                       the PHP tests
  js/                        the JavaScript tests
  ha_standin.php             a stand-in for Home Assistant's API
  seed_demo_data.php         made-up rooms, cultivars, grows, photos and climate
  dev_server.php             routing for PHP's built-in server
  capture_screenshots.php    takes the screenshots in docs/screenshots
docs/spec.md                 how PISTIL works, and the decisions behind it
docs/screenshots/            every page on a desktop and a phone, for WALKTHROUGH.md
```

## Run it

You need PHP 8.1 or newer with the SQLite extension (`sudo apt install php-cli php-sqlite3` on Ubuntu, WSL works fine).

```bash
export PISTIL_DATA_DIR=/tmp/pistil-dev
php tests/seed_demo_data.php
php -S 127.0.0.1:8421 -t pistil/rootfs/opt/pistil/public tests/dev_server.php
```

Open <http://127.0.0.1:8421/>. `PISTIL_DATA_DIR` keeps the database and photos in a scratch folder instead of `/data`. The app never sets it.

- `php tests/seed_demo_data.php --force` wipes the scratch database and adds the made-up data again. Its dates are relative to today, so GR1 is always in flower and GR2 in vege.
- `PISTIL_NOW="2026-11-30 09:00"` pretends it's that time, for screenshots that always look the same.
- Both themes matter. The sun and moon button switches them, and the choice is kept in the browser under `pistil-theme`.
- CSS and JS are cache-busted by version (`?v=0.1.0`). If a change doesn't show, hard-refresh with Ctrl+Shift+R.

### With Home Assistant's API

`tests/ha_standin.php` stands in for Home Assistant, so the climate job and the dashboard entities can be tried without one:

```bash
STANDIN_DIR=/tmp/pistil-standin php -S 127.0.0.1:8899 tests/ha_standin.php
```

Then run the dev server and the background loop with `PISTIL_SUPERVISOR_URL=http://127.0.0.1:8899 SUPERVISOR_TOKEN=test-token`. The stand-in's comment says what files it answers from and where it logs what it was sent.

## Tests

```bash
php tests/run.php            # every PHP test
php tests/run.php schedule   # only the files with "schedule" in their name
bash tests/run_js.sh         # the JavaScript tests, in headless Chrome or Edge
```

The tests need nothing installed past PHP. Each test file runs on its own scratch data folder, and the page tests start PHP's built-in server on a free port on this PC only. Any PHP warning, notice or deprecation fails the test, where the app itself would only log it.

Add a test with every fix. The schedule tests matter most: anything that touches dates must keep `Schedule::violations()` empty.

### What CI runs

`.github/workflows/ci.yml` runs on every pull request, every push to `main`, and weekly, to catch Home Assistant or Alpine changing under PISTIL:

- the PHP tests on PHP 8.1, 8.2, 8.3, 8.4 and 8.5
- the app image built on Home Assistant's base image for Alpine 3.21 and the latest one, each for x86 and ARM (as on a Raspberry Pi or a Home Assistant Green). Each image checks its nginx and PHP-FPM settings, runs the PHP tests inside itself, and `tests/container_smoke.sh` starts it the way Home Assistant does, as a new install and as an upgrade from every saved release
- the JavaScript tests in Chrome, and the shell scripts with shellcheck

### Upgrades

People skip versions, so every release must upgrade every older database. When the database changes, add a step to `Schema::steps()` (never edit a released one). `tests/php/test_upgrades.php` loads every saved release from `tests/fixtures/db`, upgrades it, and checks it ends up the same shape as a new database, with every row kept, every rule holding and every page opening. It also tries jumps of several steps at once, and upgrades that fail half way, which must change nothing.

### Screenshots

[WALKTHROUGH.md](WALKTHROUGH.md) shows every page from `docs/screenshots`. Retake them all when a page changes:

```bash
php tests/capture_screenshots.php
php tests/capture_screenshots.php --only=grow,settings   # just these
```

It seeds the demo data in a scratch folder on a fixed day, runs the background loop against the Home Assistant stand-in, then screenshots each page 1280 pixels wide for a desktop and 390 wide for a phone, plus the Today and grow pages in the dark theme and the What's new pop-up. It needs Chrome, Chromium or Edge (Windows Edge works from WSL), and takes about six minutes. With Python and Pillow installed, it shrinks the pictures to 256 colours. Add a new page to the list in the script, and to the walkthrough.

### Logs

PISTIL logs to `/data/logs/pistil.log` (on a dev PC, `logs/` in the scratch folder), and to Home Assistant's Log tab. The Settings page shows the latest problems and the whole log, with a download for support. Errors carry a reference that the error page shows.

## Release checklist

1. Bump the version in `pistil/config.yaml` and `VERSION` in `pistil/rootfs/opt/pistil/src/bootstrap.php`. They must match.
2. Add an entry to the top of `pistil/CHANGELOG.md`, written for the people using PISTIL. What changed for them, not how.
3. If the database changed, add a new step in `src/Schema.php`, with tests for what it does.
4. Save this version's database with `php tests/make_fixture.php` and commit `tests/fixtures/db/pistil-<version>.sql`. Every later version must upgrade it.
5. If a page changed, retake the screenshots (`php tests/capture_screenshots.php`) and check [WALKTHROUGH.md](WALKTHROUGH.md) still says what they show.
6. Run every test, then open a pull request and let CI finish. Home Assistant offers the update to everyone as soon as it's merged to `main`.
