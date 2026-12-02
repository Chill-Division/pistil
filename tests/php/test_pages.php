<?php

/**
 * The pages, through a real web server (PHP's own, with the same routing as
 * nginx): every page opens with no PHP warnings, every address is relative
 * (Home Assistant's ingress needs it), the security headers are there,
 * forms need their token, and the tick-off and move-date flows work from
 * the first tap to the saved dates.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Checkpoints;
use Pistil\Db;

// A seeded database on a fixed day, so the pages always show the same things
$now = '2026-11-30 09:00:00';
putenv("PISTIL_NOW=$now Pacific/Auckland");
$seed = [];
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(REPO_DIR . '/tests/seed_demo_data.php') . ' 2>&1', $seed, $code);
check('The demo data seeds', $code, 0);
$base = startApp(['PISTIL_NOW' => "$now Pacific/Auckland"]);
$pdo = Db::open($GLOBALS['TEST_DATA_DIR'] . '/pistil.db');
$id = static fn (string $sql): int => (int) Db::value($pdo, $sql);
$grow = $id("SELECT g.id FROM grows g JOIN rooms r ON r.id = g.room_id WHERE r.name = 'GR1' ORDER BY g.id LIMIT 1");
$room = $id("SELECT id FROM rooms WHERE name = 'GR1'");
$cultivar = $id("SELECT id FROM cultivars WHERE name = 'Cultivar A'");
$checkpoint = $id("SELECT id FROM checkpoints WHERE grow_id = $grow AND kind = 'harvest' LIMIT 1");

// --- Every page opens ------------------------------------------------------------------
$pages = [
    '' => 'Monday 30 November',
    '?p=today' => 'Needs doing',
    '?p=rooms' => 'Your rooms',
    "?p=room&id=$room" => 'Coming up in GR1',
    "?p=room-edit&id=$room" => 'Edit GR1',
    '?p=room-edit' => 'Add a room',
    "?p=grow&id=$grow" => 'GR1 #1',
    '?p=plan' => 'Plan a grow',
    "?p=plan&room=$room" => 'Straight after',
    '?p=cultivars' => 'Cultivar A',
    "?p=cultivar-edit&id=$cultivar" => 'Edit Cultivar A',
    '?p=cultivar-edit' => 'Add a cultivar',
    "?p=checkpoint&id=$checkpoint" => 'Harvest Cultivar',
    "?p=photos&grow=$grow" => 'Photos',
    '?p=settings' => 'Home Assistant dashboard',
    '?p=whats-new' => "What's new",
];
foreach ($pages as $path => $expect) {
    $page = request($base . $path);
    $label = $path === '' ? 'the home page' : $path;
    check("$label opens", $page['status'], 200);
    checkTrue("$label shows what it should ($expect)", strpos($page['body'], $expect) !== false || strpos($page['body'], htmlspecialchars($expect, ENT_QUOTES)) !== false);
    checkTrue("$label has no PHP warnings or errors", !preg_match('/(Warning|Notice|Deprecated|Fatal error|Uncaught)\b.*on line/i', $page['body']));
    // Ingress: nothing may start with / (it would leave Home Assistant's path)
    preg_match_all('/\b(?:href|src|action)="([^"]*)"/', $page['body'], $m);
    $absolute = array_filter($m[1], static fn (string $u): bool => $u !== '' && ($u[0] === '/' || preg_match('#^[a-z]+://#i', $u) && strpos($u, 'http://www.w3.org') !== 0));
    check("$label has only relative addresses", array_values($absolute), []);
}

$page = request($base . '?p=today');
check('Pages carry a content security policy', strpos($page['headers']['content-security-policy'] ?? '', "default-src 'self'") === 0, true);
check("and no framing rule (Home Assistant shows PISTIL in a frame)", isset($page['headers']['x-frame-options']), false);
checkTrue("and the CSP doesn't block it being framed", strpos($page['headers']['content-security-policy'] ?? '', 'frame-ancestors') === false);
check('Pages are never cached', $page['headers']['cache-control'] ?? '', 'no-store');
check('An unknown page is a 404', request($base . '?p=nowhere')['status'], 404);
check('A missing grow is a 404', request($base . '?p=grow&id=99999')['status'], 404);
check("The watchdog's health check answers", [request($base . '?p=health')['status'], request($base . '?p=health')['body']], [200, 'ok']);
check('Static files are served', request($base . 'css/pistil.css')['status'], 200);
check('index.php is the page script', request($base . 'index.php?p=health')['body'], 'ok');
check('No other PHP file runs', [request($base . 'helpers.php')['status'], request($base . 'src/bootstrap.php')['status']], [404, 404]);

// --- Forms need their token -------------------------------------------------------------------------
preg_match('/name="pistil-token" content="([^"]+)"/', $page['body'], $m);
$token = $m[1] ?? '';
checkTrue('Pages carry the form token', strlen($token) === 40);
$flip = Db::one($pdo, "SELECT c.id, c.planned_date FROM checkpoints c JOIN grows g ON g.id = c.grow_id JOIN rooms r ON r.id = g.room_id WHERE r.name = 'GR2' AND c.kind = 'flip'");
check('A form without its token is refused', request($base . '?p=checkpoint-move', ['id' => $flip['id'], 'date' => '2026-12-20'])['status'], 403);
check('A form with a wrong token is refused', request($base . '?p=checkpoint-move', ['_token' => str_repeat('0', 40), 'id' => $flip['id'], 'date' => '2026-12-20'])['status'], 403);
check('A form sent from another site is refused', request($base . '?p=checkpoint-move', ['_token' => $token, 'id' => $flip['id'], 'date' => '2026-12-20'], ['Sec-Fetch-Site' => 'cross-site'])['status'], 403);
check('and none of them moved anything', Db::value($pdo, 'SELECT planned_date FROM checkpoints WHERE id = ?', [$flip['id']]), $flip['planned_date']);

// --- Moving a date: ask, then do it -----------------------------------------------------------------
$newDate = Pistil\Dates::addDays($flip['planned_date'], 2);
$ask = request($base . '?p=checkpoint-move', ['_token' => $token, 'id' => $flip['id'], 'date' => $newDate, 'back' => '?p=today']);
check('Moving the GR2 flip asks first', [$ask['status'], strpos($ask['body'], 'Move what comes after?') !== false], [200, true]);
check('and has nothing saved yet', Db::value($pdo, 'SELECT planned_date FROM checkpoints WHERE id = ?', [$flip['id']]), $flip['planned_date']);
checkTrue('and says how many hang off it', (bool) preg_match('/\d+ checkpoints hang off it/', $ask['body']));
$move = request($base . '?p=checkpoint-move', ['_token' => $token, 'id' => $flip['id'], 'date' => $newDate, 'back' => '?p=today', 'mode' => 'move']);
check('Choosing Move them too saves and goes back', [$move['status'], (bool) preg_match('#^\?p=today&ok=moved&n=\d+$#', $move['headers']['location'] ?? '')], [303, true]);
check('The flip moved', Db::value($pdo, 'SELECT planned_date FROM checkpoints WHERE id = ?', [$flip['id']]), $newDate);
check('The page after says so', strpos(request($base . $move['headers']['location'])['body'], 'Date changed, and') !== false, true);

// --- Ticking off --------------------------------------------------------------------------------------
$lollipop = Db::one($pdo, "SELECT c.id FROM checkpoints c JOIN grows g ON g.id = c.grow_id JOIN rooms r ON r.id = g.room_id WHERE r.name = 'GR2' AND c.name = 'Lollipop'");
$done = request($base . '?p=checkpoint-done', ['_token' => $token, 'id' => $lollipop['id'], 'back' => '?p=today']);
check('Tapping Done on an overdue lollipop (nothing hangs off it) ticks it straight off', [$done['status'], $done['headers']['location'] ?? ''], [303, '?p=today&ok=done']);
check('as done today', Db::value($pdo, 'SELECT planned_date FROM checkpoints WHERE id = ?', [$lollipop['id']]), '2026-11-30');
check('by the Home Assistant user', Db::value($pdo, 'SELECT done_by FROM checkpoints WHERE id = ?', [$lollipop['id']]), 'Someone');
$again = request($base . '?p=checkpoint-done', ['_token' => $token, 'id' => $lollipop['id'], 'back' => '?p=today']);
check('A second tap is refused politely', [$again['status'], strpos($again['body'], 'already ticked off') !== false], [400, true]);
$user = request($base . '?p=checkpoint-reopen', ['_token' => $token, 'id' => $lollipop['id'], 'back' => '?p=today'], ['X-Remote-User-Display-Name' => 'Jo Bloggs']);
check('Un-ticking works', $user['status'], 303);
request($base . '?p=checkpoint-done', ['_token' => $token, 'id' => $lollipop['id'], 'back' => '?p=today'], ['X-Remote-User-Display-Name' => 'Jo Bloggs']);
check("Who did it comes from Home Assistant's ingress", Db::value($pdo, 'SELECT done_by FROM checkpoints WHERE id = ?', [$lollipop['id']]), 'Jo Bloggs');
$future = request($base . '?p=checkpoint-done', ['_token' => $token, 'id' => $flip['id'], 'date' => '2026-12-25']);
check("Ticking off a day that hasn't come shows why", [$future['status'], strpos($future['body'], 'come yet. Tick it off on the day') !== false], [400, true]);
check('Where to go back to must be a PISTIL page', request($base . '?p=checkpoint-reopen', ['_token' => $token, 'id' => $lollipop['id'], 'back' => 'https://example.com/'])['headers']['location'] ?? '', '?p=today&ok=reopened');

// --- Forms that need fixing come back with what was typed -------------------------------------------
$bad = request($base . '?p=room-save', ['_token' => $token, 'id' => '0', 'name' => 'GR9', 'canopy_m2' => 'lots', 'reset_days' => '2', 'lights_on' => '06:00', 'vege_hours' => '18', 'flower_hours' => '12']);
check('A room with a bad canopy comes back to fix', [$bad['status'], strpos($bad['body'], 'Canopy needs to be a number') !== false, strpos($bad['body'], 'value="GR9"') !== false], [400, true, true]);
$good = request($base . '?p=room-save', ['_token' => $token, 'id' => '0', 'name' => 'GR9', 'canopy_m2' => '6,5', 'reset_days' => '2', 'lights_on' => '06:00', 'vege_hours' => '18', 'flower_hours' => '12', 'sensors[temperature]' => "sensor.gr9_temp\nsensor.gr9_temp_2"]);
check('A good room is saved', $good['status'], 303);
$gr9 = $id("SELECT id FROM rooms WHERE name = 'GR9'");
check('with its sensors typed one per line (no Home Assistant here)', Pistil\Rooms::sensors($pdo, $gr9)['temperature'], ['sensor.gr9_temp', 'sensor.gr9_temp_2']);
$preview = request($base . '?p=plan-save', ['_token' => $token, 'room_id' => (string) $gr9, 'start' => 'date', 'start_date' => '2026-12-14', 'vege_days' => '', 'rows[0][cultivar_id]' => (string) $cultivar, 'rows[0][canopy_m2]' => '6.5', 'go' => 'preview']);
check('Show the dates lays the grow out without saving', [$preview['status'], strpos($preview['body'], 'The dates') !== false, $id("SELECT COUNT(*) FROM grows WHERE room_id = $gr9")], [200, true, 0]);
$plan = request($base . '?p=plan-save', ['_token' => $token, 'room_id' => (string) $gr9, 'start' => 'date', 'start_date' => '2026-12-14', 'vege_days' => '', 'rows[0][cultivar_id]' => (string) $cultivar, 'rows[0][canopy_m2]' => '6.5', 'go' => 'save']);
check('Plan this grow saves it and opens it', [$plan['status'], (bool) preg_match('#^\?p=grow&id=\d+&ok=planned$#', $plan['headers']['location'] ?? '')], [303, true]);
$over = request($base . '?p=plan-save', ['_token' => $token, 'room_id' => (string) $gr9, 'start' => 'after', 'rows[0][cultivar_id]' => (string) $cultivar, 'rows[0][canopy_m2]' => '9', 'go' => 'save']);
check('Too much canopy is shown, not saved', [$over['status'], strpos($over['body'], 'only has 6.5 m² of canopy') !== false], [400, true]);

// --- What 0.2.0 added to the pages ----------------------------------------------------------------
$settingsPage = request($base . '?p=settings')['body'];
check('Settings shows the batch ID options, with what each gives today', [strpos($settingsPage, 'id="batch-options"') !== false, strpos($settingsPage, '<code>{abbr}</code>') !== false, substr_count($settingsPage, 'class="token-gives"')], [true, true, count(Pistil\Batches::TOKENS)]);
check('and the dashboard card in each look, one to copy at a time', [substr_count($settingsPage, 'data-card-block='), substr_count($settingsPage, 'data-card-look')], [3, 3]);
checkTrue('and the extra clones new cultivars start with', strpos($settingsPage, 'name="clone_extra_pct"') !== false);
$cultivarPage = request($base . "?p=cultivar-edit&id=$cultivar")['body'];
check('A cultivar has an abbreviation and its extra clones', [strpos($cultivarPage, 'name="abbreviation"') !== false, strpos($cultivarPage, 'name="clone_extra_pct"') !== false], [true, true]);
$fillPlan = request($base . '?p=plan-save', ['_token' => $token, 'room_id' => (string) $room, 'start' => 'date', 'start_date' => '2027-08-01', 'go' => 'preview', 'rows[0][cultivar_id]' => (string) $cultivar, 'rows[0][canopy_m2]' => '']);
check("A cultivar left without m² fills the room, shown in its empty box", [$fillPlan['status'], strpos($fillPlan['body'], 'name="rows[0][canopy_m2]" value="" placeholder="12"') !== false], [200, true]);
check('and the dates count its clones', (bool) preg_match('/108 plants on 12 m², from 130 clones/', $fillPlan['body']), true);
checkTrue('down to the clone checkpoint itself', strpos($fillPlan['body'], 'Take 130 Cultivar A clones') !== false);
check("The grow page counts each cultivar's clones under its plants", substr_count(request($base . "?p=grow&id=$grow")['body'], 'class="quiet no-wrap plant-clones"'), 2);

// --- What 0.2.1 added: the date follows the room -----------------------------------------------------
$rooms = count(Pistil\Rooms::all($pdo));
$noRoom = request($base . '?p=plan')['body'];
check('With several rooms and none picked, the date waits for a room', [strpos($noRoom, 'name="start_date" value=""') !== false, strpos($noRoom, 'data-plan-pick-room') !== false], [true, true]);
check('Each room carries its grows for the form to follow', [substr_count($noRoom, 'data-busy='), substr_count($noRoom, 'data-next-free='), substr_count($noRoom, 'data-after=')], [$rooms, $rooms, $rooms]);
$gr1Free = Pistil\Planner::nextFree(Pistil\Planner::busy($pdo, $room), '2026-11-30');
checkTrue("GR1 is taken today, so its first free day is later", $gr1Free > '2026-11-30');
$gr1Plan = request($base . "?p=plan&room=$room")['body'];
check("Picked, GR1's date starts at its first free day, not today", strpos($gr1Plan, 'name="start_date" value="' . $gr1Free . '"') !== false, true);
$clash = request($base . '?p=plan-save', ['_token' => $token, 'room_id' => (string) $room, 'start' => 'date', 'start_date' => '2026-12-01', 'go' => 'save', 'rows[0][cultivar_id]' => (string) $cultivar, 'rows[0][canopy_m2]' => '']);
$inGr1 = Pistil\Planner::busy($pdo, $room)[0];
check('A date while GR1 #1 is in is refused, naming its cultivars and the first day it can go in',
    [$clash['status'], strpos($clash['body'], htmlspecialchars($inGr1['cultivars'], ENT_QUOTES) . ($inGr1['many'] ? ' are' : ' is') . ' in GR1 until the room reset on') !== false, strpos($clash['body'], 'The first day it can go in is') !== false], [400, true, true]);

// --- A grow's header gives each date once --------------------------------------------------------------
$headerLine = static function (int $growId) use ($base): string {
    preg_match('#<header class="page-header[^"]*">.*?<p>(.*?)</p>#s', request($base . "?p=grow&id=$growId")['body'], $m);
    return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[1] ?? ''), ENT_QUOTES)));
};
$nextGrow = $id("SELECT g.id FROM grows g JOIN rooms r ON r.id = g.room_id WHERE r.name = 'GR1' ORDER BY g.id DESC LIMIT 1");
$goesIn = Pistil\Dates::shortWithYear((string) Db::value($pdo, "SELECT planned_date FROM checkpoints WHERE grow_id = ? AND kind = 'transplant'", [$nextGrow]), '2026-11-30');
$line = $headerLine($nextGrow);
check("A planned grow's header names its stage, then when it goes in", strpos($line, "Planned. Into the room $goesIn, room ready ") === 0, true);
check('and gives that day once', substr_count($line, $goesIn), 1);
$resetting = $id("SELECT g.id FROM grows g JOIN rooms r ON r.id = g.room_id WHERE r.name = 'GR3' ORDER BY g.id LIMIT 1");
check('A grow being reset says so, then its dates', strpos($headerLine($resetting), 'Room reset. In the room ') === 0, true);
check('A grow in flower says how far through it is', strpos($headerLine($grow), 'Flower day ') === 0 && strpos($headerLine($grow), ' of 63. In the room ') !== false, true);
check('Plants and their rate stay on one line', substr_count(request($base . "?p=grow&id=$grow")['body'], '<td data-label="Plants" class="cell-plants"><span class="no-wrap">'), 2);

// --- Photos -------------------------------------------------------------------------------------------
check('A photo that does not exist is a plain 404', request($base . '?p=photo&id=99999')['status'], 404);
$upload = request($base . '?p=photo-upload', ['_token' => $token, 'grow_id' => (string) $grow], ['X-Pistil-Fetch' => '1']);
check('An upload with no files answers in JSON', [$upload['status'], json_decode($upload['body'], true)['ok'] ?? null], [400, false]);
$turnedAway = request($base . '?p=photo-upload-failed', ['_token' => $token, 'status' => '413', 'status_text' => 'Request Entity Too Large', 'bytes' => '1200000', 'seconds' => '3'], ['X-Pistil-Fetch' => '1']);
check('A photo turned away on the way is reported', [$turnedAway['status'], json_decode($turnedAway['body'], true)['ok'] ?? null], [200, true]);
$noted = Pistil\Log::recent(1)[0] ?? [];
check('and noted in the log with what answered', [$noted['level'] ?? '', $noted['msg'] ?? '', $noted['data']['answered'] ?? '', $noted['data']['bytes'] ?? 0],
    ['warning', "A photo from a phone didn't reach PISTIL. Something on the way answered 413.", '413 Request Entity Too Large', 1200000]);

$log = (string) @file_get_contents($GLOBALS['TEST_DATA_DIR'] . '/app-server.log');
checkTrue('The server logged no PHP warnings', !preg_match('/PHP (Warning|Notice|Deprecated|Fatal)/', $log), substr($log, 0, 500));

finish();
