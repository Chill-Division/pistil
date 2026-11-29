<?php

/**
 * The database: a new one gets every table, opening it again changes
 * nothing, a database from a newer PISTIL is refused rather than damaged,
 * and the tables refuse values of the wrong kind (src/Schema.php).
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Config;
use Pistil\Db;
use Pistil\Schema;
use Pistil\UserError;

$pdo = freshDb();
check('A new database is on the latest step', Schema::version($pdo), Schema::LATEST);

$tables = array_column(Db::all($pdo, "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name"), 'name');
foreach (['meta', 'settings', 'rooms', 'room_sensors', 'cultivars', 'cultivar_extras', 'grows', 'grow_cultivars', 'checkpoints', 'photos', 'climate_periods', 'events'] as $table) {
    checkTrue("Table $table exists", in_array($table, $tables, true));
}
check('Foreign keys are on', (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn(), 1);
check('Write-ahead logging is on', strtolower((string) $pdo->query('PRAGMA journal_mode')->fetchColumn()), 'wal');

// Opening it again (every page does) changes nothing
$path = $GLOBALS['TEST_DATA_DIR'] . '/reopen.db';
$first = Db::open($path);
makeRoom($first);
$first = null;
$again = Db::open($path);
check('Opening again keeps the data', (int) Db::value($again, 'SELECT COUNT(*) FROM rooms'), 1);
check('Opening again stays on the latest step', Schema::version($again), Schema::LATEST);
Schema::migrate($again);
check('Migrating an up-to-date database is a no-op', Schema::version($again), Schema::LATEST);

// Two processes starting at once (the start-up script and the first page)
$path2 = $GLOBALS['TEST_DATA_DIR'] . '/race.db';
$a = Db::open($path2);
$b = Db::open($path2);
Schema::migrate($a);
Schema::migrate($b);
check('Two openers end on the same step', [Schema::version($a), Schema::version($b)], [Schema::LATEST, Schema::LATEST]);

// A database from a newer PISTIL (a backup restored under an older one)
$newer = Db::open($GLOBALS['TEST_DATA_DIR'] . '/newer.db');
$newer->exec('PRAGMA user_version = ' . (Schema::LATEST + 1));
checkThrows('A newer database is refused, not touched', static fn () => Schema::migrate($newer), UserError::class, 'newer version of PISTIL');
check('and is left on its own step', Schema::version($newer), Schema::LATEST + 1);

// The tables keep their types (STRICT) and rules (CHECK)
$now = '2026-11-30T09:00:00+13:00';
checkThrows('Canopy must be a number', static fn () => $pdo->exec("INSERT INTO rooms (name, canopy_m2, reset_days, created_at, updated_at) VALUES ('X', 'lots', 2, '$now', '$now')"), PDOException::class);
checkThrows('Canopy must be more than 0', static fn () => $pdo->exec("INSERT INTO rooms (name, canopy_m2, reset_days, created_at, updated_at) VALUES ('X', 0, 2, '$now', '$now')"), PDOException::class);
checkThrows('A checkpoint kind must be one PISTIL knows', static function () use ($pdo, $now): void {
    $roomId = makeRoom($pdo, ['name' => 'Kinds']);
    $pdo->exec("INSERT INTO grows (room_id, code, canopy_m2, reset_days, vege_days, created_at, updated_at) VALUES ($roomId, 'K #1', 10, 2, 10, '$now', '$now')");
    $growId = (int) $pdo->lastInsertId();
    $pdo->exec("INSERT INTO checkpoints (grow_id, kind, name, anchor_rule, planned_date, baseline_date, created_at, updated_at) VALUES ($growId, 'party', 'Party', 'fixed', '2026-12-01', '2026-12-01', '$now', '$now')");
}, PDOException::class);
checkThrows('An anchored checkpoint needs its anchor', static function () use ($pdo, $now): void {
    $growId = (int) Db::value($pdo, 'SELECT id FROM grows LIMIT 1');
    $pdo->exec("INSERT INTO checkpoints (grow_id, kind, name, anchor_rule, planned_date, baseline_date, created_at, updated_at) VALUES ($growId, 'flip', 'Flip', 'checkpoint', '2026-12-01', '2026-12-01', '$now', '$now')");
}, PDOException::class);
checkThrows('An anchor must be a real checkpoint', static function () use ($pdo, $now): void {
    $growId = (int) Db::value($pdo, 'SELECT id FROM grows LIMIT 1');
    $pdo->exec("INSERT INTO checkpoints (grow_id, kind, name, anchor_rule, anchor_id, planned_date, baseline_date, created_at, updated_at) VALUES ($growId, 'flip', 'Flip', 'checkpoint', 999999, '2026-12-01', '2026-12-01', '$now', '$now')");
}, PDOException::class);

// Transactions: all or nothing
$before = (int) Db::value($pdo, 'SELECT COUNT(*) FROM rooms');
try {
    Db::transaction($pdo, static function () use ($pdo): void {
        makeRoom($pdo, ['name' => 'Half']);
        throw new RuntimeException('stop half way');
    });
} catch (RuntimeException $e) {
}
check('A failed transaction saves nothing', (int) Db::value($pdo, 'SELECT COUNT(*) FROM rooms'), $before);
Db::transaction($pdo, static function () use ($pdo): void {
    Db::transaction($pdo, static fn () => makeRoom($pdo, ['name' => 'Inner']));
    makeRoom($pdo, ['name' => 'Outer']);
});
check('A transaction inside another joins it', (int) Db::value($pdo, 'SELECT COUNT(*) FROM rooms'), $before + 2);
checkThrows('Table names are checked', static fn () => Db::insert($pdo, 'rooms; DROP TABLE rooms', ['name' => 'x']), InvalidArgumentException::class);

// Where things live: /data in the app, the scratch folder here
check('The database lives in the data folder', Config::dbPath(), $GLOBALS['TEST_DATA_DIR'] . '/pistil.db');
check('Photos live in the data folder', Config::photosDir(), $GLOBALS['TEST_DATA_DIR'] . '/photos');
putenv('PISTIL_DATA_DIR');
if (!is_dir('/data')) {
    checkThrows('With no /data the app refuses to start', static fn () => Config::dataDir(), RuntimeException::class, '/data');
} else {
    check('With /data the app uses it', Config::dataDir(), '/data');
}
putenv('PISTIL_DATA_DIR=' . $GLOBALS['TEST_DATA_DIR']);

finish();
