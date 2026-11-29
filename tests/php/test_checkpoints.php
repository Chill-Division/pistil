<?php

/**
 * Ticking off, moving and adding checkpoints, and cancelling grows, through
 * the database (src/Checkpoints.php and src/Grows.php). The previews must
 * match what is then done, and grows chained in a room must move together.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Checkpoints;
use Pistil\Db;
use Pistil\Dates;
use Pistil\Events;
use Pistil\Grows;
use Pistil\Schedule;
use Pistil\UserError;

at('2026-11-15');
$pdo = freshDb();
$room = makeRoom($pdo);
$a = makeCultivar($pdo);
$grow1 = planGrow($pdo, ['room_id' => $room, 'start' => 'date', 'start_date' => '2026-12-01', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '10']]]);
$grow2 = planGrow($pdo, ['room_id' => $room, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '10']]]);
$before1 = growDates($pdo, $grow1);
$before2 = growDates($pdo, $grow2);

// --- Ticking off on the day ----------------------------------------------------------
at('2026-11-17');
$clone = checkpointOf($pdo, $grow1, 'clone');
check('Clones planned for today', $clone['planned_date'], '2026-11-17');
$preview = Checkpoints::preview($pdo, (int) $clone['id'], '2026-11-17');
check('Ticking off on the planned day needs no choice', $preview['choice'], false);
check('Ticking off on the planned day moves nothing', Checkpoints::complete($pdo, (int) $clone['id'], '2026-11-17', Schedule::MOVE, 'Sam'), []);
$clone = checkpointOf($pdo, $grow1, 'clone');
check('It is ticked off, by Sam', [$clone['done_by'], $clone['done_at'] !== null], ['Sam', true]);
checkThrows('Ticking it off twice is refused', static fn () => Checkpoints::complete($pdo, (int) $clone['id'], '2026-11-17', Schedule::MOVE, 'Sam'), UserError::class, 'already ticked off');
checkThrows("Ticking off on a day that hasn't come is refused", static fn () => Checkpoints::complete($pdo, (int) checkpointOf($pdo, $grow1, 'transplant')['id'], '2026-12-01', Schedule::MOVE, 'Sam'), UserError::class, "hasn't come yet");

// --- Ticking off late, with what follows moving ----------------------------------------
at('2026-12-03');
$transplant = checkpointOf($pdo, $grow1, 'transplant');
$preview = Checkpoints::preview($pdo, (int) $transplant['id'], '2026-12-03');
check('Transplanting 2 days late offers a choice', $preview['choice'], true);
check('MOVE would move the transplant and everything after it in both grows', count($preview['move']), 1 + (count($before1) - 2) + (count($before2)));
check('PIN would move only the transplant', array_column($preview['pin'], 'id'), [(int) $transplant['id']]);
check('The preview lists the transplant first', $preview['move'][0]['id'], (int) $transplant['id']);
check('and says where each one goes', [$preview['move'][0]['from'], $preview['move'][0]['to']], ['2026-12-01', '2026-12-03']);

$changes = Checkpoints::complete($pdo, (int) $transplant['id'], '2026-12-03', Schedule::MOVE, 'Sam');
check('What was done matches the preview', array_keys($changes), array_column($preview['move'], 'id'));
$after1 = growDates($pdo, $grow1);
check('The flip moved 2 days', $after1['Flip to flower'], Dates::addDays($before1['Flip to flower'], 2));
check('The ticked-off clones stayed', $after1['Take Cultivar A clones'], '2026-11-17 (done)');
check('The next grow moved 2 days too', growDates($pdo, $grow2)['Transplant into GR2'], Dates::addDays($before2['Transplant into GR2'], 2));
$event = Events::forGrow($pdo, $grow1)[0];
check('The history says it was 2 days late and moved the rest', Events::describe($event), 'Ticked off Transplant into GR2, 2 days late, and moved ' . (count($preview['move']) - 1) . ' checkpoints after it');
check('Checkpoint dates moved, the baseline remembers the first plan', checkpointOf($pdo, $grow1, 'flip')['baseline_date'], $before1['Flip to flower']);

// --- Ticking off late, keeping the other dates (PIN) -----------------------------------------
$flipBefore = checkpointOf($pdo, $grow1, 'flip');
$harvestBefore = checkpointOf($pdo, $grow1, 'harvest');
at(Dates::addDays($flipBefore['planned_date'], 1));
Checkpoints::complete($pdo, (int) $flipBefore['id'], Pistil\Clock::today(), Schedule::PIN, 'Sam');
check('A late flip with PIN leaves the harvest where it was', checkpointOf($pdo, $grow1, 'harvest')['planned_date'], $harvestBefore['planned_date']);
check('so the grow flowers a day shorter', (int) checkpointOf($pdo, $grow1, 'harvest')['offset_days'], 62);
check('The history says it was a day late, and moved nothing else', Events::describe(Events::forGrow($pdo, $grow1)[0]), 'Ticked off Flip to flower, 1 day late');

// --- Un-ticking ------------------------------------------------------------------------
Checkpoints::reopen($pdo, (int) $flipBefore['id'], 'Sam');
$flip = checkpointOf($pdo, $grow1, 'flip');
check('Un-ticking clears who and when', [$flip['done_at'], $flip['done_by']], [null, null]);
check('and leaves it on the day it was done', $flip['planned_date'], Pistil\Clock::today());
check('The history says so', Events::describe(Events::forGrow($pdo, $grow1)[0]), 'Un-ticked Flip to flower');
Checkpoints::reopen($pdo, (int) $flip['id'], 'Sam');
check('Un-ticking something not ticked does nothing', Events::forGrow($pdo, $grow1)[0]['action'], 'checkpoint.reopened');

// --- Moving a date (the 10-day vege instead of 8) ------------------------------------------
$harvest = checkpointOf($pdo, $grow1, 'harvest');
$preview = Checkpoints::preview($pdo, (int) $harvest['id'], Dates::addDays($harvest['planned_date'], 3));
check('Moving a harvest offers a choice (fade, dry, reset and grow 2 hang off it)', $preview['choice'], true);
$changes = Checkpoints::move($pdo, (int) $harvest['id'], Dates::addDays($harvest['planned_date'], 3), Schedule::MOVE, 'Sam');
check('A 3-day later harvest pushes grow 2 back 3 days', checkpointOf($pdo, $grow2, 'transplant')['planned_date'], Dates::addDays($before2['Transplant into GR2'], 5));
$dry = checkpointOf($pdo, $grow2, 'dry');
check('Nothing hangs off a dry, so moving it needs no choice', Checkpoints::preview($pdo, (int) $dry['id'], Dates::addDays($dry['planned_date'], 4))['choice'], false);
checkThrows('A date years away is refused', static fn () => Checkpoints::move($pdo, (int) $dry['id'], '2031-01-01', Schedule::MOVE, 'Sam'), UserError::class, 'three years');
$clone = checkpointOf($pdo, $grow1, 'clone');
checkThrows("A ticked-off checkpoint can't be moved into the future", static fn () => Checkpoints::move($pdo, (int) $clone['id'], Dates::addDays(Pistil\Clock::today(), 2), Schedule::MOVE, 'Sam'), UserError::class);
Checkpoints::move($pdo, (int) $clone['id'], '2026-11-16', Schedule::PIN, 'Sam');
check('but its done date can be corrected', checkpointOf($pdo, $grow1, 'clone')['planned_date'], '2026-11-16');

// --- Extras ----------------------------------------------------------------------------------
$flip = checkpointOf($pdo, $grow1, 'flip');
$lollipop = Checkpoints::addExtra($pdo, $grow1, 'Lollipop', (int) $flip['id'], 14, 'Sam');
$added = Checkpoints::find($pdo, $lollipop);
check('An extra lands its days after its anchor', $added['planned_date'], Dates::addDays($flip['planned_date'], 14));
check("It belongs to its anchor's cultivar (none for the flip)", $added['grow_cultivar_id'], null);
$tidy = Checkpoints::addExtra($pdo, $grow1, 'Tidy up', $lollipop, 2, 'Sam');
Checkpoints::deleteExtra($pdo, $lollipop, 'Sam');
check('Deleting an extra keeps what hung off it on its date', Checkpoints::find($pdo, $tidy)['planned_date'], Dates::addDays($flip['planned_date'], 16));
check('and hangs it off the flip', [(int) Checkpoints::find($pdo, $tidy)['anchor_id'], (int) Checkpoints::find($pdo, $tidy)['offset_days']], [(int) $flip['id'], 16]);
checkThrows("Built-in checkpoints can't be deleted", static fn () => Checkpoints::deleteExtra($pdo, (int) $flip['id'], 'Sam'), UserError::class, 'Move this one instead');
checkThrows('An extra needs a name', static fn () => Checkpoints::addExtra($pdo, $grow1, '  ', (int) $flip['id'], 1, 'Sam'), UserError::class);
checkThrows("An extra can't hang off another grow's checkpoint", static fn () => Checkpoints::addExtra($pdo, $grow1, 'Odd', (int) checkpointOf($pdo, $grow2, 'flip')['id'], 1, 'Sam'), UserError::class);

// --- Upcoming --------------------------------------------------------------------------------
at('2026-12-20');
$upcoming = Checkpoints::upcoming($pdo, '2026-12-20', 14);
checkTrue('Upcoming lists only open checkpoints', count(array_filter($upcoming, static fn ($c) => $c['done_at'] !== null)) === 0);
checkTrue('Upcoming is in date order', array_column($upcoming, 'planned_date') === (static function (array $d): array {
    sort($d);
    return $d;
})(array_column($upcoming, 'planned_date')));
checkTrue('Overdue ones are included (the flip was due before today)', in_array('flip', array_column($upcoming, 'kind'), true));
checkTrue('Nothing past the window', max(array_column($upcoming, 'planned_date')) <= '2027-01-03');

// --- Cancelling ------------------------------------------------------------------------------
$grow3 = planGrow($pdo, ['room_id' => $room, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '5']]]);
$grow3Start = checkpointOf($pdo, $grow3, 'transplant')['planned_date'];
Grows::cancel($pdo, $grow2, 'Sam');
check('Cancelling the middle grow keeps the next one on its date', checkpointOf($pdo, $grow3, 'transplant')['planned_date'], $grow3Start);
check("and hangs it off grow 1's reset", (int) checkpointOf($pdo, $grow3, 'transplant')['anchor_id'], (int) checkpointOf($pdo, $grow1, 'reset')['id']);
check('A cancelled grow is marked', Grows::find($pdo, $grow2)['cancelled_at'] !== null, true);
check('and leaves the upcoming list', count(array_filter(Checkpoints::upcoming($pdo, '2026-12-20', 400), static fn ($c) => (int) $c['grow_id'] === $grow2)), 0);
checkThrows("A cancelled grow's checkpoints can't be ticked off", static fn () => Checkpoints::complete($pdo, (int) checkpointOf($pdo, $grow2, 'flip')['id'], '2026-12-20', Schedule::MOVE, 'Sam'), UserError::class, 'cancelled');
Grows::cancel($pdo, $grow2, 'Sam');
check('Cancelling twice does nothing more', count(array_filter(Events::forGrow($pdo, $grow2), static fn ($e) => $e['action'] === 'grow.cancelled')), 1);
$h = checkpointOf($pdo, $grow1, 'harvest');
Checkpoints::move($pdo, (int) $h['id'], Dates::addDays($h['planned_date'], 1), Schedule::MOVE, 'Sam');
check("Grow 1's later harvest now pushes grow 3", checkpointOf($pdo, $grow3, 'transplant')['planned_date'], Dates::addDays($grow3Start, 1));
check('Every checkpoint in the room still keeps the rule', Schedule::forRoom($pdo, $room)->violations(), []);

finish();
