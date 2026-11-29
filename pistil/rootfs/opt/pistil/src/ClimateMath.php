<?php

declare(strict_types=1);

namespace Pistil;

/**
 * The sums behind a room's daily climate: turning sensor history into
 * steps, averaging several sensors, VPD, and time-weighted averages.
 *
 * A sensor's history is a list of steps, [unix time, value], each value
 * holding until the next step. A null value means the sensor had no reading
 * (unavailable, unknown or not a number), and that time is left out of the
 * averages rather than counted as zero.
 */
final class ClimateMath
{
    /**
     * Air VPD in kPa from temperature (°C) and relative humidity (%), using
     * the Tetens formula for the saturation vapour pressure.
     */
    public static function vpd(float $tempC, float $rh): float
    {
        $saturation = 0.6108 * exp(17.27 * $tempC / ($tempC + 237.3));
        return $saturation * (1 - max(0.0, min(100.0, $rh)) / 100);
    }

    public static function fahrenheitToCelsius(float $f): float
    {
        return ($f - 32) * 5 / 9;
    }

    /**
     * Steps from Home Assistant history, as [unix time, state] pairs. States
     * that aren't numbers become null. $convert changes each number (°F to °C).
     *
     * @param list<array{0: int, 1: string}> $history
     * @return list<array{0: int, 1: ?float}>
     */
    public static function steps(array $history, ?callable $convert = null): array
    {
        $steps = [];
        foreach ($history as [$time, $state]) {
            $value = is_numeric($state) ? (float) $state : null;
            if ($value !== null && (is_nan($value) || is_infinite($value))) {
                $value = null;
            }
            if ($value !== null && $convert !== null) {
                $value = $convert($value);
            }
            $steps[] = [(int) $time, $value];
        }
        usort($steps, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        return $steps;
    }

    /**
     * Several sensors of one kind as one series: at each moment, the mean of
     * the sensors that have a reading (null when none has).
     *
     * @param list<list<array{0: int, 1: ?float}>> $series
     * @return list<array{0: int, 1: ?float}>
     */
    public static function mean(array $series): array
    {
        $series = array_values(array_filter($series, static fn (array $s): bool => $s !== []));
        if ($series === []) {
            return [];
        }
        if (count($series) === 1) {
            return $series[0];
        }
        return self::combine($series, static function (array $values): ?float {
            $known = array_filter($values, static fn (?float $v): bool => $v !== null);
            return $known === [] ? null : array_sum($known) / count($known);
        });
    }

    /**
     * VPD worked out at every moment the temperature or humidity changes.
     *
     * @param list<array{0: int, 1: ?float}> $temperature
     * @param list<array{0: int, 1: ?float}> $humidity
     * @return list<array{0: int, 1: ?float}>
     */
    public static function vpdSteps(array $temperature, array $humidity): array
    {
        if ($temperature === [] || $humidity === []) {
            return [];
        }
        return self::combine([$temperature, $humidity], static function (array $values): ?float {
            [$t, $rh] = $values;
            return $t === null || $rh === null ? null : self::vpd($t, $rh);
        });
    }

    /**
     * The time-weighted average, lowest and highest value of a series from
     * $start to $end, and how many seconds of that had a reading.
     *
     * @param list<array{0: int, 1: ?float}> $steps
     * @return array{avg: ?float, min: ?float, max: ?float, seconds: int}
     */
    public static function summarise(array $steps, int $start, int $end): array
    {
        $sum = 0.0;
        $covered = 0;
        $min = null;
        $max = null;
        $count = count($steps);
        for ($i = 0; $i < $count; $i++) {
            [$time, $value] = $steps[$i];
            $next = $i + 1 < $count ? $steps[$i + 1][0] : $end;
            $from = max($time, $start);
            $to = min($next, $end);
            if ($value === null || $to <= $from) {
                continue;
            }
            $seconds = $to - $from;
            $sum += $value * $seconds;
            $covered += $seconds;
            $min = $min === null ? $value : min($min, $value);
            $max = $max === null ? $value : max($max, $value);
        }
        return ['avg' => $covered > 0 ? $sum / $covered : null, 'min' => $min, 'max' => $max, 'seconds' => $covered];
    }

    /**
     * Walk several series together: at every moment any of them changes,
     * $fn gets each one's value at that moment (null before its first step)
     * and gives the combined value.
     *
     * @param list<list<array{0: int, 1: ?float}>> $series
     * @param callable(list<?float>): ?float $fn
     * @return list<array{0: int, 1: ?float}>
     */
    private static function combine(array $series, callable $fn): array
    {
        $times = [];
        foreach ($series as $s) {
            foreach ($s as [$time]) {
                $times[$time] = true;
            }
        }
        $times = array_keys($times);
        sort($times);
        $positions = array_fill(0, count($series), -1);
        $out = [];
        foreach ($times as $time) {
            $values = [];
            foreach ($series as $index => $s) {
                while ($positions[$index] + 1 < count($s) && $s[$positions[$index] + 1][0] <= $time) {
                    $positions[$index]++;
                }
                $values[] = $positions[$index] >= 0 ? $s[$positions[$index]][1] : null;
            }
            $out[] = [$time, $fn($values)];
        }
        return $out;
    }
}
