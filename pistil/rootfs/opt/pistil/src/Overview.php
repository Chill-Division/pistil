<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Each room at a glance: the grow in it now (or next), where that's up to,
 * its cultivars, its next checkpoint and its latest climate. The Today and
 * Rooms pages and the Home Assistant entities all use this.
 */
final class Overview
{
    /**
     * @return list<array{room: array, grow: ?array, stage: ?array, cultivars: list<array>, next: ?array,
     *     harvests: list<array>, after: list<array>, climate: ?array}>
     */
    public static function rooms(\PDO $pdo, string $today, bool $withRetired = false): array
    {
        $out = [];
        foreach (Rooms::all($pdo, $withRetired) as $room) {
            $out[] = self::room($pdo, $room, $today);
        }
        return $out;
    }

    public static function room(\PDO $pdo, array $room, string $today): array
    {
        $grows = Grows::forRoom($pdo, (int) $room['id'], false);
        // The grow in the room now is the latest one transplanted that isn't
        // finished. Someone may forget to tick off a room reset, and the
        // next grow going in still makes it the one in the room. With none
        // transplanted, it's the first one still to come.
        $open = array_values(array_filter($grows, static fn (array $g): bool => $g['end_done'] === null));
        $current = null;
        foreach ($open as $grow) {
            if ($grow['start_done'] !== null) {
                $current = $grow;
            }
        }
        $current ??= $open[0] ?? null;
        $after = [];
        $seen = false;
        foreach ($open as $grow) {
            if ($seen) {
                $after[] = $grow;
            }
            $seen = $seen || $grow === $current;
        }

        $view = ['room' => $room, 'grow' => $current, 'stage' => null, 'cultivars' => [], 'next' => null,
            'harvests' => [], 'after' => $after, 'climate' => Climate::latestDay($pdo, (int) $room['id'])];
        if ($current !== null) {
            $checkpoints = Checkpoints::forGrow($pdo, (int) $current['id']);
            $view['stage'] = Stage::of($current, $checkpoints, $today);
            $view['cultivars'] = Grows::cultivars($pdo, (int) $current['id']);
            foreach ($checkpoints as $c) {
                if ($c['done_at'] === null && $view['next'] === null) {
                    $view['next'] = $c;
                }
                if ($c['kind'] === 'harvest') {
                    $view['harvests'][] = $c;
                }
            }
        }
        return $view;
    }
}
