<?php

/**
 * Each room at a glance (src/Overview.php): which grow counts as the one in
 * the room, even when someone forgot to tick off the room reset, and
 * catching up a grow that was already under way when it went into PISTIL
 * (Checkpoints::catchUp).
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Checkpoints;
use Pistil\Events;
use Pistil\Grows;
use Pistil\Overview;
use Pistil\Rooms;
use Pistil\Schedule;
use Pistil\UserError;

at('2026-10-01');
$pdo = freshDb();
$roomId = makeRoom($pdo);
$a = makeCultivar($pdo, ['rooting_days' => '7', 'vege_days' => '7', 'flower_days' => '56'], []);
$first = planGrow($pdo, ['room_id' => $roomId, 'start' => 'date', 'start_date' => '2026-10-08', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '10']]]);
$second = planGrow($pdo, ['room_id' => $roomId, 'start' => 'after', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '10']]]);
$room = Rooms::find($pdo, $roomId);

// --- Which grow is in the room ------------------------------------------------------------
$view = Overview::room($pdo, $room, '2026-10-01');
check('Before anything goes in, the room shows its first grow', [(int) $view['grow']['id'], $view['stage']['key']], [$first, 'planned']);
check('and the grow after it is up next', array_map(static fn (array $g): int => (int) $g['id'], $view['after']), [$second]);
check('Its next checkpoint is the first one not ticked off', $view['next']['kind'], 'clone');

// The first grow comes and goes, but nobody ticks off the room reset
at('2026-12-20');
$caught = Checkpoints::catchUp($pdo, $first, 'Sam');
$reset = checkpointOf($pdo, $first, 'reset');
Checkpoints::reopen($pdo, (int) $reset['id'], 'Sam');
foreach (['clone', 'transplant'] as $kind) {
    $c = checkpointOf($pdo, $second, $kind);
    Checkpoints::complete($pdo, (int) $c['id'], $c['planned_date'], Schedule::MOVE, 'Sam');
}
$view = Overview::room($pdo, $room, '2026-12-20');
check('Once the next grow is transplanted, it is the one in the room, even with the reset not ticked', (int) $view['grow']['id'], $second);
check('and nothing is listed after it', $view['after'], []);
check("The forgotten reset still shows as overdue on Today, so it gets ticked", in_array((int) $reset['id'], array_map('intval', array_column(Checkpoints::upcoming($pdo, '2026-12-20', 0), 'id')), true), true);

// --- Catching up ------------------------------------------------------------------------------
$pastDue = count(array_filter(Checkpoints::forGrow($pdo, $first), static fn (array $c): bool => $c['planned_date'] < '2026-12-20'));
check('Catching up ticked off everything planned before today (the dry, due today, waits)', [$caught, $caught > 0], [$pastDue, true]);
check('and left the dry that is due today', checkpointOf($pdo, $first, 'dry')['done_at'], null);
check('each on its planned day, so no date moved', count(array_filter(Checkpoints::forGrow($pdo, $first), static fn (array $c): bool => $c['planned_date'] !== $c['baseline_date'])), 0);
check('with a note saying so', checkpointOf($pdo, $first, 'flip')['done_note'], 'Caught up');
check('and each in the history', count(array_filter(Events::forGrow($pdo, $first), static fn (array $e): bool => $e['action'] === 'checkpoint.done')), $caught);

at('2026-11-10');
$third = planGrow($pdo, ['room_id' => makeRoom($pdo, ['name' => 'GR3']), 'start' => 'date', 'start_date' => '2026-11-01', 'rows' => [['cultivar_id' => $a, 'canopy_m2' => '10']]]);
$before = growDates($pdo, $third);
check('A grow added mid-vege catches up to today and no further', Checkpoints::catchUp($pdo, $third, 'Sam'), 3);
$after = growDates($pdo, $third);
check('Its clones, transplant and flip are ticked off', [$after['Take Cultivar A clones'], $after['Transplant into GR3'], $after['Flip to flower']], [$before['Take Cultivar A clones'] . ' (done)', $before['Transplant into GR3'] . ' (done)', $before['Flip to flower'] . ' (done)']);
check('and its harvest is still to come, on the same day', $after['Harvest Cultivar A'], $before['Harvest Cultivar A']);
check('Catching up again finds nothing more', Checkpoints::catchUp($pdo, $third, 'Sam'), 0);
Grows::cancel($pdo, $third, 'Sam');
checkThrows("A cancelled grow can't be caught up", static fn () => Checkpoints::catchUp($pdo, $third, 'Sam'), UserError::class, 'cancelled');

finish();
