<?php

/**
 * The schedule engine under a few thousand random changes: dates moved
 * either way, ticked off early and late, un-ticked, extras removed. After
 * every one of them:
 *
 * - the rule holds (each open checkpoint sits offset_days from its anchor)
 * - ticked-off checkpoints haven't moved, unless they were the one changed
 * - PIN moved nothing but the checkpoint changed
 * - MOVE moved nothing that doesn't hang off it
 * - checkpoints hanging straight off it moved by exactly the same days
 *
 * The seeds are fixed, so a failure happens again the same way on any PC.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Dates;
use Pistil\Schedule;

/** A room of three grows chained one after the other, two cultivars each. */
function chainRows(): array
{
    $rows = [];
    $id = 1;
    $add = static function (int $grow, string $kind, string $rule, ?int $anchor, int $offset, string $date = '2000-01-01') use (&$rows, &$id): int {
        $rows[] = ['id' => $id, 'grow_id' => $grow, 'kind' => $kind, 'anchor_rule' => $rule, 'anchor_id' => $anchor,
            'offset_days' => $offset, 'planned_date' => $date, 'done_at' => null];
        return $id++;
    };
    $reset = null;
    for ($grow = 1; $grow <= 3; $grow++) {
        $t = $reset === null ? $add($grow, 'transplant', 'fixed', null, 0, '2026-12-01') : $add($grow, 'transplant', 'checkpoint', $reset, 0);
        $f = $add($grow, 'flip', 'checkpoint', $t, 8 + $grow);
        foreach ([[14, 63, 7, 10], [12, 56, 0, 12]] as [$rooting, $flower, $fade, $dry]) {
            $add($grow, 'clone', 'checkpoint', $t, -$rooting);
            $h = $add($grow, 'harvest', 'checkpoint', $f, $flower);
            if ($fade > 0) {
                $add($grow, 'fade', 'checkpoint', $h, -$fade);
            }
            $add($grow, 'dry', 'checkpoint', $h, $dry);
            $e = $add($grow, 'extra', 'checkpoint', $f, 21);
            $add($grow, 'extra', 'checkpoint', $e, 14);
        }
        $reset = $add($grow, 'reset', 'last_harvest', null, 2);
    }
    return $rows;
}

$runs = 40;
$stepsPerRun = 60;
$problems = 0;
$operations = 0;
for ($seed = 1; $seed <= $runs; $seed++) {
    mt_srand($seed);
    $s = new Schedule(chainRows());
    $s->recompute();
    for ($step = 1; $step <= $stepsPerRun; $step++) {
        $ids = array_keys($s->dates());
        $id = $ids[mt_rand(0, count($ids) - 1)];
        $node = $s->get($id);
        $before = $s->dates();
        $doneBefore = array_filter($ids, static fn (int $x): bool => $s->get($x)['done']);
        $mode = mt_rand(0, 1) ? Schedule::MOVE : Schedule::PIN;
        $shift = mt_rand(-10, 10);
        $roll = mt_rand(1, 10);
        $where = "seed $seed step $step";
        $operations++;

        if ($roll <= 6) {
            // Move it
            $following = $s->following($id);
            $direct = array_filter($ids, static fn (int $x): bool => $x !== $id && !$s->get($x)['done']
                && $s->get($x)['anchor_rule'] === 'checkpoint' && $s->get($x)['anchor_id'] === $id);
            $target = Dates::addDays($node['planned_date'], $shift);
            $changes = $s->move($id, $target, $mode);
            if ($s->date($id) !== $target) {
                $problems++;
                echo "[FAIL] $where: $id didn't land on $target\n";
            }
            foreach (array_keys($changes) as $changed) {
                if ($changed === $id) {
                    continue;
                }
                if ($mode === Schedule::PIN) {
                    $problems++;
                    echo "[FAIL] $where: PIN moved $changed as well as $id\n";
                } elseif (!in_array($changed, $following, true)) {
                    $problems++;
                    echo "[FAIL] $where: MOVE of $id moved $changed, which doesn't hang off it\n";
                }
            }
            if ($mode === Schedule::MOVE && !$node['done']) {
                foreach ($direct as $child) {
                    if (Dates::diff($before[$child], $s->date($child)) !== $shift) {
                        $problems++;
                        echo "[FAIL] $where: $child hangs straight off $id but moved " . Dates::diff($before[$child], $s->date($child)) . " days, not $shift\n";
                    }
                }
            }
        } elseif ($roll <= 8) {
            // Tick it off, on time or a few days either way
            if (!$node['done']) {
                $s->complete($id, Dates::addDays($node['planned_date'], intdiv($shift, 3)), $mode);
                if (!$s->get($id)['done']) {
                    $problems++;
                    echo "[FAIL] $where: $id isn't ticked off\n";
                }
            }
        } elseif ($roll === 9) {
            if ($node['done']) {
                $s->reopen($id);
                if ($s->dates() !== $before) {
                    $problems++;
                    echo "[FAIL] $where: un-ticking $id moved dates\n";
                }
            }
        } else {
            // Remove an extra (the only kind that can be deleted)
            if ($node['kind'] === 'extra') {
                $s->remove([$id]);
                $after = $s->dates();
                unset($before[$id]);
                if ($after !== $before) {
                    $problems++;
                    echo "[FAIL] $where: removing extra $id moved dates\n";
                }
                continue;
            }
        }

        foreach ($doneBefore as $done) {
            if ($done !== $id && $s->has($done) && $s->date($done) !== $before[$done]) {
                $problems++;
                echo "[FAIL] $where: ticked-off $done moved from {$before[$done]} to {$s->date($done)}\n";
            }
        }
        if (($bad = $s->violations()) !== []) {
            $problems++;
            echo "[FAIL] $where: the rule broke for " . implode(', ', $bad) . "\n";
        }
        $s->order(); // never a loop
    }
}

checkTrue("$operations random changes kept every rule", $problems === 0, "$problems problems (see above)");

// MOVE there and back again puts everything back
mt_srand(99);
$back = 0;
for ($i = 0; $i < 200; $i++) {
    $s = new Schedule(chainRows());
    $s->recompute();
    $start = $s->dates();
    $ids = array_keys($start);
    $id = $ids[mt_rand(0, count($ids) - 1)];
    $shift = mt_rand(-15, 15);
    $s->move($id, Dates::addDays($start[$id], $shift), Schedule::MOVE);
    $s->move($id, $start[$id], Schedule::MOVE);
    if ($s->dates() !== $start) {
        $back++;
    }
}
check('Moving a checkpoint and moving it back restores every date (200 tries)', $back, 0);

finish();
