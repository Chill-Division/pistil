<?php

/**
 * Where a grow is up to (src/Stage.php) and what checkpoints say on screen
 * and on the dashboard (src/Labels.php).
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Labels;
use Pistil\Stage;

$c = static fn (string $kind, string $date, bool $done = false): array => ['kind' => $kind, 'planned_date' => $date, 'done_at' => $done ? '2026-01-01T00:00:00+13:00' : null];
$grow = ['cancelled_at' => null];
$plan = [
    $c('clone', '2026-11-17'), $c('transplant', '2026-12-01'), $c('flip', '2026-12-11'),
    $c('harvest', '2027-02-05'), $c('harvest', '2027-02-12'), $c('reset', '2027-02-14'),
];
$tick = static function (array $plan, array $kinds) use ($c): array {
    foreach ($plan as &$p) {
        if (in_array($p['kind'], $kinds, true)) {
            $p['done_at'] = '2026-01-01T00:00:00+13:00';
        }
    }
    return $plan;
};

check('Nothing ticked off: planned', Stage::of($grow, $plan, '2026-11-10')['label'], 'Planned, into the room Tue 1 Dec');
check('Clones taken: rooting', Stage::of($grow, $tick($plan, ['clone']), '2026-11-20')['short'], 'Clones rooting');
$vege = Stage::of($grow, $tick($plan, ['clone', 'transplant']), '2026-12-06');
check('Transplanted: vege day 5 of 10', [$vege['label'], $vege['short'], $vege['day'], $vege['of']], ['Vege day 5 of 10', 'Vege day 5', 5, 10]);
check('Vege progress', $vege['progress'], 0.5);
$flower = Stage::of($grow, $tick($plan, ['clone', 'transplant', 'flip']), '2027-01-28');
check('Flipped: flower day 48 of 63 (the longest harvest)', $flower['label'], 'Flower day 48 of 63');
check('The flip day itself is day 0', Stage::of($grow, $tick($plan, ['clone', 'transplant', 'flip']), '2026-12-11')['day'], 0);
check('An overdue harvest runs past its length', Stage::of($grow, $tick($plan, ['clone', 'transplant', 'flip']), '2027-02-16')['label'], 'Flower day 67 of 63');
check('and progress stops at full', Stage::of($grow, $tick($plan, ['clone', 'transplant', 'flip']), '2027-02-16')['progress'], 1.0);
$oneHarvest = $tick($plan, ['clone', 'transplant', 'flip']);
$oneHarvest[3]['done_at'] = '2027-02-05T10:00:00+13:00';
check('One of two harvests done: still flowering', Stage::of($grow, $oneHarvest, '2027-02-08')['key'], 'flower');
check('Every harvest done: room reset, with its ready day', Stage::of($grow, $tick($plan, ['clone', 'transplant', 'flip', 'harvest']), '2027-02-13')['label'], 'Room reset, ready Sun 14 Feb');
check('Reset ticked off: finished', Stage::of($grow, $tick($plan, ['clone', 'transplant', 'flip', 'harvest', 'reset']), '2027-02-20')['label'], 'Finished Sun 14 Feb');
check('A day in another year says its year', Stage::of($grow, $plan, '2025-11-10')['label'], 'Planned, into the room Tue 1 Dec 2026');
check('So does a reset that finishes next year', Stage::of($grow, $tick($plan, ['clone', 'transplant', 'flip', 'harvest']), '2026-12-31')['label'], 'Room reset, ready Sun 14 Feb 2027');
check('Cancelled beats everything', Stage::of(['cancelled_at' => '2026-12-01T00:00:00+13:00'], $tick($plan, ['clone', 'transplant']), '2026-12-06')['key'], 'cancelled');

// --- Labels ------------------------------------------------------------------------
$l = static fn (string $kind, ?string $cultivar, bool $withRoom, string $name = ''): string => Labels::checkpoint(['kind' => $kind, 'name' => $name, 'cultivar_name' => $cultivar, 'room_name' => 'GR2'], $withRoom);
check('Clones on the grow page', $l('clone', 'Cultivar A', false), 'Take Cultivar A clones');
check('Clones on the dashboard (the example from the brief)', $l('clone', 'Cultivar A', true), 'Take Cultivar A clones for GR2');
check('With how many to take', Labels::checkpoint(['kind' => 'clone', 'name' => '', 'cultivar_name' => 'Cultivar A', 'room_name' => 'GR1', 'clones' => 108], true), 'Take 108 Cultivar A clones for GR1');
check('and on the grow page', Labels::checkpoint(['kind' => 'clone', 'name' => '', 'cultivar_name' => 'Cultivar A', 'room_name' => 'GR1', 'clones' => 108], false), 'Take 108 Cultivar A clones');
check('Transplant always names the room', $l('transplant', null, false), 'Transplant into GR2');
check('Flip on the grow page', $l('flip', null, false), 'Flip to flower');
check('Flip on the dashboard', $l('flip', null, true), 'Flip GR2 to flower');
check('Harvest on the dashboard', $l('harvest', 'Cultivar A', true), 'Harvest Cultivar A in GR2');
check('Fade uses its saved name', $l('fade', 'Cultivar A', false, 'Start Athena Fade'), 'Start Athena Fade on Cultivar A');
check('Fade under another name', $l('fade', 'Cultivar A', true, 'Start flush'), 'Start flush on Cultivar A in GR2');
check('Dry finished', $l('dry', 'Cultivar A', true), 'Dry finished for Cultivar A from GR2');
check('Reset on the grow page', $l('reset', null, false), 'Room reset done');
check('Reset on the dashboard', $l('reset', null, true), 'GR2 reset done');
check('An extra with a cultivar', $l('extra', 'Cultivar A', false, 'Defoliate'), 'Defoliate · Cultivar A');
check('An extra that is a thing, not a verb', $l('extra', 'Cultivar C', true, 'Lollipop'), 'Lollipop · Cultivar C in GR2');
check('An extra for the whole room', $l('extra', null, true, 'Check the dehumidifiers'), 'Check the dehumidifiers in GR2');
check('A cultivar name with a macron', $l('clone', 'Cultivar Kōwhai', true), 'Take Cultivar Kōwhai clones for GR2');

finish();
