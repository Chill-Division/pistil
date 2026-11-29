<?php

/**
 * Saves a database made by this version of PISTIL, full of made-up data, as
 * tests/fixtures/db/pistil-<version>.sql.
 *
 *   php tests/make_fixture.php           at each release, then commit the file
 *   php tests/make_fixture.php --force   to remake the current version's
 *                                        fixture, only while it's unreleased
 *
 * tests/php/test_upgrades.php upgrades every fixture to the current version,
 * because people skip versions (0.1 straight to 0.4) and every one must
 * upgrade safely. A released fixture must never change: it's what that
 * version really left behind.
 */

declare(strict_types=1);

$repo = dirname(__DIR__);
$scratch = sys_get_temp_dir() . '/pistil-fixture-' . getmypid();
@mkdir($scratch, 0755, true);
putenv("PISTIL_DATA_DIR=$scratch");
putenv('PISTIL_TZ=Pacific/Auckland');
putenv('PISTIL_NOW=2026-11-30 09:00:00 Pacific/Auckland');

// The demo data, made fresh by this version
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$repo/tests/seed_demo_data.php") . ' --force 2>&1', $out, $code);
if ($code !== 0) {
    fwrite(STDERR, implode("\n", $out) . "\n");
    exit(1);
}

require "$repo/pistil/rootfs/opt/pistil/src/bootstrap.php";
require "$repo/tests/lib/database.php";

use Pistil\Batches;
use Pistil\Checkpoints;
use Pistil\Config;
use Pistil\Db;
use Pistil\Grows;
use Pistil\Planner;
use Pistil\Rooms;
use Pistil\Settings;

$version = Pistil\VERSION;
$target = "$repo/tests/fixtures/db/pistil-$version.sql";
if (is_file($target) && !in_array('--force', $argv, true)) {
    fwrite(STDERR, "$target already exists. Released fixtures never change. Use --force only while $version is unreleased.\n");
    exit(1);
}

// A little of everything the seed doesn't cover, so every table has rows
$pdo = Db::open(Config::dbPath());
$grows = Db::all($pdo, 'SELECT id FROM grows ORDER BY id');
$firstBatch = (int) Db::value($pdo, 'SELECT id FROM grow_cultivars ORDER BY id LIMIT 1');
Batches::rename($pdo, $firstBatch, 'GR1-MOTHER-01', 'Sam');
Settings::set($pdo, 'batch_format', '{YY}{MM}{DD}-{cultivar}');
Settings::set($pdo, 'fade_label', 'Athena Fade');
$flip = (int) Db::value($pdo, "SELECT id FROM checkpoints WHERE kind = 'flip' ORDER BY id LIMIT 1");
Checkpoints::addExtra($pdo, (int) $grows[0]['id'], 'Lollipop', $flip, 14, 'Sam');
Db::insert($pdo, 'photos', [
    'grow_id' => (int) $grows[0]['id'], 'grow_cultivar_id' => $firstBatch, 'taken_at' => '2026-11-28T10:15:00+13:00',
    'caption' => 'Canopy, flower day 38', 'file' => $grows[0]['id'] . '/20261128-101500-0123456789ab.jpg',
    'thumb' => $grows[0]['id'] . '/20261128-101500-0123456789ab-t.jpg', 'width' => 2560, 'height' => 1920, 'bytes' => 912345,
    'uploaded_at' => '2026-11-28T10:16:00+13:00', 'uploaded_by' => 'Sam',
]);
$spare = Rooms::save($pdo, ['name' => 'GR5', 'canopy_m2' => '6', 'reset_days' => '2', 'light_entity' => '', 'lights_on' => '06:00', 'vege_hours' => '18', 'flower_hours' => '12'], [], null);
$cancelled = Planner::save($pdo, ['room_id' => $spare, 'start' => 'date', 'start_date' => '2027-01-10', 'rows' => [['cultivar_id' => (int) Db::value($pdo, 'SELECT id FROM cultivars ORDER BY id LIMIT 1'), 'canopy_m2' => '6']]], 'Sam');
Grows::cancel($pdo, $cancelled, 'Sam');
Rooms::retire($pdo, $spare);
Pistil\Settings::setMeta($pdo, 'form_secret', str_repeat('f', 64));

@mkdir(dirname($target), 0755, true);
file_put_contents($target, dumpDatabase($pdo));
echo "Saved $target (" . number_format(filesize($target)) . " bytes, database step " . Pistil\Schema::version($pdo) . ")\n";
foreach (rowCounts($pdo) as $table => $count) {
    echo "  $table: $count\n";
}
