<?php

/**
 * Daily climate: VPD, time-weighted averages, light periods from a light's
 * history or a typed schedule (across daylight saving too), and the whole
 * job run against the Home Assistant stand-in, including picking up where
 * it left off and never saving a period twice.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Climate;
use Pistil\ClimateMath;
use Pistil\Db;
use Pistil\HomeAssistant;
use Pistil\LightPeriods;

$near = static fn (float $a, float $b, float $within = 0.001): bool => abs($a - $b) <= $within;

// --- VPD and units -------------------------------------------------------------------------
checkTrue('VPD at 25 °C and 60 % is about 1.27 kPa', $near(ClimateMath::vpd(25, 60), 1.267, 0.001), (string) ClimateMath::vpd(25, 60));
checkTrue('VPD at 26.5 °C and 62 % is about 1.32 kPa', $near(ClimateMath::vpd(26.5, 62), 1.3156, 0.001), (string) ClimateMath::vpd(26.5, 62));
check('VPD at 100 % humidity is 0', ClimateMath::vpd(24, 100), 0.0);
checkTrue('Humidity over 100 % is treated as 100 %', ClimateMath::vpd(24, 105) === 0.0);
check('77 °F is 25 °C', ClimateMath::fahrenheitToCelsius(77), 25.0);

// --- Steps and averages ---------------------------------------------------------------------
check('States that are not numbers are gaps', ClimateMath::steps([[0, '22.5'], [60, 'unavailable'], [120, '23'], [180, 'unknown']]), [[0, 22.5], [60, null], [120, 23.0], [180, null]]);
check('Steps are put in time order', ClimateMath::steps([[120, '2'], [0, '1']]), [[0, 1.0], [120, 2.0]]);
check('A converter changes every reading', ClimateMath::steps([[0, '77']], [ClimateMath::class, 'fahrenheitToCelsius']), [[0, 25.0]]);
check('Half an hour at 20 and an hour and a half at 30 averages 27.5', ClimateMath::summarise([[0, 20.0], [1800, 30.0]], 0, 7200), ['avg' => 27.5, 'min' => 20.0, 'max' => 30.0, 'seconds' => 7200]);
$gap = ClimateMath::summarise([[0, 20.0], [1800, null], [3600, 30.0]], 0, 7200);
checkTrue('A gap is left out, not counted as 0', $near($gap['avg'], (20 * 1800 + 30 * 3600) / 5400) && $gap['seconds'] === 5400);
check('A reading from before the window counts from its start', ClimateMath::summarise([[-500, 21.0], [3600, 25.0]], 0, 7200), ['avg' => 23.0, 'min' => 21.0, 'max' => 25.0, 'seconds' => 7200]);
check('Readings after the window are ignored', ClimateMath::summarise([[0, 21.0], [7200, 99.0]], 0, 7200)['max'], 21.0);
check('No readings at all', ClimateMath::summarise([], 0, 7200), ['avg' => null, 'min' => null, 'max' => null, 'seconds' => 0]);
check('Two sensors are averaged at every moment either changes', ClimateMath::mean([[[0, 20.0], [3600, 22.0]], [[0, 24.0]]]), [[0, 22.0], [3600, 23.0]]);
check('A sensor with no reading is left out of the average', ClimateMath::mean([[[0, 20.0], [3600, null]], [[0, 24.0]]]), [[0, 22.0], [3600, 24.0]]);
check('One sensor is passed straight through', ClimateMath::mean([[[0, 20.0]]]), [[0, 20.0]]);
$vpd = ClimateMath::vpdSteps([[0, 25.0], [100, 26.0]], [[0, 60.0], [50, null]]);
checkTrue('VPD is worked out at each change, and a missing reading makes a gap', count($vpd) === 3 && $near($vpd[0][1], 1.267) && $vpd[1][1] === null && $vpd[2][1] === null);

// --- Light periods from a light's history -------------------------------------------------------
$t = static fn (string $local): int => strtotime(nzTime($local));
$periods = LightPeriods::fromStates([
    [$t('2026-12-08 00:00'), 'off'], [$t('2026-12-08 06:00'), 'on'], [$t('2026-12-09 00:00'), 'off'],
    [$t('2026-12-09 02:00'), 'on'], [$t('2026-12-09 02:02'), 'off'],   // a 2-minute blip at night
    [$t('2026-12-09 04:00'), 'unavailable'],                            // Home Assistant restarting
    [$t('2026-12-09 06:00'), 'on'],
], $t('2026-12-08 03:00'), $t('2026-12-09 12:00'));
check('Periods from a light, a blip folded away and a restart ignored', array_map(static fn (array $p): array => [date('d H:i', $p['start']), date('d H:i', $p['end']), $p['light'], $p['complete']], $periods), [
    ['08 03:00', '08 06:00', 'off', false],   // cut off by the window
    ['08 06:00', '09 00:00', 'on', true],
    ['09 00:00', '09 06:00', 'off', true],
    ['09 06:00', '09 12:00', 'on', false],    // still going
]);
check('No history, no periods', LightPeriods::fromStates([], 0, 1000), []);
$twoAtOnce = LightPeriods::fromStates([[100, 'off'], [200, 'on'], [200, 'off'], [3000, 'on']], 0, 5000, 0);
check('Two states at the same moment: the later one stands', array_column($twoAtOnce, 'light'), ['off', 'on']);

// --- Light periods from a typed schedule ---------------------------------------------------------
$zone = new DateTimeZone('Pacific/Auckland');
$schedule = LightPeriods::fromSchedule('06:00', static fn (string $d): ?int => $d < '2026-12-09' ? 18 : 12, $t('2026-12-08 00:00'), $t('2026-12-10 00:00'), $zone);
check('A typed schedule: 18 hours before the flip, 12 after', array_map(static fn (array $p): array => [date('d H:i', $p['start']), date('d H:i', $p['end']), $p['light'], $p['complete']], $schedule), [
    ['08 00:00', '08 06:00', 'off', true],
    ['08 06:00', '09 00:00', 'on', true],
    ['09 00:00', '09 06:00', 'off', true],
    ['09 06:00', '09 18:00', 'on', true],
    ['09 18:00', '10 00:00', 'off', false],
]);
// Daylight saving ends at 3 am on 4 Apr 2027 (clocks go back an hour)
$dst = LightPeriods::fromSchedule('18:00', static fn (string $d): ?int => 12, $t('2027-04-03 12:00'), $t('2027-04-04 20:00'), $zone);
$night = array_values(array_filter($dst, static fn (array $p): bool => $p['light'] === 'on' && $p['complete']))[0];
check('Lights on 6 pm to 6 am across the end of daylight saving: on for 13 real hours', [date('H:i', $night['start']), date('H:i', $night['end']), ($night['end'] - $night['start']) / 3600], ['18:00', '06:00', 13]);
check('24 hours of light has no off periods', array_unique(array_column(LightPeriods::fromSchedule('06:00', static fn (string $d): ?int => 24, $t('2026-12-08 00:00'), $t('2026-12-10 00:00'), $zone), 'light')), ['on']);
check('No grow in the room, no lights', array_unique(array_column(LightPeriods::fromSchedule('06:00', static fn (string $d): ?int => null, $t('2026-12-08 00:00'), $t('2026-12-10 00:00'), $zone), 'light')), ['off']);

// --- The whole job, against the Home Assistant stand-in ------------------------------------------
$dir = startStandin();
$ha = HomeAssistant::fromConfig();
at('2026-12-10 12:00');
$pdo = freshDb();
$roomId = makeRoom($pdo, ['light_entity' => 'switch.gr2_lights'], ['temperature' => ['sensor.gr2_temp'], 'humidity' => ['sensor.gr2_rh']]);
$grow = planGrow($pdo, ['room_id' => $roomId, 'start' => 'date', 'start_date' => '2026-12-01', 'vege_days' => '8', 'rows' => [['cultivar_id' => makeCultivar($pdo), 'canopy_m2' => '10']]]);

$history = ['switch.gr2_lights' => [], 'sensor.gr2_temp' => [], 'sensor.gr2_rh' => []];
foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10'] as $day) {
    $next = date('Y-m-d', strtotime("$day +1 day"));
    $history['switch.gr2_lights'][] = [nzTime("$day 06:00"), 'on'];
    $history['switch.gr2_lights'][] = [nzTime("$next 00:00"), 'off'];
    $history['sensor.gr2_temp'][] = [nzTime("$day 06:00"), '26.0'];
    $history['sensor.gr2_temp'][] = [nzTime("$day 15:00"), '27.0'];
    $history['sensor.gr2_temp'][] = [nzTime("$next 00:00"), '21.0'];
    $history['sensor.gr2_rh'][] = [nzTime("$day 06:00"), '60'];
    $history['sensor.gr2_rh'][] = [nzTime("$next 00:00"), '70'];
}
// A blip of the light at 2 am, and the temperature sensor offline for an hour
$history['switch.gr2_lights'][] = [nzTime('2026-12-09 02:00'), 'on'];
$history['switch.gr2_lights'][] = [nzTime('2026-12-09 02:03'), 'off'];
$history['sensor.gr2_temp'][] = [nzTime('2026-12-10 02:00'), 'unavailable'];
$history['sensor.gr2_temp'][] = [nzTime('2026-12-10 03:00'), '21.0'];
foreach ($history as &$list) {
    usort($list, static fn (array $a, array $b): int => strtotime($a[0]) <=> strtotime($b[0]));
}
unset($list);
file_put_contents("$dir/history.json", json_encode($history));
file_put_contents("$dir/states.json", json_encode([
    ['entity_id' => 'sensor.gr2_temp', 'state' => '26.0', 'attributes' => ['unit_of_measurement' => '°C']],
    ['entity_id' => 'sensor.gr2_rh', 'state' => '60', 'attributes' => ['unit_of_measurement' => '%']],
]));

$now = Pistil\Clock::now()->getTimestamp();
$first = Climate::run($pdo, $ha, $now);
check('The first run looks at the one room with sensors', [$first['rooms'], $first['errors']], [1, []]);
check('It saves at most about a day at a time', $first['periods'], 2);
$second = Climate::run($pdo, $ha, $now);
check('The next run carries on from there', $second['periods'], 1);
check('and then there is nothing left to do', Climate::run($pdo, $ha, $now)['periods'], 0);
$rows = Db::all($pdo, 'SELECT * FROM climate_periods ORDER BY started_ts');
check('Three finished periods since two days ago', array_map(static fn (array $r): array => [$r['day_date'], $r['light'], substr($r['started_at'], 11, 5), substr($r['ended_at'], 11, 5)], $rows), [
    ['2026-12-08', 'off', '00:00', '06:00'],   // the night after the 8th's lights
    ['2026-12-09', 'on', '06:00', '00:00'],
    ['2026-12-09', 'off', '00:00', '06:00'],
]);
$on = $rows[1];
check('Lights on: half the day at 26 and half at 27 averages 26.5', [(float) $on['temp_avg'], (float) $on['temp_min'], (float) $on['temp_max']], [26.5, 26.0, 27.0]);
check('Lights on: 60 % humidity', (float) $on['rh_avg'], 60.0);
checkTrue('Lights on: VPD worked out from each temperature and humidity', $near((float) $on['vpd_avg'], round((ClimateMath::vpd(26, 60) + ClimateMath::vpd(27, 60)) / 2, 3), 0.0011), (string) $on['vpd_avg']);
check('The whole period had readings', (float) $on['coverage'], 1.0);
check('It belongs to the grow in the room', (int) $on['grow_id'], $grow);
check('Lights off: 21 °C and 70 %, with the sensor gap left out', [(float) $rows[2]['temp_avg'], (float) $rows[2]['rh_avg']], [21.0, 70.0]);
check('The night with the blip is one period, not three', (int) $rows[0]['seconds'], 6 * 3600);
$latest = Climate::latestDay($pdo, $roomId);
check("The room's latest day", [$latest['date'], isset($latest['on'], $latest['off'])], ['2026-12-09', true]);
check('Readings are written with their units', [Climate::format('temperature', 26.5), Climate::format('humidity', 60.4), Climate::format('vpd', 1.1), Climate::format('co2', 850.2), Climate::format('vpd', null)], ['26.5 °C', '60 %', '1.10 kPa', '850 ppm', null]);

// °F sensors are converted
$pdoF = freshDb();
$roomF = makeRoom($pdoF, ['name' => 'GR7', 'light_entity' => 'switch.gr2_lights'], ['temperature' => ['sensor.gr7_temp_f']]);
$historyF = json_decode(file_get_contents("$dir/history.json"), true);
$historyF['sensor.gr7_temp_f'] = array_map(static fn (array $s): array => [$s[0], is_numeric($s[1]) ? (string) ($s[1] * 9 / 5 + 32) : $s[1]], $historyF['sensor.gr2_temp']);
file_put_contents("$dir/history.json", json_encode($historyF));
file_put_contents("$dir/states.json", json_encode([['entity_id' => 'sensor.gr7_temp_f', 'state' => '80', 'attributes' => ['unit_of_measurement' => '°F']]]));
Climate::run($pdoF, $ha, $now);
checkTrue('A °F sensor is saved in °C', $near((float) Db::value($pdoF, "SELECT temp_avg FROM climate_periods WHERE light = 'on'"), 26.5, 0.01));

// A room with no light entity uses its typed schedule
$pdoS = freshDb();
$roomS = makeRoom($pdoS, ['name' => 'GR8', 'lights_on' => '06:00', 'vege_hours' => '18', 'flower_hours' => '12'], ['temperature' => ['sensor.gr2_temp']]);
planGrow($pdoS, ['room_id' => $roomS, 'start' => 'date', 'start_date' => '2026-12-01', 'vege_days' => '8', 'rows' => [['cultivar_id' => makeCultivar($pdoS), 'canopy_m2' => '10']]]);
Climate::run($pdoS, $ha, $now);
Climate::run($pdoS, $ha, $now);
$typed = Db::all($pdoS, "SELECT day_date, light, substr(started_at, 12, 5) AS s, substr(ended_at, 12, 5) AS e FROM climate_periods ORDER BY started_ts");
check('A typed schedule gives 18 hours in vege and 12 after the flip on the 9th', array_map('array_values', $typed), [
    ['2026-12-08', 'off', '00:00', '06:00'],
    ['2026-12-09', 'on', '06:00', '18:00'],
    ['2026-12-09', 'off', '18:00', '06:00'],
]);

// Home Assistant not answering: an error, and nothing saved
touch("$dir/down");
$pdoD = freshDb();
makeRoom($pdoD, ['light_entity' => 'switch.gr2_lights'], ['temperature' => ['sensor.gr2_temp']]);
$down = Climate::run($pdoD, $ha, $now);
check('With Home Assistant down the run says why', $down['errors'], ["Couldn't read the light's history from Home Assistant (GR2)."]);
check('and saves nothing', (int) Db::value($pdoD, 'SELECT COUNT(*) FROM climate_periods'), 0);
unlink("$dir/down");
check('A room with no sensors is skipped', Climate::run(freshDb(), $ha, $now)['rooms'], 0);

finish();
