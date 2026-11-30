<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Finding checkpoints, ticking them off, and moving their dates.
 *
 * Every change goes through the room's Schedule, which keeps the rule that a
 * checkpoint sits offset_days from what it hangs off. preview() runs a change
 * both ways on a copy first, so the person can see what would move before
 * choosing (docs/spec.md, "When a date changes").
 */
final class Checkpoints
{
    private const SELECT = 'SELECT c.*, gc.name AS cultivar_name, gc.batch_id, gc.clones, g.code AS grow_code, g.room_id,
            g.cancelled_at, r.name AS room_name, r.sort_order AS room_order
       FROM checkpoints c
       JOIN grows g ON g.id = c.grow_id
       JOIN rooms r ON r.id = g.room_id
       LEFT JOIN grow_cultivars gc ON gc.id = c.grow_cultivar_id';

    public static function find(\PDO $pdo, int $id): ?array
    {
        return Db::one($pdo, self::SELECT . ' WHERE c.id = ?', [$id]);
    }

    /** @return list<array<string, mixed>> a grow's checkpoints in date order */
    public static function forGrow(\PDO $pdo, int $growId): array
    {
        return Db::all($pdo, self::SELECT . ' WHERE c.grow_id = ? ORDER BY c.planned_date, c.sort_order, gc.sort_order, c.id', [$growId]);
    }

    /**
     * Checkpoints not ticked off, due on or before $today plus $days, across
     * every room (or one room). Overdue ones first, as they're the oldest.
     *
     * @return list<array<string, mixed>>
     */
    public static function upcoming(\PDO $pdo, string $today, int $days, ?int $roomId = null): array
    {
        $sql = self::SELECT . ' WHERE c.done_at IS NULL AND g.cancelled_at IS NULL AND r.retired_at IS NULL AND c.planned_date <= ?';
        $params = [Dates::addDays($today, $days)];
        if ($roomId !== null) {
            $sql .= ' AND g.room_id = ?';
            $params[] = $roomId;
        }
        return Db::all($pdo, $sql . ' ORDER BY c.planned_date, r.sort_order, r.name, c.sort_order, gc.sort_order, c.id', $params);
    }

    /**
     * What ticking off or moving checkpoint $id to $date would change, done
     * both ways on copies of the room's schedule. 'choice' is false when
     * nothing hangs off it that would move, so there's nothing to ask.
     *
     * @return array{checkpoint: array, date: string, move: list<array>, pin: list<array>, choice: bool}
     */
    public static function preview(\PDO $pdo, int $id, string $date): array
    {
        $c = self::open($pdo, $id);
        if (!Dates::isDate($date)) {
            throw new UserError('Pick a date.');
        }
        $schedule = Schedule::forRoom($pdo, (int) $c['room_id']);
        $moved = clone $schedule;
        $pinned = clone $schedule;
        $moveChanges = $moved->move($id, $date, Schedule::MOVE);
        $pinChanges = $pinned->move($id, $date, Schedule::PIN);

        $rows = [];
        foreach (Db::all($pdo, self::SELECT . ' WHERE g.room_id = ? AND g.cancelled_at IS NULL', [$c['room_id']]) as $row) {
            $rows[(int) $row['id']] = $row;
        }
        $describe = static function (array $changes) use ($rows): array {
            $list = [];
            foreach ($changes as $changedId => $change) {
                $list[] = $change + ['id' => $changedId, 'row' => $rows[$changedId]];
            }
            return $list;
        };
        $others = array_diff_key($moveChanges, [$id => true]);
        return [
            'checkpoint' => $c,
            'date' => $date,
            'move' => $describe($moveChanges),
            'pin' => $describe($pinChanges),
            'choice' => $others !== [],
        ];
    }

    /**
     * Tick checkpoint $id off as done on $date, by $user. If $date isn't the
     * planned date, $mode says whether what hangs off it moves too.
     *
     * @return array<int, array{from: string, to: string}> the dates that changed
     */
    public static function complete(\PDO $pdo, int $id, string $date, string $mode, string $user, string $note = ''): array
    {
        return Db::transaction($pdo, static function () use ($pdo, $id, $date, $mode, $user, $note): array {
            $c = self::open($pdo, $id);
            if ($c['done_at'] !== null) {
                throw new UserError(Labels::checkpoint($c) . ' is already ticked off.');
            }
            if (!Dates::isDate($date)) {
                throw new UserError('Pick the day it was done.');
            }
            if ($date > Clock::today()) {
                throw new UserError("That day hasn't come yet. Tick it off on the day it's done.");
            }
            $schedule = Schedule::forRoom($pdo, (int) $c['room_id']);
            $changes = $schedule->complete($id, $date, $mode);
            $now = Clock::stamp();
            $schedule->save($pdo, $now);
            Db::update($pdo, 'checkpoints', $id, [
                'done_at' => $now,
                'done_by' => $user,
                'done_note' => Input::note($note, 1000),
                'updated_at' => $now,
            ]);
            // Planned batch IDs follow their dates. A batch starting now keeps its ID from here on.
            Batches::refresh($pdo, (int) $c['room_id'], $user);
            Events::log($pdo, 'checkpoint.done', (int) $c['grow_id'], "checkpoint:$id", [
                'label' => Labels::checkpoint($c),
                'date' => $date,
                'planned' => $c['planned_date'],
                'late_days' => Dates::diff($c['planned_date'], $date),
                'moved' => count(array_diff_key($changes, [$id => true])),
                'mode' => $mode,
            ], $user);
            return $changes;
        });
    }

    /** Un-tick checkpoint $id. Nothing moves. */
    public static function reopen(\PDO $pdo, int $id, string $user): void
    {
        Db::transaction($pdo, static function () use ($pdo, $id, $user): void {
            $c = self::open($pdo, $id);
            if ($c['done_at'] === null) {
                return;
            }
            $schedule = Schedule::forRoom($pdo, (int) $c['room_id']);
            $schedule->reopen($id);
            $now = Clock::stamp();
            $schedule->save($pdo, $now);
            Batches::refresh($pdo, (int) $c['room_id'], $user);
            Db::update($pdo, 'checkpoints', $id, ['done_at' => null, 'done_by' => null, 'done_note' => null, 'updated_at' => $now]);
            Events::log($pdo, 'checkpoint.reopened', (int) $c['grow_id'], "checkpoint:$id", ['label' => Labels::checkpoint($c)], $user);
        });
    }

    /**
     * Move checkpoint $id to $date. $mode says whether what hangs off it
     * moves too. A ticked-off checkpoint can be moved to fix the day it was
     * done, but not into the future.
     *
     * @return array<int, array{from: string, to: string}>
     */
    public static function move(\PDO $pdo, int $id, string $date, string $mode, string $user): array
    {
        return Db::transaction($pdo, static function () use ($pdo, $id, $date, $mode, $user): array {
            $c = self::open($pdo, $id);
            if (!Dates::isDate($date)) {
                throw new UserError('Pick a date.');
            }
            if (abs(Dates::diff(Clock::today(), $date)) > 3 * 366) {
                throw new UserError('That date is more than three years away. Check the year.');
            }
            if ($c['done_at'] !== null && $date > Clock::today()) {
                throw new UserError("It's ticked off, so it can't be done on a day that hasn't come yet.");
            }
            $schedule = Schedule::forRoom($pdo, (int) $c['room_id']);
            $changes = $schedule->move($id, $date, $mode);
            $schedule->save($pdo, Clock::stamp());
            Batches::refresh($pdo, (int) $c['room_id'], $user);
            if ($changes !== []) {
                Events::log($pdo, 'checkpoint.moved', (int) $c['grow_id'], "checkpoint:$id", [
                    'label' => Labels::checkpoint($c),
                    'from' => $c['planned_date'],
                    'to' => $date,
                    'moved' => count(array_diff_key($changes, [$id => true])),
                    'mode' => $mode,
                ], $user);
            }
            return $changes;
        });
    }

    /**
     * Tick off every checkpoint of a grow planned before today, each on its
     * planned day, so nothing moves. For a grow that was already under way
     * when it went into PISTIL. Returns how many were ticked off.
     */
    public static function catchUp(\PDO $pdo, int $growId, string $user): int
    {
        return Db::transaction($pdo, static function () use ($pdo, $growId, $user): int {
            $count = 0;
            foreach (self::forGrow($pdo, $growId) as $c) {
                if ($c['cancelled_at'] !== null) {
                    throw new UserError('That grow was cancelled, so its dates are fixed.');
                }
                if ($c['done_at'] === null && $c['planned_date'] < Clock::today()) {
                    self::complete($pdo, (int) $c['id'], $c['planned_date'], Schedule::PIN, $user, 'Caught up');
                    $count++;
                }
            }
            return $count;
        });
    }

    /**
     * Add an extra checkpoint to a grow, hanging $offset days off another of
     * its checkpoints. Returns its id.
     */
    public static function addExtra(\PDO $pdo, int $growId, string $name, int $anchorId, int $offset, string $user): int
    {
        return Db::transaction($pdo, static function () use ($pdo, $growId, $name, $anchorId, $offset, $user): int {
            $name = Input::text($name, 60);
            if ($name === '') {
                throw new UserError('Give the checkpoint a name.');
            }
            $anchor = self::find($pdo, $anchorId);
            if ($anchor === null || (int) $anchor['grow_id'] !== $growId) {
                throw new UserError('Pick which checkpoint it comes after.');
            }
            if ($anchor['cancelled_at'] !== null) {
                throw new UserError('That grow was cancelled.');
            }
            if (abs($offset) > 365) {
                throw new UserError('Keep it within a year of the checkpoint it hangs off.');
            }
            $date = Dates::addDays($anchor['planned_date'], $offset);
            $now = Clock::stamp();
            $id = Db::insert($pdo, 'checkpoints', [
                'grow_id' => $growId,
                'grow_cultivar_id' => $anchor['grow_cultivar_id'],
                'kind' => 'extra',
                'name' => $name,
                'anchor_rule' => 'checkpoint',
                'anchor_id' => $anchorId,
                'offset_days' => $offset,
                'planned_date' => $date,
                'baseline_date' => $date,
                'sort_order' => Planner::KIND_ORDER['extra'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $added = self::find($pdo, $id);
            Events::log($pdo, 'checkpoint.added', $growId, "checkpoint:$id", ['label' => Labels::checkpoint($added)], $user);
            return $id;
        });
    }

    /**
     * Delete an extra checkpoint (the built-in ones can only be moved).
     * Anything hanging off it keeps its date.
     */
    public static function deleteExtra(\PDO $pdo, int $id, string $user): void
    {
        Db::transaction($pdo, static function () use ($pdo, $id, $user): void {
            $c = self::open($pdo, $id);
            if ($c['kind'] !== 'extra') {
                throw new UserError('Only checkpoints added as extras can be deleted. Move this one instead.');
            }
            $schedule = Schedule::forRoom($pdo, (int) $c['room_id']);
            $schedule->remove([$id]);
            $schedule->save($pdo, Clock::stamp());
            Db::run($pdo, 'DELETE FROM checkpoints WHERE id = ?', [$id]);
            Events::log($pdo, 'checkpoint.deleted', (int) $c['grow_id'], "checkpoint:$id", ['label' => Labels::checkpoint($c)], $user);
        });
    }

    /** A checkpoint of a grow that isn't cancelled, or a UserError saying why not. */
    private static function open(\PDO $pdo, int $id): array
    {
        $c = self::find($pdo, $id);
        if ($c === null) {
            throw new UserError("That checkpoint doesn't exist any more.");
        }
        if ($c['cancelled_at'] !== null) {
            throw new UserError('That grow was cancelled, so its dates are fixed.');
        }
        return $c;
    }
}
