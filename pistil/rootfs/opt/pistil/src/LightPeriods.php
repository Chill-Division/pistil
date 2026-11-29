<?php

declare(strict_types=1);

namespace Pistil;

/**
 * When a room's lights were on and off: from its light entity's history in
 * Home Assistant, or from a typed lights-on time and hours.
 *
 * A period is complete when both its start and its end are real switches of
 * the light, inside the window looked at. Only complete periods get a
 * climate average, so a period cut off by the edge of the window waits for
 * the next run.
 */
final class LightPeriods
{
    /** Lights flicked on or off for less than this are folded into the period around them. */
    public const MIN_SECONDS = 900;

    /**
     * Periods from a light's history.
     *
     * @param list<array{0: int, 1: string}> $states [unix time, state], 'on' and 'off' count, anything else
     *     (unavailable, unknown) means the light carried on as it was
     * @return list<array{start: int, end: int, light: string, complete: bool}>
     */
    public static function fromStates(array $states, int $from, int $to, int $minSeconds = self::MIN_SECONDS): array
    {
        usort($states, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        // Runs of on and off, each starting where the light switched
        $runs = [];
        foreach ($states as [$time, $state]) {
            $state = strtolower((string) $state);
            if ($state !== 'on' && $state !== 'off') {
                continue;
            }
            $time = max((int) $time, $from);
            if ($time >= $to) {
                break;
            }
            $last = count($runs) - 1;
            if ($last >= 0 && $runs[$last]['light'] === $state) {
                continue;
            }
            if ($last >= 0 && $runs[$last]['start'] === $time) {
                // Two states at the same moment: the later one stands
                array_pop($runs);
                $last--;
                if ($last >= 0 && $runs[$last]['light'] === $state) {
                    continue;
                }
            }
            $runs[] = ['start' => $time, 'light' => $state, 'real' => $time > $from];
        }

        // Fold short blips (someone flicking the lights on at night) into
        // the period around them, one at a time, until none are left
        do {
            $folded = false;
            $count = count($runs);
            for ($i = 1; $i < $count - 1; $i++) {
                $length = $runs[$i + 1]['start'] - $runs[$i]['start'];
                if ($length < $minSeconds) {
                    // Drop the blip and the switch back, so the periods either side join up
                    array_splice($runs, $i, 2);
                    $folded = true;
                    break;
                }
            }
        } while ($folded && count($runs) > 2);

        $periods = [];
        $count = count($runs);
        for ($i = 0; $i < $count; $i++) {
            $end = $i + 1 < $count ? $runs[$i + 1]['start'] : $to;
            $periods[] = [
                'start' => $runs[$i]['start'],
                'end' => $end,
                'light' => $runs[$i]['light'],
                'complete' => $runs[$i]['real'] && $i + 1 < $count,
            ];
        }
        return $periods;
    }

    /**
     * Periods from a typed schedule: lights on at $onTime (HH:MM, local) for
     * however many hours $hoursFor gives for that day (18 in vege, 12 in
     * flower), or no lights that day when it gives null.
     *
     * @param callable(string): ?int $hoursFor hours on for a Y-m-d date
     * @return list<array{start: int, end: int, light: string, complete: bool}>
     */
    public static function fromSchedule(string $onTime, callable $hoursFor, int $from, int $to, \DateTimeZone $zone): array
    {
        [$hour, $minute] = array_map('intval', explode(':', $onTime));
        $day = (new \DateTimeImmutable('@' . $from))->setTimezone($zone)->modify('-1 day')->setTime(0, 0);
        $last = (new \DateTimeImmutable('@' . $to))->setTimezone($zone)->setTime(0, 0);

        $switches = [];
        while ($day <= $last) {
            $hours = $hoursFor($day->format('Y-m-d'));
            if ($hours !== null && $hours > 0) {
                $on = $day->setTime($hour, $minute);
                $switches[] = [$on->getTimestamp(), 'on'];
                if ($hours < 24) {
                    // Wall-clock hours, like a timer on the wall: a 12-hour
                    // day across a daylight saving change still ends at the
                    // same clock time
                    $switches[] = [$day->setTime($hour + $hours, $minute)->getTimestamp(), 'off'];
                }
            } else {
                $switches[] = [$day->setTime($hour, $minute)->getTimestamp(), 'off'];
            }
            $day = $day->modify('+1 day');
        }
        // A switch at the very start of the window is as real as any other
        $periods = self::fromStates($switches, $from - 1, $to, 0);
        return array_values(array_filter(array_map(static function (array $p) use ($from): array {
            $p['start'] = max($p['start'], $from);
            return $p;
        }, $periods), static fn (array $p): bool => $p['end'] > $p['start']));
    }
}
