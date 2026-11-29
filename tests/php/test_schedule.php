<?php

/**
 * The schedule engine (src/Schedule.php), in memory with no database.
 *
 * The room has two grows. Grow 1 has two cultivars with different flower
 * times, so it shows the room reset following the last harvest. Grow 2
 * follows grow 1's reset, so it shows dates moving from one grow to the next.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Schedule;
use Pistil\UserError;

/** id, grow, kind, rule, anchor, offset (dates come from recompute) */
function roomRows(): array
{
    $rows = [
        // Grow 1: fixed start 1 Dec 2026, 8 days vege
        [1, 1, 'transplant', 'fixed', null, 0, '2026-12-01'],
        [2, 1, 'clone', 'checkpoint', 1, -14],          // Take A clones
        [3, 1, 'clone', 'checkpoint', 1, -12],          // Take B clones
        [4, 1, 'flip', 'checkpoint', 1, 8],
        [5, 1, 'harvest', 'checkpoint', 4, 56],         // B, 8 weeks
        [6, 1, 'harvest', 'checkpoint', 4, 63],         // A, 9 weeks
        [7, 1, 'fade', 'checkpoint', 6, -7],            // A's Athena Fade
        [8, 1, 'dry', 'checkpoint', 5, 12],             // B dry
        [9, 1, 'dry', 'checkpoint', 6, 10],             // A dry
        [10, 1, 'extra', 'checkpoint', 4, 21],          // Defoliate A
        [11, 1, 'reset', 'last_harvest', null, 2],
        // Grow 2: straight after grow 1's reset, 10 days vege, one cultivar
        [21, 2, 'transplant', 'checkpoint', 11, 0],
        [22, 2, 'clone', 'checkpoint', 21, -14],
        [23, 2, 'flip', 'checkpoint', 21, 10],
        [24, 2, 'harvest', 'checkpoint', 23, 63],
        [25, 2, 'dry', 'checkpoint', 24, 10],
        [26, 2, 'reset', 'last_harvest', null, 2],
    ];
    return array_map(static fn (array $r): array => [
        'id' => $r[0], 'grow_id' => $r[1], 'kind' => $r[2], 'anchor_rule' => $r[3], 'anchor_id' => $r[4],
        'offset_days' => $r[5], 'planned_date' => $r[6] ?? '2000-01-01', 'done_at' => null,
    ], $rows);
}

function room(): Schedule
{
    $s = new Schedule(roomRows());
    $s->recompute();
    return $s;
}

$expected = [
    1 => '2026-12-01', 2 => '2026-11-17', 3 => '2026-11-19', 4 => '2026-12-09', 5 => '2027-02-03',
    6 => '2027-02-10', 7 => '2027-02-03', 8 => '2027-02-15', 9 => '2027-02-20', 10 => '2026-12-30',
    11 => '2027-02-12', 21 => '2027-02-12', 22 => '2027-01-29', 23 => '2027-02-22', 24 => '2027-04-26',
    25 => '2027-05-06', 26 => '2027-04-28',
];

// --- Laying out the dates ---------------------------------------------------
$s = room();
check('Every date is laid out from what it hangs off', $s->dates(), $expected);
check('The rule holds everywhere', $s->violations(), []);
check('The room reset follows the later harvest (A, 9 weeks)', $s->date(11), '2027-02-12');
check('Grow 2 goes in the day grow 1 is reset', $s->date(21), '2027-02-12');
check('Grow 2 clones are taken 14 days before that', $s->date(22), '2027-01-29');
$order = $s->order();
checkTrue('Anchors come before what hangs off them', array_search(11, $order, true) > array_search(6, $order, true)
    && array_search(11, $order, true) > array_search(5, $order, true)
    && array_search(21, $order, true) > array_search(11, $order, true));
$again = clone $s;
$again->recompute();
check('Laying out again changes nothing', $again->dates(), $expected);

// --- Moving with MOVE ------------------------------------------------------
// A 10-day vege instead of 8: the flip moves 2 days, and so does everything after it
$s = room();
$changes = $s->move(4, '2026-12-11', Schedule::MOVE);
$shifted = [];
foreach ([4, 5, 6, 7, 8, 9, 10, 11, 21, 22, 23, 24, 25, 26] as $id) {
    $shifted[$id] = ['from' => $expected[$id], 'to' => \Pistil\Dates::addDays($expected[$id], 2)];
}
ksort($changes);
check('MOVE: the flip and everything after it move 2 days, across both grows', $changes, $shifted);
check('MOVE: the transplant and clones before the flip stay put', [$s->date(1), $s->date(2), $s->date(3)], [$expected[1], $expected[2], $expected[3]]);
check('MOVE: the rule still holds', $s->violations(), []);
check('MOVE: the flip now sits 10 days after the transplant', $s->get(4)['offset_days'], 10);
check('MOVE: harvests keep their flower days', [$s->get(5)['offset_days'], $s->get(6)['offset_days']], [56, 63]);
check('MOVE: what changed is listed by new date', array_keys($s->move(4, '2026-12-12', Schedule::MOVE))[0], 4);

// --- Moving with PIN -------------------------------------------------------
$s = room();
$changes = $s->move(4, '2026-12-11', Schedule::PIN);
check('PIN: only the flip moves', $changes, [4 => ['from' => '2026-12-09', 'to' => '2026-12-11']]);
$pinned = $expected;
$pinned[4] = '2026-12-11';
check('PIN: every other date stays', $s->dates(), $pinned);
check('PIN: the harvests now sit 2 days closer to the flip', [$s->get(5)['offset_days'], $s->get(6)['offset_days']], [54, 61]);
check('PIN: the rule still holds', $s->violations(), []);

// --- The room reset follows whichever harvest is last ----------------------
$s = room();
$s->move(5, '2027-02-15', Schedule::MOVE);   // B now comes down after A
check('Moving B past A makes B the last harvest, so the reset follows B', $s->date(11), '2027-02-17');
check('and grow 2 follows the reset', [$s->date(21), $s->date(22)], ['2027-02-17', '2027-02-03']);
check("and A's own fade and dry don't move", [$s->date(7), $s->date(9)], [$expected[7], $expected[9]]);
check("and B's dry moves with B", $s->date(8), '2027-02-27');
check('Rule holds after the last harvest changes', $s->violations(), []);

$s = room();
$s->move(5, '2027-02-07', Schedule::MOVE);   // B still comes down before A
check('Moving B but leaving A last keeps the reset where it was', $s->date(11), $expected[11]);

$s = room();
$s->move(6, '2027-02-08', Schedule::MOVE);   // A two days early, still after B
check('A harvest 2 days early brings the reset 2 days earlier', $s->date(11), '2027-02-10');
check("and pulls in A's fade", $s->date(7), '2027-02-01');

// --- Ticking off -------------------------------------------------------------
$s = room();
check('Ticking off on the planned day moves nothing', $s->complete(2, '2026-11-17', Schedule::MOVE), []);
check('and the checkpoint is done', $s->get(2)['done'], true);
$changes = $s->complete(4, '2026-12-11', Schedule::MOVE);
check('Ticking off the flip 2 days late with MOVE moves what follows', count($changes), 14);
// Now move the transplant: the done flip mustn't move, nor what hangs off it
$s->move(1, '2026-11-30', Schedule::MOVE);
check('A ticked-off checkpoint never moves', [$s->date(2), $s->date(4)], ['2026-11-17', '2026-12-11']);
check('What hangs off a ticked-off flip works from the day it was done', $s->date(6), '2027-02-12');
check('Rule holds with ticked-off checkpoints', $s->violations(), []);

// Un-ticking leaves the checkpoint on the day it was done
$s = room();
$s->complete(2, '2026-11-17', Schedule::MOVE);
$s->move(1, '2026-12-04', Schedule::MOVE);   // the transplant slips 3 days after the clones were taken
check('Ticked-off clones stayed put when the transplant slipped', $s->date(2), '2026-11-17');
$s->reopen(2);
check('Un-ticking leaves them on the day they were taken', $s->date(2), '2026-11-17');
check('and now they sit 17 days before the transplant', $s->get(2)['offset_days'], -17);
check('and the rule holds', $s->violations(), []);

// --- Removing checkpoints (cancelled grows, deleted extras) -----------------
$s = room();
$s->remove(range(1, 11));
check('Cancelling grow 1 leaves grow 2 on its dates', [$s->date(21), $s->date(22), $s->date(24)], [$expected[21], $expected[22], $expected[24]]);
check('and grow 2 now starts on a fixed date', [$s->get(21)['anchor_rule'], $s->get(21)['anchor_id']], ['fixed', null]);
check('and the rule holds', $s->violations(), []);

$rows = roomRows();
$rows[] = ['id' => 30, 'grow_id' => 1, 'kind' => 'extra', 'anchor_rule' => 'checkpoint', 'anchor_id' => 10, 'offset_days' => 7, 'planned_date' => '2000-01-01', 'done_at' => null];
$s = new Schedule($rows);
$s->recompute();
check('An extra can hang off another extra', $s->date(30), '2027-01-06');
$s->remove([10]);
check('Deleting the extra it hung off keeps its date', $s->date(30), '2027-01-06');
check('and hangs it off the flip instead', [$s->get(30)['anchor_id'], $s->get(30)['offset_days']], [4, 28]);
$s->move(4, '2026-12-10', Schedule::MOVE);
check('so it still moves with the flip', $s->date(30), '2027-01-07');

// A middle grow cancelled: the one after it hangs off the one before
$rows = roomRows();
foreach ([[41, 'transplant', 'checkpoint', 26, 0], [42, 'flip', 'checkpoint', 41, 10], [43, 'harvest', 'checkpoint', 42, 63], [44, 'reset', 'last_harvest', null, 2]] as $r) {
    $rows[] = ['id' => $r[0], 'grow_id' => 3, 'kind' => $r[1], 'anchor_rule' => $r[2], 'anchor_id' => $r[3], 'offset_days' => $r[4], 'planned_date' => '2000-01-01', 'done_at' => null];
}
$s = new Schedule($rows);
$s->recompute();
$grow3Start = $s->date(41);
$s->remove([21, 22, 23, 24, 25, 26]);
check('Cancelling the middle grow keeps grow 3 on its date', $s->date(41), $grow3Start);
check("and hangs grow 3 off grow 1's reset", [$s->get(41)['anchor_rule'], $s->get(41)['anchor_id']], ['checkpoint', 11]);
$s->move(6, '2027-02-12', Schedule::MOVE);
check("so grow 1's late harvest still pushes grow 3", $s->date(41), \Pistil\Dates::addDays($grow3Start, 2));

// --- Re-anchoring ------------------------------------------------------------
$s = room();
$s->anchorTo(21, 'fixed', null);
check('Fixing grow 2 to a date keeps the date', [$s->date(21), $s->get(21)['anchor_rule']], [$expected[21], 'fixed']);
$s->move(6, '2027-02-20', Schedule::MOVE);
check("and grow 1's harvest no longer pushes it", $s->date(21), $expected[21]);
$s->anchorTo(21, 'checkpoint', 11);
check('Hanging it off the reset again keeps its date', $s->date(21), $expected[21]);
check('with the gap as its offset', $s->get(21)['offset_days'], -10);
checkThrows("A checkpoint can't hang off something that hangs off it", static function (): void {
    $s = room();
    $s->anchorTo(1, 'checkpoint', 6);
}, UserError::class);
$s = room();
try {
    $s->anchorTo(1, 'checkpoint', 6);
} catch (UserError $e) {
}
check('and a refused re-anchor changes nothing', [$s->get(1)['anchor_rule'], $s->dates()], ['fixed', $expected]);

// --- What hangs off what ---------------------------------------------------
$s = room();
check('Everything after the flip, in date order', $s->following(4), [10, 22, 5, 7, 6, 11, 21, 8, 9, 23, 24, 26, 25]);
check('Nothing hangs off a dry', $s->following(9), []);
$s->complete(10, '2026-12-30', Schedule::MOVE);
checkTrue('Ticked-off checkpoints are left out', !in_array(10, $s->following(4), true));

// --- Saving ------------------------------------------------------------------
$s = new Schedule(array_map(static function (array $r) use ($expected): array {
    $r['planned_date'] = $expected[$r['id']];
    return $r;
}, roomRows()));
check('Nothing to save straight after loading', $s->changedIds(), []);
$s->recompute();
check('Nothing to save after laying out dates that were already right', $s->changedIds(), []);
$s->move(23, '2027-02-24', Schedule::PIN);
check("Only what changed is saved: the flip, and the harvest's new offset that keeps its date", $s->changedIds(), [23, 24]);

// --- Mistakes are refused -----------------------------------------------------
checkThrows('Moving to a non-date is refused', static fn () => room()->move(4, '31/12/2026', Schedule::MOVE), InvalidArgumentException::class);
checkThrows('An unknown way of moving is refused', static fn () => room()->move(4, '2026-12-11', 'shove'), InvalidArgumentException::class);
checkThrows('An unknown checkpoint is refused', static fn () => room()->move(999, '2026-12-11', Schedule::MOVE), InvalidArgumentException::class);
checkThrows('A loop is found, not followed forever', static function (): void {
    $s = new Schedule([
        ['id' => 1, 'grow_id' => 1, 'kind' => 'extra', 'anchor_rule' => 'checkpoint', 'anchor_id' => 2, 'offset_days' => 1, 'planned_date' => '2026-12-01', 'done_at' => null],
        ['id' => 2, 'grow_id' => 1, 'kind' => 'extra', 'anchor_rule' => 'checkpoint', 'anchor_id' => 1, 'offset_days' => 1, 'planned_date' => '2026-12-02', 'done_at' => null],
    ]);
    $s->recompute();
}, LogicException::class);

$missing = new Schedule([['id' => 5, 'grow_id' => 1, 'kind' => 'flip', 'anchor_rule' => 'checkpoint', 'anchor_id' => 4, 'offset_days' => 8, 'planned_date' => '2026-12-09', 'done_at' => null]]);
$missing->recompute();
check('A checkpoint whose anchor is missing keeps its date rather than guessing', $missing->date(5), '2026-12-09');

// --- Daylight saving -----------------------------------------------------------
$s = new Schedule([
    ['id' => 1, 'grow_id' => 1, 'kind' => 'transplant', 'anchor_rule' => 'fixed', 'anchor_id' => null, 'offset_days' => 0, 'planned_date' => '2027-03-20', 'done_at' => null],
    ['id' => 2, 'grow_id' => 1, 'kind' => 'flip', 'anchor_rule' => 'checkpoint', 'anchor_id' => 1, 'offset_days' => 21, 'planned_date' => '2000-01-01', 'done_at' => null],
]);
$s->recompute();
check('Three weeks across the end of daylight saving is still three weeks', $s->date(2), '2027-04-10');

finish();
