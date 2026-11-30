<?php

/**
 * Batch IDs (src/Batches.php): the format and its pieces, IDs made when a
 * grow is planned, following their dates until the batch starts, typed
 * IDs, uniqueness, a new format in Settings, and the pages.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Batches;
use Pistil\Checkpoints;
use Pistil\Db;
use Pistil\Events;
use Pistil\Grows;
use Pistil\HaSensors;
use Pistil\Planner;
use Pistil\Schedule;
use Pistil\Settings;
use Pistil\UserError;

// --- The format ---------------------------------------------------------------------------
$f = static fn (string $format, string $cultivar = 'Cultivar A', string $room = 'GR2', int $grow = 4): string => Batches::format($format, '2026-12-14', $cultivar, $room, $grow);
check('The default format', $f('{YY}{MM}{DD}-{cultivar}'), '261214-CultivarA');
check('Every piece', $f('{YYYY}/{MM}/{DD} {YYMMDD} {CULTIVAR} {initials} {room} {grow}'), '2026/12/1426121' . '4CULTIVARACAGR24');
check('A te reo Māori name loses its macron, not its letter', $f('{YYMMDD}-{cultivar}', 'Cultivar Kōwhai'), '261214-CultivarKowhai');
check('Initials of a longer name', $f('{initials}{YYMMDD}', 'Cultivar Delta Echo'), 'CDE261214');
check('Symbols are left out', $f('{cultivar}#{room}!', 'Cultivar (A)'), 'CultivarAGR2');
check('Hyphens, underscores, full stops and slashes stay', $f('{room}_{YY}.{MM}/{DD}-{grow}'), 'GR2_26.12/14-4');
check('Trailing separators are trimmed', $f('{cultivar}-', 'Cultivar A'), 'CultivarA');
check('Long IDs are cut to 40 characters', strlen($f('{cultivar}{cultivar}{cultivar}', 'Supercalifragilistic Cultivar')), 40);
check('A format that makes nothing still makes an ID', $f('???'), 'Batch');
check('A good format passes', Batches::checkFormat('{YY}{MM}{DD}-{cultivar}'), null);
check('An unknown piece is refused, with what it was', Batches::checkFormat('{date}-{cultivar}'), "The batch ID format has {date} in it, which isn't one PISTIL knows. Check its capitals.");
check('Capitals matter for pieces', Batches::checkFormat('{yy}{cultivar}') !== null, true);
check('An empty format is refused', Batches::checkFormat('  '), 'Give the batch ID a format, like {YY}{MM}{DD}-{abbr}.');
check('Typed IDs: letters, numbers and . / - _', [Batches::checkId('261214-CultivarA'), Batches::checkId('GR2/26_12.14')], [null, null]);
check('Typed IDs: no spaces or other symbols', [Batches::checkId('261214 CultivarA') !== null, Batches::checkId('-261214') !== null, Batches::checkId(str_repeat('a', 41)) !== null], [true, true, true]);

// --- Made when a grow is planned -----------------------------------------------------------------
at('2026-11-15');
// At the path the app uses, so the pages below see the same database
$pdo = Db::open(Pistil\Config::dbPath());
$room = makeRoom($pdo);
$a = makeCultivar($pdo, [], []);
$b = makeCultivar($pdo, ['name' => 'Cultivar B', 'rooting_days' => '12'], []);
$grow = planGrow($pdo, ['room_id' => $room, 'start' => 'date', 'start_date' => '2026-12-01', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '5'], ['cultivar_id' => $b, 'canopy_m2' => '5']]]);
$batches = Grows::cultivars($pdo, $grow);
check("Each cultivar is its own batch, dated the day its clones are taken", array_column($batches, 'batch_id'), ['261117-CultivarA', '261119-CultivarB']);
check('and follows the format (not typed)', array_map('intval', array_column($batches, 'batch_custom')), [0, 0]);
check('The grow knows its number in the room', (int) Grows::find($pdo, $grow)['number'], 1);

// The same cultivar on the same day in another room (GR2 is taken then)
$next = planGrow($pdo, ['room_id' => makeRoom($pdo, ['name' => 'GR6']), 'start' => 'date', 'start_date' => '2026-12-01', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '5']]]);
check('A second batch that would get the same ID gets -2', Grows::cultivars($pdo, $next)[0]['batch_id'], '261117-CultivarA-2');
Grows::cancel($pdo, $next, 'Sam');

$typed = planGrow($pdo, ['room_id' => makeRoom($pdo, ['name' => 'GR3']), 'start' => 'date', 'start_date' => '2026-12-07', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '5', 'batch_id' => 'MOTHER-7']]]);
check('A batch ID typed on the plan form is kept as typed', [Grows::cultivars($pdo, $typed)[0]['batch_id'], (int) Grows::cultivars($pdo, $typed)[0]['batch_custom']], ['MOTHER-7', 1]);
$errors = static fn (array $rows) => Planner::draft($pdo, ['room_id' => $room, 'start' => 'date', 'start_date' => '2027-03-01', 'rows' => $rows])['errors'];
check('A typed ID that is taken is refused (any capitals)', $errors([['cultivar_id' => $a, 'canopy_m2' => '5', 'batch_id' => 'mother-7']]), ['mother-7 is already the batch ID of Cultivar A in GR3 #1.']);
check('Two cultivars typed with one ID are refused', $errors([['cultivar_id' => $a, 'canopy_m2' => '4', 'batch_id' => 'X1'], ['cultivar_id' => $b, 'canopy_m2' => '4', 'batch_id' => 'x1']]), ["Two cultivars can't share the batch ID x1."]);
check('A typed ID with spaces is refused', count($errors([['cultivar_id' => $a, 'canopy_m2' => '5', 'batch_id' => 'GR2 batch']])), 1);
$draft = Planner::draft($pdo, ['room_id' => $room, 'start' => 'date', 'start_date' => '2027-03-01', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '5']]]);
check('The plan preview shows the ID it would make', $draft['rows'][0]['batch_id'], '270215-CultivarA');
checkThrows('The database refuses a second batch with the same ID', static function () use ($pdo, $grow, $a): void {
    Db::insert($pdo, 'grow_cultivars', ['grow_id' => $grow, 'cultivar_id' => $a, 'name' => 'Cultivar A', 'batch_id' => '261117-CULTIVARA',
        'canopy_m2' => 1, 'plants_per_m2' => 1, 'plants' => 1, 'rooting_days' => 14, 'flower_days' => 63, 'dry_days' => 10, 'fade_days' => 0]);
}, PDOException::class);

// --- Following the dates until the batch starts ---------------------------------------------------
$transplant = checkpointOf($pdo, $grow, 'transplant');
Checkpoints::move($pdo, (int) $transplant['id'], '2026-12-03', Schedule::MOVE, 'Sam');
check('Planned batches follow their clones when the grow moves 2 days', array_column(Grows::cultivars($pdo, $grow), 'batch_id'), ['261119-CultivarA', '261121-CultivarB']);
$followed = array_values(array_filter(Events::forGrow($pdo, $grow), static fn (array $e): bool => $e['action'] === 'batch.followed'));
check('and the history says so', Events::describe($followed[count($followed) - 1]), 'The batch ID of Cultivar A followed its date, from 261117-CultivarA to 261119-CultivarA');

at('2026-11-19');
$clone = checkpointOf($pdo, $grow, 'clone', 'Cultivar A');
Checkpoints::complete($pdo, (int) $clone['id'], '2026-11-19', Schedule::MOVE, 'Sam');
Checkpoints::move($pdo, (int) checkpointOf($pdo, $grow, 'transplant')['id'], '2026-12-05', Schedule::MOVE, 'Sam');
check('Once its clones are taken a batch keeps its ID, and the other still follows', array_column(Grows::cultivars($pdo, $grow), 'batch_id'), ['261119-CultivarA', '261123-CultivarB']);

// --- Typed IDs, and handing one back ----------------------------------------------------------------
$batchB = (int) Grows::cultivars($pdo, $grow)[1]['id'];
Batches::rename($pdo, $batchB, 'GR2-B-01', 'Sam');
check('A batch ID can be changed on the fly', Grows::cultivars($pdo, $grow)[1]['batch_id'], 'GR2-B-01');
Checkpoints::move($pdo, (int) checkpointOf($pdo, $grow, 'transplant')['id'], '2026-12-06', Schedule::MOVE, 'Sam');
check('and then stays as typed when dates move', Grows::cultivars($pdo, $grow)[1]['batch_id'], 'GR2-B-01');
$renamed = array_values(array_filter(Events::forGrow($pdo, $grow), static fn (array $e): bool => $e['action'] === 'batch.renamed'));
check('Changing it is in the history', Events::describe($renamed[0]), 'Changed the batch ID of Cultivar B from 261123-CultivarB to GR2-B-01');
checkThrows('A taken ID is refused, saying whose it is', static fn () => Batches::rename($pdo, $batchB, '261119-cultivara', 'Sam'), UserError::class, 'is already the batch ID of Cultivar A in GR2 #1');
checkThrows('An ID with spaces is refused', static fn () => Batches::rename($pdo, $batchB, 'GR2 B', 'Sam'), UserError::class, 'letters, numbers');
Batches::useFormat($pdo, $batchB, 'Sam');
check('Handing it back to the format makes it follow again', [Grows::cultivars($pdo, $grow)[1]['batch_id'], (int) Grows::cultivars($pdo, $grow)[1]['batch_custom']], ['261124-CultivarB', 0]);
check("and leaves the batch that started alone", Grows::cultivars($pdo, $grow)[0]['batch_id'], '261119-CultivarA');

// --- A new format in Settings -------------------------------------------------------------------------
Settings::set($pdo, 'batch_format', '{room}-{YYMMDD}-{initials}');
$changed = Batches::refresh($pdo, null);
check('A new format renames batches that have not started', [$changed, Grows::cultivars($pdo, $grow)[1]['batch_id']], [1, 'GR2-261124-CB']);
check('but never one that has', Grows::cultivars($pdo, $grow)[0]['batch_id'], '261119-CultivarA');
check('nor a typed one', Grows::cultivars($pdo, $typed)[0]['batch_id'], 'MOTHER-7');
check('nor a cancelled grow', Grows::cultivars($pdo, $next)[0]['batch_id'], '261117-CultivarA-2');
Settings::set($pdo, 'batch_date', 'transplant');
Batches::refresh($pdo, null);
check('Dating by the day it goes into the room', Grows::cultivars($pdo, $grow)[1]['batch_id'], 'GR2-261206-CB');
check('and a batch whose clones were taken keeps its ID, whichever date the format uses', Grows::cultivars($pdo, $grow)[0]['batch_id'], '261119-CultivarA');
check('Running it again changes nothing', Batches::refresh($pdo, null), 0);

// --- Home Assistant and the pages -------------------------------------------------------------------------
$entities = HaSensors::build($pdo, '2026-11-19');
check('Room entities list each batch', array_column($entities['sensor.pistil_gr2']['attributes']['cultivars'], 'batch'), ['261119-CultivarA', 'GR2-261206-CB']);
checkTrue('Upcoming checkpoints say their batch', in_array('GR2-261206-CB', array_column($entities['sensor.pistil_upcoming']['attributes']['checkpoints'], 'batch'), true));

$pdo = null;
$base = startApp(['PISTIL_NOW' => '2026-11-19 09:00:00 Pacific/Auckland']);
$page = request($base . "?p=grow&id=$grow");
check('The grow page shows its batch IDs and how each is set', [$page['status'], strpos($page['body'], 'GR2-261206-CB') !== false, strpos($page['body'], 'Set when the batch started') !== false, strpos($page['body'], 'Follows the format and its date') !== false], [200, true, true, true]);
preg_match('/name="pistil-token" content="([^"]+)"/', $page['body'], $m);
$rename = request($base . '?p=batch-rename', ['_token' => $m[1], 'id' => (string) $batchB, 'grow_id' => (string) $grow, 'batch_id' => '261119-CultivarA']);
check('Typing a taken ID on the grow page shows why', [$rename['status'], strpos($rename['body'], 'already the batch ID of Cultivar A') !== false], [400, true]);
$rename = request($base . '?p=batch-rename', ['_token' => $m[1], 'id' => (string) $batchB, 'grow_id' => (string) $grow, 'batch_id' => 'B-2026-01']);
check('A free one is saved', [$rename['status'], $rename['headers']['location'] ?? ''], [303, "?p=grow&id=$grow&ok=batch#batches"]);
$today = request($base . '?p=today');
checkTrue("Today's list names the batch", strpos($today['body'], 'B-2026-01') !== false);
$settings = request($base . '?p=settings');
check('Settings shows the format and an example', [strpos($settings['body'], 'name="batch_format"') !== false, strpos($settings['body'], 'GR2-261119-CA') !== false], [true, true]);
$bad = request($base . '?p=settings-save', ['_token' => $m[1], 'batch_format' => '{date}-{cultivar}', 'batch_date' => 'clone', 'rooting_days' => '14', 'vege_days' => '10', 'flower_days' => '63', 'dry_days' => '10', 'plants_per_m2' => '9', 'fade_days' => '0', 'defoliate_day' => '21', 'reset_days' => '2', 'fade_label' => 'Athena Fade']);
check('A format with an unknown piece is refused', [$bad['status'], strpos($bad['body'], 'which isn&#039;t one PISTIL knows') !== false], [400, true]);

// --- A cultivar's abbreviation -------------------------------------------------------------------------------
check("{abbr} is the cultivar's abbreviation", Batches::format('{YYMMDD}-{abbr}', '2026-12-14', 'Cultivar A', 'GR2', 4, 'CA'), '261214-CA');
check('or its name when it has none', Batches::format('{YYMMDD}-{abbr}', '2026-12-14', 'Cultivar A', 'GR2', 4, ''), '261214-CultivarA');
check('New installs end batch IDs with it', Settings::DEFAULTS['batch_format'], '{YY}{MM}{DD}-{abbr}');
at('2026-11-15');
$pdo = freshDb();
$room = makeRoom($pdo);
$short = makeCultivar($pdo, ['abbreviation' => 'CA'], []);
$long = makeCultivar($pdo, ['name' => 'Cultivar B'], []);
$fresh = planGrow($pdo, ['room_id' => $room, 'start' => 'date', 'start_date' => '2026-12-01', 'rows' => [['cultivar_id' => $short, 'canopy_m2' => '5'], ['cultivar_id' => $long, 'canopy_m2' => '5']]]);
check("A grow's batches end with each abbreviation, or the name", array_column(Grows::cultivars($pdo, $fresh), 'batch_id'), ['261117-CA', '261117-CultivarB']);
$begun = planGrow($pdo, ['room_id' => makeRoom($pdo, ['name' => 'GR3']), 'start' => 'date', 'start_date' => '2026-11-20', 'rows' => [['cultivar_id' => $long, 'canopy_m2' => '5']]]);
$clone = checkpointOf($pdo, $begun, 'clone', 'Cultivar B');
Checkpoints::complete($pdo, (int) $clone['id'], $clone['planned_date'], Schedule::MOVE, 'Sam');
Pistil\Cultivars::save($pdo, ['abbreviation' => 'CB'] + Pistil\Cultivars::find($pdo, $long), [], $long);
check('Giving a cultivar an abbreviation renames its batches that have not started', Grows::cultivars($pdo, $fresh)[1]['batch_id'], '261117-CB');
check('but not one that has', Grows::cultivars($pdo, $begun)[0]['batch_id'], '261106-CultivarB');

finish();
