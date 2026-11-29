<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Where a grow is up to: planned, clones rooting, vege, flower, room reset,
 * finished or cancelled.
 *
 * It goes by what's been ticked off, not by the calendar. A flip that's due
 * but not ticked off leaves the grow in vege, with the flip overdue on the
 * Today page. Days count from the day a stage started, which is day 0 (see
 * docs/spec.md, "Counting days").
 */
final class Stage
{
    /**
     * @param array<string, mixed> $grow the grow (cancelled_at is used)
     * @param list<array<string, mixed>> $checkpoints the grow's checkpoints (kind, planned_date, done_at)
     * @return array{key: string, label: string, short: string, day: ?int, of: ?int, progress: ?float}
     */
    public static function of(array $grow, array $checkpoints, string $today): array
    {
        if (!empty($grow['cancelled_at'])) {
            return self::result('cancelled', 'Cancelled', 'Cancelled');
        }

        $byKind = [];
        foreach ($checkpoints as $c) {
            $byKind[$c['kind']][] = $c;
        }
        $first = static fn (string $kind): ?array => $byKind[$kind][0] ?? null;
        $done = static fn (?array $c): bool => $c !== null && !empty($c['done_at']);
        $transplant = $first('transplant');
        $flip = $first('flip');
        $reset = $first('reset');
        $harvests = $byKind['harvest'] ?? [];

        if ($done($reset)) {
            return self::result('finished', 'Finished ' . Dates::shortWithYear($reset['planned_date'], $today), 'Finished');
        }

        if ($harvests !== [] && count(array_filter($harvests, $done)) === count($harvests)) {
            $ready = $reset ? ', ready ' . Dates::shortWithYear($reset['planned_date'], $today) : '';
            return self::result('resetting', 'Room reset' . $ready, 'Room reset');
        }

        if ($done($flip)) {
            $day = Dates::diff($flip['planned_date'], $today);
            $of = null;
            foreach ($harvests as $harvest) {
                $of = max($of ?? 0, Dates::diff($flip['planned_date'], $harvest['planned_date']));
            }
            return self::result('flower', "Flower day $day" . ($of !== null ? " of $of" : ''), "Flower day $day", $day, $of);
        }

        if ($done($transplant)) {
            $day = Dates::diff($transplant['planned_date'], $today);
            $of = $flip ? Dates::diff($transplant['planned_date'], $flip['planned_date']) : null;
            return self::result('vege', "Vege day $day" . ($of !== null ? " of $of" : ''), "Vege day $day", $day, $of);
        }

        $into = $transplant ? ', into the room ' . Dates::shortWithYear($transplant['planned_date'], $today) : '';
        foreach ($byKind['clone'] ?? [] as $clone) {
            if ($done($clone)) {
                return self::result('rooting', 'Clones rooting' . $into, 'Clones rooting');
            }
        }
        return self::result('planned', 'Planned' . $into, 'Planned');
    }

    /**
     * Which day of the grow $date was, for photos and climate: "Flower day
     * 23", "Vege day 4", "Clones day 9" (from the first clones taken), or
     * "After harvest". Null before any clones. Planned dates count, so a
     * photo taken on the flip day says flower day 0 even before it's ticked.
     *
     * @param list<array<string, mixed>> $checkpoints the grow's checkpoints
     */
    public static function dayOf(array $checkpoints, string $date): ?string
    {
        $dates = [];
        foreach ($checkpoints as $c) {
            $dates[$c['kind']][] = $c['planned_date'];
        }
        $flip = $dates['flip'][0] ?? null;
        $transplant = $dates['transplant'][0] ?? null;
        $lastHarvest = isset($dates['harvest']) ? max($dates['harvest']) : null;
        $firstClone = isset($dates['clone']) ? min($dates['clone']) : null;

        if ($lastHarvest !== null && $date > $lastHarvest) {
            return 'After harvest';
        }
        if ($flip !== null && $date >= $flip) {
            return 'Flower day ' . Dates::diff($flip, $date);
        }
        if ($transplant !== null && $date >= $transplant) {
            return 'Vege day ' . Dates::diff($transplant, $date);
        }
        if ($firstClone !== null && $date >= $firstClone) {
            return 'Clones day ' . Dates::diff($firstClone, $date);
        }
        return null;
    }

    private static function result(string $key, string $label, string $short, ?int $day = null, ?int $of = null): array
    {
        $progress = null;
        if ($day !== null && $of !== null) {
            $progress = $of <= 0 ? 1.0 : max(0.0, min(1.0, $day / $of));
        }
        return ['key' => $key, 'label' => $label, 'short' => $short, 'day' => $day, 'of' => $of, 'progress' => $progress];
    }
}
