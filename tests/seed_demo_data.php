<?php

/**
 * Fills a scratch database with made-up rooms, cultivars, grows at every
 * stage, photos and two weeks of climate, for trying PISTIL on a dev PC and
 * taking screenshots (tests/capture_screenshots.php). Cultivar names are
 * Cultivar A to D, never real ones (the brand guide keeps real names out of
 * pictures), and the photos are drawings (tests/fixtures/photos).
 *
 *   PISTIL_DATA_DIR=/tmp/pistil-dev php tests/seed_demo_data.php [--force]
 *
 * It refuses the app's real /data, and a database that already has rooms
 * unless --force is given. Dates are relative to today (or PISTIL_NOW).
 */

declare(strict_types=1);

$dataDir = getenv('PISTIL_DATA_DIR') ?: '';
if ($dataDir === '' || realpath($dataDir) === '/data') {
    fwrite(STDERR, "Set PISTIL_DATA_DIR to a scratch folder first. This never touches /data.\n");
    exit(1);
}
if (!is_dir($dataDir)) {
    mkdir($dataDir, 0755, true);
}

require __DIR__ . '/../pistil/rootfs/opt/pistil/src/bootstrap.php';

use Pistil\Checkpoints;
use Pistil\Clock;
use Pistil\Config;
use Pistil\Cultivars;
use Pistil\Dates;
use Pistil\Db;
use Pistil\Photos;
use Pistil\Planner;
use Pistil\Rooms;
use Pistil\Schedule;

$force = in_array('--force', $argv, true);
$path = Config::dbPath();
if (is_file($path)) {
    $existing = Db::open($path);
    if ((int) Db::value($existing, 'SELECT COUNT(*) FROM rooms') > 0 && !$force) {
        fwrite(STDERR, "$path already has rooms. Add --force to wipe it and start again.\n");
        exit(1);
    }
    $existing = null;
    foreach (['', '-wal', '-shm'] as $suffix) {
        @unlink($path . $suffix);
    }
    // The old photos went with the old database
    foreach (glob(Config::photosDir() . '/*/*.jpg') ?: [] as $file) {
        unlink($file);
    }
}
$pdo = Db::open($path);
$today = Clock::today();
$realNow = getenv('PISTIL_NOW') ?: null;

/** Run $fn as if it were $days from today (negative is the past), then back to today. */
$on = static function (int $days, callable $fn) use ($today, $realNow): void {
    Clock::freeze(Dates::addDays($today, $days) . ' 10:00:00');
    try {
        $fn();
    } finally {
        Clock::freeze($realNow);
    }
};
$tick = static function (int $growId, string $kind, int $lateDays = 0, ?string $cultivar = null, string $who = 'Sam', ?string $name = null) use ($pdo, $today, $on): void {
    foreach (Checkpoints::forGrow($pdo, $growId) as $c) {
        if ($c['kind'] !== $kind || $c['done_at'] !== null || ($cultivar !== null && $c['cultivar_name'] !== $cultivar) || ($name !== null && $c['name'] !== $name)) {
            continue;
        }
        $date = Dates::addDays($c['planned_date'], $lateDays);
        if ($date >= $today) {
            continue; // only what's already been due
        }
        $on(Dates::diff($today, $date), static function () use ($pdo, $c, $date, $who): void {
            Checkpoints::complete($pdo, (int) $c['id'], $date, Schedule::MOVE, $who);
        });
    }
};

// --- Rooms ------------------------------------------------------------------------
$room = static fn (array $values, array $sensors = []): int => Rooms::save($pdo, $values + [
    'reset_days' => '2', 'light_entity' => '', 'lights_on' => '06:00', 'vege_hours' => '18', 'flower_hours' => '12',
], $sensors, null);
$gr1 = $room(['name' => 'GR1', 'canopy_m2' => '12', 'light_entity' => 'switch.gr1_lights'], ['temperature' => ['sensor.gr1_climate_1_temperature', 'sensor.gr1_climate_2_temperature'], 'humidity' => ['sensor.gr1_climate_1_humidity', 'sensor.gr1_climate_2_humidity']]);
$gr2 = $room(['name' => 'GR2', 'canopy_m2' => '10'], ['temperature' => ['sensor.gr2_climate_1_temperature'], 'humidity' => ['sensor.gr2_climate_1_humidity'], 'vpd' => ['sensor.gr2_climate_1_vpd']]);
$gr3 = $room(['name' => 'GR3', 'canopy_m2' => '8', 'reset_days' => '3']);
$room(['name' => 'GR4', 'canopy_m2' => '10']);

// --- Cultivars ----------------------------------------------------------------------
$cultivar = static fn (array $values, array $extras): int => Cultivars::save($pdo, $values + ['notes' => ''], $extras, null);
// A to C have abbreviations (batch IDs end with them), D shows the name instead
$a = $cultivar(['name' => 'Cultivar A', 'abbreviation' => 'CA', 'rooting_days' => '14', 'vege_days' => '10', 'flower_days' => '63', 'dry_days' => '10', 'plants_per_m2' => '9', 'fade_days' => '7'],
    [['name' => 'Defoliate', 'when' => 'flower_day', 'days' => '21'], ['name' => 'Second defoliation', 'when' => 'flower_day', 'days' => '42']]);
$b = $cultivar(['name' => 'Cultivar B', 'abbreviation' => 'CB', 'clone_extra_pct' => '15', 'rooting_days' => '12', 'vege_days' => '8', 'flower_days' => '56', 'dry_days' => '12', 'plants_per_m2' => '6', 'fade_days' => '0'],
    [['name' => 'Defoliate', 'when' => 'flower_day', 'days' => '21']]);
$c = $cultivar(['name' => 'Cultivar C', 'abbreviation' => 'CC', 'rooting_days' => '14', 'vege_days' => '14', 'flower_days' => '70', 'dry_days' => '10', 'plants_per_m2' => '4', 'fade_days' => '10'],
    [['name' => 'Lollipop', 'when' => 'vege_day', 'days' => '7'], ['name' => 'Defoliate', 'when' => 'flower_day', 'days' => '21'], ['name' => 'Check trichomes', 'when' => 'before_harvest', 'days' => '5']]);
$cultivar(['name' => 'Cultivar D', 'rooting_days' => '14', 'vege_days' => '10', 'flower_days' => '60', 'dry_days' => '10', 'plants_per_m2' => '9', 'fade_days' => '7'],
    [['name' => 'Defoliate', 'when' => 'flower_day', 'days' => '21']]);

// --- GR1: flower day 40, two cultivars, the next grow planned behind it --------------
$on(-75, static function () use ($pdo, $gr1, $a, $b): void {
    Planner::save($pdo, ['room_id' => $gr1, 'start' => 'date', 'start_date' => Dates::addDays(Clock::today(), 25), 'vege_days' => '10',
        'rows' => [['cultivar_id' => $a, 'canopy_m2' => '6'], ['cultivar_id' => $b, 'canopy_m2' => '6']], 'notes' => 'Two cultivars, split down the middle aisle.'], 'Alex');
});
$grow1 = (int) Db::value($pdo, 'SELECT MAX(id) FROM grows');
$tick($grow1, 'clone');
$tick($grow1, 'transplant');
$tick($grow1, 'flip', 0, null, 'Alex');
$tick($grow1, 'extra', 1, 'Cultivar A', 'Sam', 'Defoliate');
$tick($grow1, 'extra', 0, 'Cultivar B');
$on(-20, static function () use ($pdo, $gr1, $c): void {
    Planner::save($pdo, ['room_id' => $gr1, 'start' => 'after', 'rows' => [['cultivar_id' => $c, 'canopy_m2' => '12']]], 'Alex');
});

// --- GR2: vege day 8, with a lollipop a day overdue ------------------------------------
$on(-28, static function () use ($pdo, $gr2, $c): void {
    Planner::save($pdo, ['room_id' => $gr2, 'start' => 'date', 'start_date' => Dates::addDays(Clock::today(), 20), 'vege_days' => '',
        'rows' => [['cultivar_id' => $c, 'canopy_m2' => '9.5']]], 'Sam');
});
$grow2 = (int) Db::value($pdo, 'SELECT MAX(id) FROM grows');
$tick($grow2, 'clone');
$tick($grow2, 'transplant');

// --- GR3: harvested yesterday, resetting, then the next grow ------------------------------
$on(-90, static function () use ($pdo, $gr3, $a): void {
    Planner::save($pdo, ['room_id' => $gr3, 'start' => 'date', 'start_date' => Dates::addDays(Clock::today(), 15), 'vege_days' => '10',
        'rows' => [['cultivar_id' => $a, 'canopy_m2' => '8']]], 'Sam');
});
$grow3 = (int) Db::value($pdo, 'SELECT MAX(id) FROM grows');
foreach (['clone', 'transplant', 'flip', 'extra', 'fade'] as $kind) {
    $tick($grow3, $kind);
}
$harvest3 = Db::one($pdo, "SELECT id, planned_date FROM checkpoints WHERE grow_id = ? AND kind = 'harvest'", [$grow3]);
$on(-1, static function () use ($pdo, $harvest3): void {
    Checkpoints::complete($pdo, (int) $harvest3['id'], Clock::today(), Schedule::MOVE, 'Sam');
});
$on(-30, static function () use ($pdo, $gr3, $a, $b): void {
    Planner::save($pdo, ['room_id' => $gr3, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '4'], ['cultivar_id' => $b, 'canopy_m2' => '3']]], 'Sam');
});
$tick((int) Db::value($pdo, 'SELECT MAX(id) FROM grows'), 'clone');

// --- Photos, taken on the grows' big days -------------------------------------------------------
/** Add tests/fixtures/photos/demo-$n.jpg to a grow, as if taken $days from today. */
$photo = static function (int $growId, int $days, int $n, string $caption, ?string $cultivar = null, string $who = 'Sam') use ($pdo, $on): void {
    $gc = $cultivar === null ? null : (int) Db::value($pdo, 'SELECT id FROM grow_cultivars WHERE grow_id = ? AND name = ?', [$growId, $cultivar]);
    $on($days, static function () use ($pdo, $growId, $gc, $n, $caption, $who): void {
        $file = __DIR__ . "/fixtures/photos/demo-$n.jpg";
        Photos::store($pdo, $growId, $gc, Clock::today() . 'T09:15:00', $caption, $who, $file, str_replace('.jpg', '-t.jpg', $file));
    });
};
/** How many days from today a grow's checkpoint was done, or is planned. */
$dayOf = static function (int $growId, string $kind) use ($pdo, $today): int {
    $row = Db::one($pdo, 'SELECT MIN(planned_date) AS day FROM checkpoints WHERE grow_id = ? AND kind = ?', [$growId, $kind]);
    return Dates::diff($today, $row['day']);
};
$transplant1 = $dayOf($grow1, 'transplant');
$flip1 = $dayOf($grow1, 'flip');
$photo($grow1, $transplant1 + 2, 1, 'Settled in after the transplant');
$photo($grow1, $flip1, 2, 'Flip day, canopy filled in', null, 'Alex');
$photo($grow1, $flip1 + 22, 3, 'After defoliating', 'Cultivar A');
$photo($grow1, $flip1 + 33, 6, 'Stacking up nicely', 'Cultivar B');
$photo($grow1, -1, 4, 'Flower day 39', 'Cultivar A');
$photo($grow2, $dayOf($grow2, 'transplant') + 3, 1, 'Rooted in well');
$photo($grow3, -2, 5, 'Two days before the chop');

// --- Two weeks of climate for GR1 and GR2 ------------------------------------------------------
$zone = new DateTimeZone(date_default_timezone_get());
mt_srand(7);
foreach ([$gr1 => [18, 12, 26.6, 21.8], $gr2 => [18, 18, 25.4, 22.4]] as $roomId => [$hoursNow, $hours, $dayTemp, $nightTemp]) {
    for ($d = 14; $d >= 1; $d--) {
        $date = Dates::addDays($today, -$d);
        $lightsOn = new DateTimeImmutable("$date 06:00", $zone);
        $hoursOn = $roomId === $gr1 ? 12 : 18;
        $lightsOff = $lightsOn->modify("+$hoursOn hours");
        $next = $lightsOn->modify('+1 day');
        foreach ([['on', $lightsOn, $lightsOff, $dayTemp, 60], ['off', $lightsOff, $next, $nightTemp, 68]] as [$light, $start, $end, $temp, $rh]) {
            $t = round($temp + mt_rand(-6, 6) / 10, 2);
            $h = round($rh + mt_rand(-20, 20) / 10, 2);
            $vpd = round(Pistil\ClimateMath::vpd($t, $h), 3);
            Db::insert($pdo, 'climate_periods', [
                'room_id' => $roomId, 'grow_id' => $roomId === $gr1 ? $grow1 : $grow2, 'day_date' => $date, 'light' => $light,
                'started_ts' => $start->getTimestamp(), 'ended_ts' => $end->getTimestamp(),
                'started_at' => $start->format('Y-m-d\TH:i:sP'), 'ended_at' => $end->format('Y-m-d\TH:i:sP'),
                'seconds' => $end->getTimestamp() - $start->getTimestamp(), 'coverage' => $d === 6 && $light === 'off' ? 0.82 : 1.0,
                'temp_avg' => $t, 'temp_min' => round($t - 0.9, 2), 'temp_max' => round($t + 1.1, 2),
                'rh_avg' => $h, 'rh_min' => round($h - 3, 2), 'rh_max' => round($h + 4, 2),
                'vpd_avg' => $vpd, 'vpd_min' => round($vpd - 0.12, 3), 'vpd_max' => round($vpd + 0.1, 3),
                'co2_avg' => null, 'co2_min' => null, 'co2_max' => null,
                'computed_at' => Clock::stamp(),
            ]);
        }
    }
}

echo "Demo data ready in $path\n";
echo "  GR1: flower, two cultivars, the next grow planned\n";
echo "  GR2: vege, with a lollipop a day overdue\n";
echo "  GR3: room reset after yesterday's harvest\n";
echo "  GR4: empty\n";
