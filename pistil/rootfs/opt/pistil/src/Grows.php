<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Grows: one run of a room, from taking clones to a clean room. Planner makes
 * them, Checkpoints moves their dates, and this class finds and cancels them.
 */
final class Grows
{
    private const SELECT = 'SELECT g.*, r.name AS room_name,
            t.planned_date AS start_date, t.done_at AS start_done,
            rs.id AS reset_id, rs.planned_date AS end_date, rs.done_at AS end_done
       FROM grows g
       JOIN rooms r ON r.id = g.room_id
       LEFT JOIN checkpoints t ON t.grow_id = g.id AND t.kind = \'transplant\'
       LEFT JOIN checkpoints rs ON rs.grow_id = g.id AND rs.kind = \'reset\'';

    public static function find(\PDO $pdo, int $id): ?array
    {
        return Db::one($pdo, self::SELECT . ' WHERE g.id = ?', [$id]);
    }

    /**
     * A room's grows in the order they go through it.
     *
     * @return list<array<string, mixed>>
     */
    public static function forRoom(\PDO $pdo, int $roomId, bool $withCancelled = true): array
    {
        $cancelled = $withCancelled ? '' : ' AND g.cancelled_at IS NULL';
        return Db::all($pdo, self::SELECT . " WHERE g.room_id = ?$cancelled ORDER BY t.planned_date, g.id", [$roomId]);
    }

    /** @return list<array<string, mixed>> the grow's cultivars with their share of the canopy */
    public static function cultivars(\PDO $pdo, int $growId): array
    {
        return Db::all($pdo, 'SELECT * FROM grow_cultivars WHERE grow_id = ? ORDER BY sort_order, id', [$growId]);
    }

    /** Has the grow's room reset been ticked off? */
    public static function isFinished(\PDO $pdo, int $growId): bool
    {
        return Db::value($pdo, "SELECT 1 FROM checkpoints WHERE grow_id = ? AND kind = 'reset' AND done_at IS NOT NULL", [$growId]) !== null;
    }

    /**
     * The grow a new one in this room would follow: the one whose room reset
     * comes last. Null when the room has nothing planned.
     */
    public static function lastInRoom(\PDO $pdo, int $roomId): ?array
    {
        return Db::one($pdo, self::SELECT . ' WHERE g.room_id = ? AND g.cancelled_at IS NULL ORDER BY rs.planned_date DESC, g.id DESC LIMIT 1', [$roomId]);
    }

    /** The next grow's number in a room: the 4 of GR2 #4, counting cancelled grows. */
    public static function nextNumber(\PDO $pdo, int $roomId): int
    {
        return (int) Db::value($pdo, 'SELECT COALESCE(MAX(number), 0) + 1 FROM grows WHERE room_id = ?', [$roomId]);
    }

    /**
     * Cancel a grow. Its checkpoints leave the room's schedule, and a grow
     * that was going to follow it keeps its dates, now hanging off whatever
     * this one followed.
     */
    public static function cancel(\PDO $pdo, int $id, string $user): void
    {
        Db::transaction($pdo, static function () use ($pdo, $id, $user): void {
            $grow = self::find($pdo, $id);
            if ($grow === null) {
                throw new UserError("That grow doesn't exist any more.");
            }
            if ($grow['cancelled_at'] !== null) {
                return;
            }
            if ($grow['end_done'] !== null) {
                throw new UserError('That grow is finished, so there is nothing to cancel.');
            }
            $schedule = Schedule::forRoom($pdo, (int) $grow['room_id']);
            $ids = array_map('intval', array_column(Db::all($pdo, 'SELECT id FROM checkpoints WHERE grow_id = ?', [$id]), 'id'));
            $schedule->remove($ids);
            $schedule->save($pdo, Clock::stamp());
            Db::update($pdo, 'grows', $id, ['cancelled_at' => Clock::stamp(), 'updated_at' => Clock::stamp()]);
            Events::log($pdo, 'grow.cancelled', $id, "grow:$id", ['code' => $grow['code']], $user);
        });
    }

    public static function saveNotes(\PDO $pdo, int $id, string $notes, string $user): void
    {
        if (self::find($pdo, $id) === null) {
            throw new UserError("That grow doesn't exist any more.");
        }
        Db::transaction($pdo, static function () use ($pdo, $id, $notes, $user): void {
            Db::update($pdo, 'grows', $id, ['notes' => Input::note($notes, 5000), 'updated_at' => Clock::stamp()]);
            Events::log($pdo, 'grow.notes', $id, "grow:$id", [], $user);
        });
    }

    /** Total plants across the grow's cultivars. */
    public static function plantCount(array $cultivars): int
    {
        return array_sum(array_map(static fn (array $c): int => (int) $c['plants'], $cultivars));
    }
}
