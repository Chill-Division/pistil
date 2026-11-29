<?php

declare(strict_types=1);

namespace Pistil;

/**
 * The checkpoints of one room, and the rule that keeps their dates in step.
 *
 * Every checkpoint hangs off another one (its anchor), a set number of days
 * (its offset) before or after it. The exceptions are a grow that starts on a
 * date someone picked ("fixed"), and the room reset, which hangs off whichever
 * of its grow's harvests is last ("last_harvest"). docs/spec.md has the table
 * of what hangs off what.
 *
 * The rule PISTIL keeps at all times:
 *
 *     a checkpoint that isn't ticked off is exactly offset_days after the
 *     date it hangs off
 *
 * Ticked-off checkpoints keep the date they were done on, whatever happens
 * around them, and anything hanging off one works from that date.
 *
 * A Schedule holds a whole room, because the grows in a room hang off each
 * other (the next grow goes in when this one's room reset is done). It works
 * in memory and saves nothing until save(), so the same code shows a
 * preview ("these 9 checkpoints would move") and then does it for real.
 */
final class Schedule
{
    /** Changing a date: everything that hangs off it moves too. */
    public const MOVE = 'move';

    /** Changing a date: only that checkpoint moves, the rest keep their dates. */
    public const PIN = 'pin';

    /**
     * @var array<int, array{id: int, grow_id: int, kind: string, anchor_rule: string,
     *     anchor_id: ?int, offset_days: int, planned_date: string, done: bool}>
     */
    private array $nodes = [];

    /** @var array<int, array> the checkpoints as they were loaded or last saved */
    private array $saved = [];

    /** @param iterable<array<string, mixed>> $rows checkpoint rows, as the database has them */
    public function __construct(iterable $rows = [])
    {
        foreach ($rows as $row) {
            $node = self::node($row);
            $this->nodes[$node['id']] = $node;
        }
        $this->saved = $this->nodes;
    }

    /** Every checkpoint of every grow in a room, apart from cancelled grows. */
    public static function forRoom(\PDO $pdo, int $roomId): self
    {
        return new self(Db::all(
            $pdo,
            'SELECT c.id, c.grow_id, c.kind, c.anchor_rule, c.anchor_id, c.offset_days, c.planned_date, c.done_at
               FROM checkpoints c
               JOIN grows g ON g.id = c.grow_id
              WHERE g.room_id = ? AND g.cancelled_at IS NULL',
            [$roomId]
        ));
    }

    /**
     * Add a checkpoint that isn't in the database yet, for planning a grow.
     * Give it a negative id. recompute() works out its date.
     */
    public function add(array $row): void
    {
        $node = self::node($row + ['planned_date' => '1970-01-01', 'done' => false]);
        if (isset($this->nodes[$node['id']])) {
            throw new \InvalidArgumentException('Checkpoint ' . $node['id'] . ' is already in the schedule');
        }
        $this->nodes[$node['id']] = $node;
    }

    public function has(int $id): bool
    {
        return isset($this->nodes[$id]);
    }

    /** @return array{id: int, grow_id: int, kind: string, anchor_rule: string, anchor_id: ?int, offset_days: int, planned_date: string, done: bool} */
    public function get(int $id): array
    {
        if (!isset($this->nodes[$id])) {
            throw new \InvalidArgumentException("Checkpoint $id isn't in this room's schedule");
        }
        return $this->nodes[$id];
    }

    public function date(int $id): string
    {
        return $this->get($id)['planned_date'];
    }

    /** @return array<int, string> id => date, for every checkpoint */
    public function dates(): array
    {
        return array_map(static fn (array $n): string => $n['planned_date'], $this->nodes);
    }

    /**
     * The date checkpoint $id's own date is worked out from: its anchor's
     * date, or the last harvest's date for a room reset. Null for a fixed
     * date (and for an anchor that isn't here, which shouldn't happen, but
     * then the date is left where it is rather than guessed).
     */
    public function base(int $id): ?string
    {
        $node = $this->get($id);
        if ($node['anchor_rule'] === 'checkpoint') {
            return isset($this->nodes[$node['anchor_id']]) ? $this->nodes[$node['anchor_id']]['planned_date'] : null;
        }
        if ($node['anchor_rule'] === 'last_harvest') {
            $latest = $this->latestHarvest($node['grow_id']);
            return $latest === null ? null : $this->nodes[$latest]['planned_date'];
        }
        return null;
    }

    /**
     * Every checkpoint id, in an order where each comes after everything it
     * hangs off, so working through it in order sees anchors before the
     * checkpoints that use them.
     *
     * @return list<int>
     */
    public function order(): array
    {
        $waiting = [];
        $dependents = [];
        foreach (array_keys($this->nodes) as $id) {
            $anchors = $this->anchorsOf($id);
            $waiting[$id] = count($anchors);
            foreach ($anchors as $anchor) {
                $dependents[$anchor][] = $id;
            }
        }
        $ready = array_keys(array_filter($waiting, static fn (int $count): bool => $count === 0));
        $order = [];
        while ($ready !== []) {
            $id = array_shift($ready);
            $order[] = $id;
            foreach ($dependents[$id] ?? [] as $next) {
                if (--$waiting[$next] === 0) {
                    $ready[] = $next;
                }
            }
        }
        if (count($order) !== count($this->nodes)) {
            throw new \LogicException('Some checkpoints hang off each other in a loop');
        }
        return $order;
    }

    /**
     * Put every checkpoint that isn't ticked off at its anchor's date plus
     * its offset. Changes nothing when the rule already holds.
     */
    public function recompute(): void
    {
        foreach ($this->order() as $id) {
            if ($this->nodes[$id]['done']) {
                continue;
            }
            $base = $this->base($id);
            if ($base !== null) {
                $this->nodes[$id]['planned_date'] = Dates::addDays($base, $this->nodes[$id]['offset_days']);
            }
        }
    }

    /**
     * Give checkpoint $id the date $date.
     *
     * MOVE: everything that hangs off it, in this grow and the grows after it
     * in the room, moves with it. PIN: only $id moves, and everything else
     * keeps its date (what hangs off it now sits a different number of days
     * from it).
     *
     * @return array<int, array{from: string, to: string}> what changed, $id included, by new date
     */
    public function move(int $id, string $date, string $mode): array
    {
        $this->get($id);
        if (!Dates::isDate($date)) {
            throw new \InvalidArgumentException("Not a date: $date");
        }
        if ($mode !== self::MOVE && $mode !== self::PIN) {
            throw new \InvalidArgumentException("Not a way to move dates: $mode");
        }

        $before = $this->dates();
        $basesBefore = [];
        foreach (array_keys($this->nodes) as $other) {
            $basesBefore[$other] = $this->base($other);
        }

        $this->nodes[$id]['planned_date'] = $date;
        // Its own offset now says how far it really is from its anchor
        $this->repin($id);

        if ($mode === self::PIN) {
            // Whatever hung off it would follow it in recompute(). Fix each
            // one's offset so it stays on its date instead.
            foreach ($this->nodes as $other => $node) {
                if ($other !== $id && !$node['done'] && $this->base($other) !== $basesBefore[$other]) {
                    $this->repin($other);
                }
            }
        }

        $this->recompute();
        return $this->changesSince($before);
    }

    /**
     * Tick checkpoint $id off as done on $date. If that isn't the day it was
     * planned for, it moves there first, with what hangs off it following or
     * not as $mode says (see move()).
     *
     * @return array<int, array{from: string, to: string}> what changed
     */
    public function complete(int $id, string $date, string $mode): array
    {
        $changes = $this->get($id)['planned_date'] === $date ? [] : $this->move($id, $date, $mode);
        $this->nodes[$id]['done'] = true;
        return $changes;
    }

    /**
     * Un-tick checkpoint $id. It stays on the date it was done, and nothing
     * else moves.
     */
    public function reopen(int $id): void
    {
        $this->get($id);
        $this->nodes[$id]['done'] = false;
        // Its anchor may have moved since it was ticked off, so measure its
        // offset again, or recompute() would jump it to a new date
        $this->repin($id);
    }

    /**
     * Hang checkpoint $id off something else: another checkpoint, the last
     * harvest, or nothing (a fixed date). It keeps its date.
     */
    public function anchorTo(int $id, string $rule, ?int $anchorId): void
    {
        $node = $this->get($id);
        if (!in_array($rule, ['fixed', 'checkpoint', 'last_harvest'], true) || ($rule === 'checkpoint') !== ($anchorId !== null)) {
            throw new \InvalidArgumentException('An anchor needs a checkpoint, and only the checkpoint rule has one');
        }
        if ($anchorId !== null) {
            $this->get($anchorId);
        }
        $this->nodes[$id]['anchor_rule'] = $rule;
        $this->nodes[$id]['anchor_id'] = $anchorId;
        try {
            $this->order();
        } catch (\LogicException $e) {
            $this->nodes[$id] = $node;
            throw new UserError("A checkpoint can't hang off one that hangs off it.");
        }
        $this->repin($id);
    }

    /**
     * Take checkpoints out of the schedule (a cancelled grow, a deleted
     * extra). Anything left hanging off one of them is hung off the nearest
     * checkpoint still here, and every remaining checkpoint keeps its date.
     *
     * @param list<int> $ids
     */
    public function remove(array $ids): void
    {
        $gone = array_fill_keys($ids, true);
        foreach ($this->nodes as $id => $node) {
            if (!isset($gone[$id]) && $node['anchor_rule'] === 'checkpoint' && isset($gone[$node['anchor_id']])) {
                $survivor = $this->survivor($node['anchor_id'], $gone);
                $this->nodes[$id]['anchor_rule'] = $survivor === null ? 'fixed' : 'checkpoint';
                $this->nodes[$id]['anchor_id'] = $survivor;
            }
        }
        foreach ($ids as $id) {
            unset($this->nodes[$id]);
        }
        // Keep every date: measure each offset again from its (maybe new)
        // anchor. For checkpoints whose anchor didn't change this is a no-op.
        foreach (array_keys($this->nodes) as $id) {
            if (!$this->nodes[$id]['done']) {
                $this->repin($id);
            }
        }
    }

    /**
     * The checkpoints that hang off $id, directly or further down the line,
     * that aren't ticked off. In date order.
     *
     * @return list<int>
     */
    public function following(int $id): array
    {
        $this->get($id);
        $dependents = [];
        foreach (array_keys($this->nodes) as $other) {
            foreach ($this->anchorsOf($other) as $anchor) {
                $dependents[$anchor][] = $other;
            }
        }
        $found = [];
        $queue = [$id];
        while ($queue !== []) {
            foreach ($dependents[array_shift($queue)] ?? [] as $next) {
                if (!isset($found[$next])) {
                    $found[$next] = true;
                    $queue[] = $next;
                }
            }
        }
        $ids = array_values(array_filter(array_keys($found), fn (int $x): bool => !$this->nodes[$x]['done']));
        usort($ids, fn (int $a, int $b): int => [$this->nodes[$a]['planned_date'], $a] <=> [$this->nodes[$b]['planned_date'], $b]);
        return $ids;
    }

    /**
     * Checkpoints where the rule doesn't hold. Always empty, unless a bug or
     * a hand edit to the database broke it. The tests check after every step.
     *
     * @return list<int>
     */
    public function violations(): array
    {
        $bad = [];
        foreach ($this->nodes as $id => $node) {
            if ($node['done']) {
                continue;
            }
            $base = $this->base($id);
            if ($base !== null && Dates::addDays($base, $node['offset_days']) !== $node['planned_date']) {
                $bad[] = $id;
            }
        }
        return $bad;
    }

    /**
     * Saved checkpoints whose date, offset or anchor changed since they were
     * loaded or last saved.
     *
     * @return list<int>
     */
    public function changedIds(): array
    {
        $changed = [];
        foreach ($this->nodes as $id => $node) {
            $old = $this->saved[$id] ?? null;
            if ($id > 0 && $old !== null && ($old['planned_date'] !== $node['planned_date']
                || $old['offset_days'] !== $node['offset_days']
                || $old['anchor_rule'] !== $node['anchor_rule']
                || $old['anchor_id'] !== $node['anchor_id'])) {
                $changed[] = $id;
            }
        }
        return $changed;
    }

    /**
     * Write every changed date, offset and anchor to the database. Call it
     * inside Db::transaction(). Ticking off (done_at, done_by) is saved by
     * Checkpoints, which knows who did it.
     */
    public function save(\PDO $pdo, string $now): void
    {
        foreach ($this->changedIds() as $id) {
            $node = $this->nodes[$id];
            Db::update($pdo, 'checkpoints', $id, [
                'planned_date' => $node['planned_date'],
                'offset_days' => $node['offset_days'],
                'anchor_rule' => $node['anchor_rule'],
                'anchor_id' => $node['anchor_id'],
                'updated_at' => $now,
            ]);
        }
        $this->saved = $this->nodes;
    }

    /** @param array<int, string> $before id => date */
    private function changesSince(array $before): array
    {
        $changes = [];
        foreach ($this->nodes as $id => $node) {
            if (isset($before[$id]) && $before[$id] !== $node['planned_date']) {
                $changes[$id] = ['from' => $before[$id], 'to' => $node['planned_date']];
            }
        }
        uksort($changes, static fn (int $a, int $b): int => [$changes[$a]['to'], $a] <=> [$changes[$b]['to'], $b]);
        return $changes;
    }

    /** Set $id's offset so its anchor's date plus the offset is its current date. */
    private function repin(int $id): void
    {
        $base = $this->base($id);
        if ($base !== null) {
            $this->nodes[$id]['offset_days'] = Dates::diff($base, $this->nodes[$id]['planned_date']);
        }
    }

    /**
     * The checkpoints $id's date is worked out from.
     *
     * @return list<int>
     */
    private function anchorsOf(int $id): array
    {
        $node = $this->nodes[$id];
        if ($node['anchor_rule'] === 'checkpoint') {
            return isset($this->nodes[$node['anchor_id']]) ? [$node['anchor_id']] : [];
        }
        if ($node['anchor_rule'] === 'last_harvest') {
            return $this->harvests($node['grow_id']);
        }
        return [];
    }

    /** @return list<int> the harvest checkpoints of a grow */
    private function harvests(int $growId): array
    {
        $ids = [];
        foreach ($this->nodes as $id => $node) {
            if ($node['grow_id'] === $growId && $node['kind'] === 'harvest') {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    /** The grow's harvest with the latest date (the highest id if two share it). */
    private function latestHarvest(int $growId): ?int
    {
        $latest = null;
        foreach ($this->harvests($growId) as $id) {
            if ($latest === null || [$this->nodes[$id]['planned_date'], $id] > [$this->nodes[$latest]['planned_date'], $latest]) {
                $latest = $id;
            }
        }
        return $latest;
    }

    /**
     * Walk up from a checkpoint that's being removed to the nearest one that
     * isn't, through what each hangs off. Null when the trail ends at a
     * fixed date.
     *
     * @param array<int, true> $gone
     */
    private function survivor(int $id, array $gone): ?int
    {
        $seen = [];
        while (isset($gone[$id])) {
            if (isset($seen[$id]) || !isset($this->nodes[$id])) {
                return null;
            }
            $seen[$id] = true;
            $node = $this->nodes[$id];
            if ($node['anchor_rule'] === 'checkpoint') {
                $id = $node['anchor_id'];
            } elseif ($node['anchor_rule'] === 'last_harvest' && ($latest = $this->latestHarvest($node['grow_id'])) !== null) {
                $id = $latest;
            } else {
                return null;
            }
        }
        return $id;
    }

    /** A checkpoint row as the schedule keeps it. */
    private static function node(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'grow_id' => (int) $row['grow_id'],
            'kind' => (string) $row['kind'],
            'anchor_rule' => (string) $row['anchor_rule'],
            'anchor_id' => $row['anchor_id'] === null ? null : (int) $row['anchor_id'],
            'offset_days' => (int) $row['offset_days'],
            'planned_date' => (string) $row['planned_date'],
            'done' => array_key_exists('done', $row) ? (bool) $row['done'] : !empty($row['done_at']),
        ];
    }
}
