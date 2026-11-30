<?php

/**
 * Planning grows (src/Planner.php): the plan form's checks, every
 * checkpoint's date for one and two cultivars, plant counts, grows chained
 * one after another in a room, and a room holding one grow at a time.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Checkpoints;
use Pistil\Cultivars;
use Pistil\Dates;
use Pistil\Db;
use Pistil\Grows;
use Pistil\Labels;
use Pistil\Planner;
use Pistil\UserError;

at('2026-11-15');
$pdo = freshDb();
$room = makeRoom($pdo);
$a = makeCultivar($pdo);
$b = makeCultivar($pdo, ['name' => 'Cultivar B', 'rooting_days' => '12', 'vege_days' => '8', 'flower_days' => '56', 'dry_days' => '12', 'plants_per_m2' => '6', 'fade_days' => '0'], []);

// --- One grow, two cultivars, from a picked date -------------------------------
$plan = [
    'room_id' => $room, 'start' => 'date', 'start_date' => '2026-12-01', 'vege_days' => '',
    'rows' => [
        ['cultivar_id' => $a, 'canopy_m2' => '6', 'plants_per_m2' => ''],
        ['cultivar_id' => $b, 'canopy_m2' => '4', 'plants_per_m2' => ''],
    ],
];
$draft = Planner::draft($pdo, $plan);
check('A good plan has no errors', $draft['errors'], []);
check('Vege defaults to the longer preferred vege (A, 10 days)', $draft['vege_days'], 10);
check('Plants are canopy times plants per m²', array_column($draft['rows'], 'plants'), [54, 24]);
check('Total plants', $draft['plants'], 78);
check('Nothing is saved by a draft', (int) Pistil\Db::value($pdo, 'SELECT COUNT(*) FROM grows'), 0);

$grow1 = planGrow($pdo, $plan);
check('Every checkpoint of the grow, with its date', growDates($pdo, $grow1), [
    'Take Cultivar A clones' => '2026-11-17',
    'Take Cultivar B clones' => '2026-11-19',
    'Transplant into GR2' => '2026-12-01',
    'Flip to flower' => '2026-12-11',
    'Defoliate · Cultivar A' => '2027-01-01',
    'Start Athena Fade on Cultivar A' => '2027-02-05',
    'Harvest Cultivar B' => '2027-02-05',
    'Harvest Cultivar A' => '2027-02-12',
    'Room reset done' => '2027-02-14',
    'Dry finished for Cultivar B' => '2027-02-17',
    'Dry finished for Cultivar A' => '2027-02-22',
]);
$g = Grows::find($pdo, $grow1);
check('The grow gets the room name and a number', $g['code'], 'GR2 #1');
check('The grow keeps a copy of the room canopy and reset', [(float) $g['canopy_m2'], (int) $g['reset_days']], [10.0, 2]);
$gc = Grows::cultivars($pdo, $grow1);
check("The grow keeps a copy of each cultivar's numbers", [$gc[0]['name'], (int) $gc[0]['flower_days'], (int) $gc[1]['plants']], ['Cultivar A', 63, 24]);
check('Every checkpoint starts with its first plan as the baseline', (int) Pistil\Db::value($pdo, 'SELECT COUNT(*) FROM checkpoints WHERE grow_id = ? AND planned_date != baseline_date', [$grow1]), 0);
check('Planning is logged', Pistil\Events::forGrow($pdo, $grow1)[0]['action'], 'grow.planned');
check('and says who planned it', Pistil\Events::forGrow($pdo, $grow1)[0]['user'], 'Test grower');

// Changing a cultivar later doesn't change the grow
Cultivars::save($pdo, ['name' => 'Cultivar A', 'rooting_days' => '14', 'vege_days' => '10', 'flower_days' => '70', 'dry_days' => '10', 'plants_per_m2' => '9', 'fade_days' => '7'], [], $a);
check('Editing a cultivar leaves planned grows alone', checkpointOf($pdo, $grow1, 'harvest', 'Cultivar A')['planned_date'], '2027-02-12');
Cultivars::save($pdo, ['name' => 'Cultivar A', 'rooting_days' => '14', 'vege_days' => '10', 'flower_days' => '63', 'dry_days' => '10', 'plants_per_m2' => '9', 'fade_days' => '7'], [['name' => 'Defoliate', 'when' => 'flower_day', 'days' => '21']], $a);

// --- The next grow follows straight after ----------------------------------------
$draft2 = Planner::draft($pdo, ['room_id' => $room, 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '10']]]);
check('A room with a grow offers to follow it', $draft2['start'], 'after');
check('and knows which grow it follows', $draft2['after']['code'], 'GR2 #1');
$grow2 = planGrow($pdo, ['room_id' => $room, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '10']]]);
check('The next grow goes in the day after the room reset finishes', checkpointOf($pdo, $grow2, 'transplant')['planned_date'], '2027-02-15');
check('hanging one day off the reset', [(int) checkpointOf($pdo, $grow2, 'transplant')['anchor_id'], (int) checkpointOf($pdo, $grow2, 'transplant')['offset_days']], [(int) checkpointOf($pdo, $grow1, 'reset')['id'], 1]);
check('and its clones are taken a rooting time before', checkpointOf($pdo, $grow2, 'clone')['planned_date'], '2027-02-01');
check('The second grow is #2', Grows::find($pdo, $grow2)['code'], 'GR2 #2');
check('90 plants on 10 m² at 9 per m²', (int) Grows::cultivars($pdo, $grow2)[0]['plants'], 90);
$sameDay = Planner::draft($pdo, ['room_id' => $room, 'start' => 'after', 'same_day' => true, 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '10']]]);
$sameDayTransplant = array_values(array_filter($sameDay['checkpoints'], static fn (array $c): bool => $c['kind'] === 'transplant'))[0];
check('Ticked, a grow goes in on the last day of the reset instead', [$sameDayTransplant['planned_date'], $sameDayTransplant['offset_days']], [checkpointOf($pdo, $grow2, 'reset')['planned_date'], 0]);

// The example from the brief: a harvest in 15 days, a 2-day reset and 14 days
// rooting. Going in the day after the reset, the clones are taken in 4 days.
// Going in on the reset's last day (ticked), in 3 days.
$harvestA = checkpointOf($pdo, $grow1, 'harvest', 'Cultivar A')['planned_date'];
at(Dates::addDays($harvestA, -15));
$clones = checkpointOf($pdo, $grow2, 'clone');
check('Harvest in 15 days and a 2-day reset: take the next clones in 4 days', Dates::relative($clones['planned_date'], Pistil\Clock::today()), 'In 4 days');
check('and the dashboard line says how many to take, 20% over the 90 plants', Labels::checkpoint($clones, true), 'Take 108 Cultivar A clones for GR2');
$room4 = makeRoom($pdo, ['name' => 'GR4']);
$first4 = planGrow($pdo, ['room_id' => $room4, 'start' => 'date', 'start_date' => '2026-12-01', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '10']]]);
$next4 = planGrow($pdo, ['room_id' => $room4, 'start' => 'after', 'same_day' => true, 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '10']]]);
check('With the same-day box ticked, the clones are taken in 3 days', Dates::relative(checkpointOf($pdo, $next4, 'clone')['planned_date'], Pistil\Clock::today()), 'In 3 days');
check('The transplant day is vege day 0', Pistil\Stage::dayOf(Checkpoints::forGrow($pdo, $next4), checkpointOf($pdo, $next4, 'transplant')['planned_date']), 'Vege day 0');
at('2026-11-15');

// --- A grow with its own vege and plants per m² --------------------------------------
$room3 = makeRoom($pdo, ['name' => 'GR3', 'canopy_m2' => '12.5', 'reset_days' => '3']);
$grow3 = planGrow($pdo, ['room_id' => $room3, 'start' => 'date', 'start_date' => '2026-12-07', 'vege_days' => '14',
    'rows' => [['cultivar_id' => $b, 'canopy_m2' => '12,5', 'plants_per_m2' => '4.5']]]);
check('A typed vege length is used', checkpointOf($pdo, $grow3, 'flip')['planned_date'], '2026-12-21');
check('Comma decimals and own plants per m² work (12.5 x 4.5 = 56.25, so 56)', (int) Grows::cultivars($pdo, $grow3)[0]['plants'], 56);
check("A room's own reset days are used", checkpointOf($pdo, $grow3, 'reset')['planned_date'], Dates::addDays(checkpointOf($pdo, $grow3, 'harvest')['planned_date'], 3));
check('A cultivar with no Athena Fade gets no fade checkpoint', count(array_filter(Checkpoints::forGrow($pdo, $grow3), static fn ($c) => $c['kind'] === 'fade')), 0);

// --- Rounding plants ---------------------------------------------------------------
check('Plants round down (2.5 m² x 9 = 22.5)', Cultivars::plants(2.5, 9), 22);
check('A float that lands just under a whole number still counts it (0.3 x 10)', Cultivars::plants(0.3, 10), 3);
check('No canopy, no plants', Cultivars::plants(0.1, 1), 0);

// --- What the form refuses ---------------------------------------------------------
$errors = static fn (array $input): array => Planner::draft($pdo, $input)['errors'];
check('No room', $errors(['room_id' => 0, 'start' => 'date', 'start_date' => '2026-12-01', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '5']]]), ['Pick a room.']);
check('No cultivar', $errors(['room_id' => $room3, 'start' => 'date', 'start_date' => '2026-12-01', 'rows' => [['cultivar_id' => 0, 'canopy_m2' => '5']]]), ['Add at least one cultivar.']);
check('Too much canopy', $errors(['room_id' => $room, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '8'], ['cultivar_id' => $b, 'canopy_m2' => '4']]]),
    ['The cultivars take 12 m², but GR2 only has 10 m² of canopy.']);
check('Exactly the room canopy is fine', $errors(['room_id' => $room, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '7.5'], ['cultivar_id' => $b, 'canopy_m2' => '2.5']]]), []);
check('The same cultivar twice', $errors(['room_id' => $room, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '2'], ['cultivar_id' => $a, 'canopy_m2' => '2']]]),
    ['Cultivar A is in the plan twice. Give it one row with all its canopy.']);
check('Canopy that is not a number', $errors(['room_id' => $room, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => 'lots']]]),
    ['Give Cultivar A some of the canopy, in square metres, or leave it empty to fill the rest of the room.']);

// --- A cultivar left without m² fills the rest of the room ---------------------------------------
$drafted = static fn (array $rows): array => Planner::draft($pdo, ['room_id' => $room, 'start' => 'after', 'rows' => $rows]);
$one = $drafted([['cultivar_id' => $a, 'canopy_m2' => '']]);
check('Left empty, one cultivar fills the whole room', [$one['errors'], $one['rows'][0]['canopy_m2'], $one['total_m2']], [[], 10.0, 10.0]);
check('Next to one with m², it takes what is left', array_column($drafted([['cultivar_id' => $a, 'canopy_m2' => '6'], ['cultivar_id' => $b, 'canopy_m2' => '']])['rows'], 'canopy_m2'), [6.0, 4.0]);
check('Two left empty share it evenly', array_column($drafted([['cultivar_id' => $a, 'canopy_m2' => ''], ['cultivar_id' => $b, 'canopy_m2' => '']])['rows'], 'canopy_m2'), [5.0, 5.0]);
check('Shares go in tenths and never add up to more than the room', [Planner::shares(19, 3), Planner::shares(9.25, 2), Planner::shares(0, 2)], [[6.4, 6.3, 6.3], [4.6, 4.6], [0.0, 0.0]]);
check('With the room already full there is nothing to fill', $errors(['room_id' => $room, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '10'], ['cultivar_id' => $b, 'canopy_m2' => '']]]),
    ['GR2 has no canopy left for Cultivar B. Give it some m², or give the others less.']);
$filled = planGrow($pdo, ['room_id' => $room3, 'start' => 'date', 'start_date' => '2027-06-01', 'rows' => [['cultivar_id' => $b, 'canopy_m2' => '']]]);
check('and it saves with the share it was given', Db::value($pdo, 'SELECT canopy_m2 FROM grow_cultivars WHERE grow_id = ?', [$filled]), (float) Db::value($pdo, 'SELECT canopy_m2 FROM rooms WHERE id = ?', [$room3]));

// --- Clones: what the plants need, plus the cultivar's extra ---------------------------------------
check('90 plants and 20% more is 108 clones', Cultivars::clones(90, 20), 108);
check('A part clone rounds up', Cultivars::clones(32, 20), 39);
check('With no extra it is just the plants', Cultivars::clones(54, 0), 54);
$counted = $drafted([['cultivar_id' => $a, 'canopy_m2' => '10']]);
check('A plan counts each cultivar\'s clones (Cultivar A takes 20% extra unless set)', [$counted['rows'][0]['plants'], $counted['rows'][0]['clone_extra_pct'], $counted['rows'][0]['clones'], $counted['clones']], [90, 20, 108, 108]);
check('Zero plants per m²', $errors(['room_id' => $room, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '2', 'plants_per_m2' => '0']]]),
    ['Plants per m² for Cultivar A needs to be a number more than 0.']);
check('A bad vege length', $errors(['room_id' => $room, 'start' => 'after', 'vege_days' => 'ten', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '2']]]), ['Vege days needs to be a whole number from 0 to 180.']);
check('A bad start date', $errors(['room_id' => $room, 'start' => 'date', 'start_date' => '2026-02-30', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '2']]]), ['Pick the date the grow goes into the room.']);
$empty = makeRoom($pdo, ['name' => 'GR9']);
check('Following a grow in an empty room', $errors(['room_id' => $empty, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '2']]]), ['GR9 has nothing planned to follow, so pick a start date.']);
check('An empty room starts on a date by default', Planner::draft($pdo, ['room_id' => $empty])['start'], 'date');
Cultivars::retire($pdo, $b);
check('A retired cultivar', $errors(['room_id' => $room, 'start' => 'after', 'rows' => [['cultivar_id' => $b, 'canopy_m2' => '2']]]), ["One of the cultivars isn't in the library any more. Pick it again."]);
Cultivars::restore($pdo, $b);
$growsBefore = (int) Pistil\Db::value($pdo, 'SELECT COUNT(*) FROM grows');
checkThrows('Saving a plan with errors is refused', static fn () => Planner::save($pdo, ['room_id' => $room, 'start' => 'after', 'rows' => []], 'x'), UserError::class, 'Add at least one cultivar.');
check('and saves nothing', (int) Pistil\Db::value($pdo, 'SELECT COUNT(*) FROM grows'), $growsBefore);

// --- A room holds one grow at a time, from transplant to room reset -----------------------------------
// The same cases and words as tests/js/test_dates.js, which checks js/pistil.js
$gr1 = [
    ['code' => 'GR1 #1', 'start' => '2026-09-10', 'end' => '2026-12-24', 'cultivars' => 'Cultivar A (261117-CA)', 'many' => false],
    ['code' => 'GR1 #2', 'start' => '2027-03-01', 'end' => '2027-07-01', 'cultivars' => 'Cultivar B (270215-CB) and Cultivar C (270213-CC)', 'many' => true],
];
check('Going in while GR1 #1 is still in', Planner::sharing($gr1, '2026-12-01', '2027-04-06')['code'] ?? null, 'GR1 #1');
check('Going in on the day its reset finishes is fine', Planner::sharing($gr1, '2026-12-24', '2027-02-28'), null);
check('and so is finishing the reset on the day the next goes in', Planner::sharing($gr1, '2026-12-25', '2027-03-01'), null);
check('Still in when GR1 #2 goes in', Planner::sharing($gr1, '2026-12-25', '2027-04-30')['code'] ?? null, 'GR1 #2');
check('An empty room is free', Planner::sharing([], '2026-12-01', '2027-04-06'), null);
check('A short grow fits between the two', Planner::firstFit($gr1, '2026-12-01', 60), '2026-12-25');
check('A long one has to wait for GR1 #2', Planner::firstFit($gr1, '2026-12-01', 126), '2027-07-02');
check('A free date is its own first fit', Planner::firstFit($gr1, '2027-08-01', 126), '2027-08-01');
check('What it says when the room is taken', Planner::clash($gr1, 'GR1', '2026-12-01', '2027-04-06', '2026-12-01'),
    "Cultivar A (261117-CA) is in GR1 until the room reset on Thu 24 Dec, so this grow can't go in on Tue 1 Dec. The first day it can go in is Fri 2 Jul 2027, after Cultivar B (270215-CB) and Cultivar C (270213-CC).");
check('What it says when the grow would run into the next one', Planner::clash($gr1, 'GR1', '2026-12-25', '2027-04-30', '2026-12-01'),
    'This grow would still be in GR1 on Mon 1 Mar 2027, when Cultivar B (270215-CB) and Cultivar C (270213-CC) go in. The first day it can go in is Fri 2 Jul 2027.');
check('Nothing to say when it fits', Planner::clash($gr1, 'GR1', '2026-12-25', '2027-03-01', '2026-12-01'), null);
check('Cultivars are listed the way people write them', [Planner::andList(['A']), Planner::andList(['A', 'B']), Planner::andList(['A', 'B', 'C'])], ['A', 'A and B', 'A, B and C']);
check("A room's first free day is the day after its last reset, or today once that's past",
    [Planner::nextFree($gr1, '2026-12-01'), Planner::nextFree([], '2026-12-01'), Planner::nextFree([['code' => 'GR1 #1', 'start' => '2026-06-01', 'end' => '2026-10-01']], '2026-12-01')],
    ['2027-07-02', '2026-12-01', '2026-12-01']);

// In a real room: Cultivar A in GR5 from Tue 1 Dec, 10 days vege, 63 flower and a 2-day reset, so the room's
// taken until Sun 14 Feb
$room5 = makeRoom($pdo, ['name' => 'GR5']);
$inGr5 = static fn (string $date, array $more = []): array => Planner::draft($pdo, $more + ['room_id' => $room5, 'start' => 'date', 'start_date' => $date, 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '']]]);
$first5 = planGrow($pdo, ['room_id' => $room5, 'start' => 'date', 'start_date' => '2026-12-01', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '']]]);
$batch5 = Grows::cultivars($pdo, $first5)[0]['batch_id'];
check("A room's grows, when each has it and what's in it", Planner::busy($pdo, $room5),
    [['code' => 'GR5 #1', 'start' => '2026-12-01', 'end' => '2027-02-14', 'cultivars' => "Cultivar A ($batch5)", 'many' => false]]);
check('A grow of two cultivars names both, with their batch IDs', [Planner::busy($pdo, $room)[0]['cultivars'], Planner::busy($pdo, $room)[0]['many']],
    ['Cultivar A (261117-CultivarA) and Cultivar B (261119-CultivarB)', true]);
$taken = $inGr5('2027-01-10');
check('A grow on a date while GR5 #1 is in is refused, naming what is in the way and the first day it can go in', $taken['errors'],
    ["Cultivar A ($batch5) is in GR5 until the room reset on Sun 14 Feb 2027, so this grow can't go in on Sun 10 Jan 2027. The first day it can go in is Mon 15 Feb 2027."]);
check('and has no dates to show', $taken['checkpoints'], []);
checkThrows('Saving it is refused too', static fn () => planGrow($pdo, ['room_id' => $room5, 'start' => 'date', 'start_date' => '2027-01-10', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '']]]), UserError::class, 'The first day it can go in is Mon 15 Feb 2027.');
check('and saves nothing', (int) Db::value($pdo, 'SELECT COUNT(*) FROM grows WHERE room_id = ?', [$room5]), 1);
check('Going in on the day its reset finishes is fine', $inGr5('2027-02-14')['errors'], []);
$after5 = $inGr5('2027-02-15');
$clone5 = array_values(array_filter($after5['checkpoints'], static fn (array $c): bool => $c['kind'] === 'clone'))[0]['planned_date'];
check("The day after is fine, though its clones are taken while GR5 #1 is in (clones don't need the room)", [$after5['errors'], $clone5], [[], '2027-02-01']);
check('A grow that would still be in when GR5 #1 goes in is refused', $inGr5('2026-10-01')['errors'],
    ["This grow would still be in GR5 on Tue 1 Dec, when Cultivar A ($batch5) goes in. The first day it can go in is Mon 15 Feb 2027."]);
check('One whose reset finishes the day GR5 #1 goes in fits before it', $inGr5('2026-09-17')['errors'], []);
check('A day later it would not', count($inGr5('2026-09-18')['errors']), 1);
check('Straight after never shares the room', Planner::draft($pdo, ['room_id' => $room5, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '']]])['errors'], []);
Grows::cancel($pdo, $first5, 'Test grower');
check('A cancelled grow leaves the room free', [Planner::busy($pdo, $room5), $inGr5('2027-01-10')['errors']], [[], []]);

finish();
