<?php

/**
 * Upgrades, the way people really do them: skipping versions.
 *
 * 1. Every released version's database (tests/fixtures/db, saved by
 *    tests/make_fixture.php at each release) upgrades in place to this
 *    version: same shape as a new database, every row kept, every rule
 *    still holding, and the pages working on it.
 * 2. Upgrades several steps at once, with made-up steps (a table rebuilt, a
 *    column added and filled, a new table), from an old database and from
 *    nothing.
 * 3. Upgrades that go wrong (a failing step, a broken foreign key, a missing
 *    step) change nothing at all, and say so in the log.
 * 4. A copy of the database is kept before each upgrade, the newest three.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';
require __DIR__ . '/../lib/database.php';

use Pistil\Clock;
use Pistil\Db;
use Pistil\Log;
use Pistil\Schedule;
use Pistil\Schema;

at('2026-11-30 09:00');
$fresh = freshDb();
$freshShape = schemaShape($fresh);
$fixtures = glob(REPO_DIR . '/tests/fixtures/db/pistil-*.sql') ?: [];
usort($fixtures, static fn (string $a, string $b): int => version_compare(basename($a, '.sql'), basename($b, '.sql')));
checkTrue('There is a saved database for at least one release', $fixtures !== []);
check('and one for this version (make it at release time with tests/make_fixture.php)', is_file(REPO_DIR . '/tests/fixtures/db/pistil-' . Pistil\VERSION . '.sql'), true);

// --- 1. Every released version upgrades in place --------------------------------------------------
foreach ($fixtures as $fixture) {
    $name = basename($fixture, '.sql');
    $dir = $GLOBALS['TEST_DATA_DIR'] . "/$name";
    mkdir($dir);
    $path = "$dir/pistil.db";
    loadDatabase((string) file_get_contents($fixture), $path);
    $raw = new PDO('sqlite:' . $path);
    $fromStep = (int) $raw->query('PRAGMA user_version')->fetchColumn();
    $before = rowCounts($raw);
    $raw = null;

    $pdo = Db::open($path);
    check("$name: upgrades to the latest step", Schema::version($pdo), Schema::LATEST);
    check("$name: ends up the same shape as a new database", shapeDifferences($freshShape, schemaShape($pdo)), []);
    $after = rowCounts($pdo);
    $lost = [];
    foreach ($before as $table => $count) {
        if (($after[$table] ?? 0) < $count) {
            $lost[] = "$table had $count rows, now " . ($after[$table] ?? 0);
        }
    }
    check("$name: every row is kept", $lost, []);
    Schema::check($pdo);
    checkTrue("$name: every foreign key and the file check out", true);
    $broken = [];
    foreach (Db::all($pdo, 'SELECT id FROM rooms') as $room) {
        $violations = Schedule::forRoom($pdo, (int) $room['id'])->violations();
        if ($violations !== []) {
            $broken[] = 'room ' . $room['id'] . ': ' . implode(', ', $violations);
        }
    }
    check("$name: every checkpoint still keeps the schedule rule", $broken, []);
    check("$name: batch IDs are still unique", (int) Db::value($pdo, 'SELECT COUNT(*) - COUNT(DISTINCT lower(batch_id)) FROM grow_cultivars'), 0);
    if ($fromStep < Schema::LATEST) {
        check("$name: a copy was kept from before the upgrade", count(glob("$dir/backups/pistil-step$fromStep-*.db") ?: []), 1);
    }
    $pdo = null;

    // The pages, on the upgraded database
    $base = startApp(['PISTIL_DATA_DIR' => $dir, 'PISTIL_NOW' => '2026-11-30 09:00:00 Pacific/Auckland']);
    $pages = ['?p=today', '?p=rooms', '?p=cultivars', '?p=settings', '?p=logs'];
    foreach (Db::all(Db::open($path), 'SELECT id FROM grows') as $grow) {
        $pages[] = '?p=grow&id=' . $grow['id'];
    }
    $failed = [];
    foreach ($pages as $page) {
        $response = request($base . $page);
        if ($response['status'] !== 200 || preg_match('/(Warning|Fatal error|Uncaught)\b.*on line/', $response['body'])) {
            $failed[] = "$page " . $response['status'];
        }
    }
    check("$name: every page opens on the upgraded database", $failed, []);
}

// The data the 0.1.0 database carried is all still there
$v010 = $GLOBALS['TEST_DATA_DIR'] . '/pistil-0.1.0/pistil.db';
if (is_file($v010)) {
    $pdo = Db::open($v010);
    check('0.1.0: a typed batch ID is still typed', [Db::value($pdo, "SELECT batch_custom FROM grow_cultivars WHERE batch_id = 'GR1-MOTHER-01'")], [1]);
    check('0.1.0: its photo is still filed against its grow', (int) Db::value($pdo, 'SELECT COUNT(*) FROM photos WHERE caption = ?', ['Canopy, flower day 38']), 1);
    check('0.1.0: the cancelled grow is still cancelled', (int) Db::value($pdo, 'SELECT COUNT(*) FROM grows WHERE cancelled_at IS NOT NULL'), 1);
    check('0.1.0: the retired room is still retired', (int) Db::value($pdo, "SELECT COUNT(*) FROM rooms WHERE name = 'GR5' AND retired_at IS NOT NULL"), 1);
    check('0.1.0: its batch format, saved as the old default, moved to the abbreviation one', Db::value($pdo, "SELECT value FROM settings WHERE key = 'batch_format'"), '{YY}{MM}{DD}-{abbr}');
    check('0.1.0: its cultivars have no abbreviation, and take 20% extra clones', Db::all($pdo, 'SELECT DISTINCT abbreviation, clone_extra_pct FROM cultivars'), [['abbreviation' => '', 'clone_extra_pct' => 20]]);
    check('0.1.0: its grows know their clones, 20% over the plants, rounded up', Db::all($pdo, 'SELECT plants, clones FROM grow_cultivars WHERE clones != (plants * 120 + 99) / 100'), []);
    check('0.1.0: no batch ID changes, as a cultivar with no abbreviation still gives its name', Pistil\Batches::refresh($pdo, null), 0);
    $pdo = null;
}

// --- 2. Skipping versions: four steps in one go -------------------------------------------------------
$steps = Schema::steps();
$steps[2] = static function (PDO $pdo): void {
    // Rebuild rooms with a new rule, the way SQLite changes a table: a new
    // table, copy, drop, rename. Only safe with foreign keys off.
    $sql = (string) $pdo->query("SELECT sql FROM sqlite_master WHERE name = 'rooms'")->fetchColumn();
    $pdo->exec(str_replace(['CREATE TABLE rooms', 'reset_days INTEGER NOT NULL CHECK (reset_days BETWEEN 0 AND 60)'], ['CREATE TABLE rooms_new', 'reset_days INTEGER NOT NULL CHECK (reset_days BETWEEN 0 AND 90)'], $sql));
    $pdo->exec('INSERT INTO rooms_new SELECT * FROM rooms');
    $pdo->exec('DROP TABLE rooms');
    $pdo->exec('ALTER TABLE rooms_new RENAME TO rooms');
};
$steps[3] = static function (PDO $pdo): void {
    $pdo->exec("ALTER TABLE grows ADD COLUMN label TEXT NOT NULL DEFAULT ''");
    $pdo->exec("UPDATE grows SET label = 'Batch run ' || code");
};
$steps[4] = static function (PDO $pdo): void {
    $pdo->exec('CREATE TABLE room_notes (id INTEGER PRIMARY KEY, room_id INTEGER NOT NULL REFERENCES rooms (id), note TEXT NOT NULL) STRICT');
    $pdo->exec('CREATE INDEX room_notes_room ON room_notes (room_id)');
    $pdo->exec("INSERT INTO room_notes (room_id, note) SELECT id, 'Moved here in step 4' FROM rooms");
};
$copyOf010 = static function (string $as): string {
    $dir = $GLOBALS['TEST_DATA_DIR'] . "/$as";
    @mkdir($dir);
    loadDatabase((string) file_get_contents(REPO_DIR . '/tests/fixtures/db/pistil-0.1.0.sql'), "$dir/pistil.db");
    return "$dir/pistil.db";
};
$open = static fn (string $path): PDO => new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$path = $copyOf010('skip');
$pdo = $open($path);
$rooms = (int) Db::value($pdo, 'SELECT COUNT(*) FROM rooms');
Schema::migrate($pdo, $steps);
check('From step 1 straight to step 4 in one go', Schema::version($pdo), 4);
check('a table rebuilt on the way keeps its rows', (int) Db::value($pdo, 'SELECT COUNT(*) FROM rooms'), $rooms);
check('and its new rule', strpos((string) Db::value($pdo, "SELECT sql FROM sqlite_master WHERE name = 'rooms'"), 'BETWEEN 0 AND 90') !== false, true);
check('and everything that pointed at it still does', $pdo->query('PRAGMA foreign_key_check')->fetchAll(), []);
check('a column added and filled on the way', Db::value($pdo, "SELECT label FROM grows WHERE code = 'GR1 #1'"), 'Batch run GR1 #1');
check('a new table made and filled on the way', (int) Db::value($pdo, 'SELECT COUNT(*) FROM room_notes'), $rooms);
check('foreign keys are back on afterwards', (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn(), 1);
$copies = glob(dirname($path) . '/backups/pistil-step1-*.db') ?: [];
check('A copy from before the upgrade was kept', count($copies), 1);
check('and it is the database as it was, at step 1', (int) $open($copies[0])->query('PRAGMA user_version')->fetchColumn(), 1);
checkTrue('The upgrade is in the log', strpos(Log::recent(1)[0]['msg'], 'Upgraded the database from step 1 to 4') === 0);
Schema::migrate($pdo, $steps);
check('Running it again does nothing more', [Schema::version($pdo), count(glob(dirname($path) . '/backups/pistil-step*.db') ?: [])], [4, 1]);

$new = $open($GLOBALS['TEST_DATA_DIR'] . '/new-install.db');
Schema::migrate($new, $steps);
check('A new install runs every step from nothing', Schema::version($new), 4);
check('and has no copy, as there was nothing to copy', is_dir($GLOBALS['TEST_DATA_DIR'] . '/backups'), false);
$upgradedShape = schemaShape($pdo);
check('A new install and an upgraded one end up the same shape', shapeDifferences(schemaShape($new), $upgradedShape), []);

// --- 3. Upgrades that go wrong change nothing ---------------------------------------------------------
$failing = $steps;
$failing[3] = static function (PDO $pdo): void {
    $pdo->exec("ALTER TABLE grows ADD COLUMN label TEXT NOT NULL DEFAULT ''");
    throw new RuntimeException('step 3 fell over half way');
};
$path = $copyOf010('fails');
$pdo = $open($path);
$shapeBefore = schemaShape($pdo);
$countsBefore = rowCounts($pdo);
checkThrows('A failing step stops the upgrade', static fn () => Schema::migrate($pdo, $failing), RuntimeException::class, 'step 3 fell over');
check('and the database is still on step 1', Schema::version($pdo), 1);
check('with step 2 undone too (all or nothing)', shapeDifferences($shapeBefore, schemaShape($pdo)), []);
check('and every row as it was', rowCounts($pdo), $countsBefore);
checkTrue('The log says what happened', strpos(Log::recent(1)[0]['msg'], 'Upgrading the database from step 1 failed, so it was left as it was: step 3 fell over half way') === 0);
Schema::migrate($pdo, $steps);
check('Once the step is fixed, the same database upgrades', Schema::version($pdo), 4);

$breaking = $steps;
$breaking[3] = static fn (PDO $pdo) => $pdo->exec('DELETE FROM cultivars');
$path = $copyOf010('breaks-keys');
$pdo = $open($path);
checkThrows('A step that leaves rows pointing at nothing is refused', static fn () => Schema::migrate($pdo, $breaking), RuntimeException::class, 'point at rows that are missing');
check('and nothing changes', [Schema::version($pdo), (int) Db::value($pdo, 'SELECT COUNT(*) FROM cultivars')], [1, 4]);

$gap = $steps;
unset($gap[3]);
$pdo = $open($copyOf010('gap'));
checkThrows('A missing step is caught, not skipped', static fn () => Schema::migrate($pdo, $gap), LogicException::class, 'Upgrade step 3 is missing');
check('and nothing changes', Schema::version($pdo), 1);

// --- 4. Copies are kept, the newest three ------------------------------------------------------------
$path = $copyOf010('copies');
for ($i = 1; $i <= 5; $i++) {
    Clock::freeze('2026-11-30 10:0' . $i . ':00 Pacific/Auckland');
    $pdo = $open($path);
    $pdo->exec('PRAGMA user_version = 0');
    // Back to an empty schema each time, so there's an upgrade to do
    foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $pdo->exec("DROP TABLE \"$table\"");
    }
    $pdo->exec('PRAGMA user_version = 1');
    Schema::migrate($pdo, [1 => static fn () => null, 2 => static fn () => null]);
}
check('After five upgrades, the three newest copies are kept', count(glob(dirname($path) . '/backups/pistil-step*.db') ?: []), Schema::KEEP_COPIES);

finish();
