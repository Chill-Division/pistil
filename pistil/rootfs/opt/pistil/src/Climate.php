<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Each room's daily climate: for every finished lights-on and lights-off
 * period, the time-weighted average, lowest and highest temperature,
 * humidity, VPD and CO2, from the room's sensors in Home Assistant.
 *
 * The background loop calls run() every ten minutes. Each call carries on
 * from the last period saved, so it does a little at a time and never asks
 * Home Assistant for more than about a day of history at once (kind to a
 * Raspberry Pi). Periods are saved once and never worked out again.
 */
final class Climate
{
    /** The readings, and the column prefix each is saved under. */
    public const COLUMNS = ['temperature' => 'temp', 'humidity' => 'rh', 'vpd' => 'vpd', 'co2' => 'co2'];

    /** How far back a room with no saved periods starts. */
    private const FIRST_LOOK_BACK = 2 * 86400;

    /** History asked for before the first period, to find where it really started. */
    private const LEAD_IN = 36 * 3600;

    /** The most history fetched in one go. */
    private const MAX_SPAN = 26 * 3600;

    /** Periods shorter than this (a light left on by mistake for a moment) aren't saved. */
    private const MIN_PERIOD = 30 * 60;

    /**
     * Save every finished period not saved yet, for every room with sensors.
     *
     * @return array{rooms: int, periods: int, errors: list<string>}
     */
    public static function run(\PDO $pdo, HomeAssistant $ha, int $now): array
    {
        $done = ['rooms' => 0, 'periods' => 0, 'errors' => []];
        foreach (Rooms::all($pdo) as $room) {
            $sensors = Rooms::sensors($pdo, (int) $room['id']);
            if (array_merge(...array_values($sensors)) === []) {
                continue;
            }
            $done['rooms']++;
            try {
                $done['periods'] += self::runRoom($pdo, $ha, $room, $sensors, $now);
            } catch (\Throwable $e) {
                $done['errors'][] = rtrim($e->getMessage(), '.') . ' (' . $room['name'] . ').';
            }
        }
        return $done;
    }

    /**
     * One room: find its finished periods since the last one saved, fetch
     * their history and save the averages. Returns how many were saved.
     *
     * @param array<string, list<string>> $sensors measure => entity ids
     */
    public static function runRoom(\PDO $pdo, HomeAssistant $ha, array $room, array $sensors, int $now): int
    {
        $roomId = (int) $room['id'];
        $last = Db::value($pdo, 'SELECT MAX(ended_ts) FROM climate_periods WHERE room_id = ?', [$roomId]);
        $cursor = $last === null ? $now - self::FIRST_LOOK_BACK : (int) $last;

        $periods = self::periods($pdo, $ha, $room, $cursor - self::LEAD_IN, $now);
        if ($periods === null) {
            throw new \RuntimeException("Couldn't read the light's history from Home Assistant");
        }
        $todo = [];
        foreach ($periods as $p) {
            if ($p['complete'] && $p['start'] >= $cursor && $p['end'] <= $now) {
                if ($todo !== [] && $p['end'] - $todo[0]['start'] > self::MAX_SPAN) {
                    break; // the rest waits for the next run
                }
                $todo[] = $p;
            }
        }
        if ($todo === []) {
            return 0;
        }

        $from = $todo[0]['start'];
        $to = $todo[count($todo) - 1]['end'];
        $entities = array_values(array_unique(array_merge(...array_values($sensors))));
        $history = $ha->history($entities, $from, $to);
        if ($history === null) {
            throw new \RuntimeException("Couldn't read the sensors' history from Home Assistant");
        }
        $series = self::series($ha, $sensors, $history);

        $saved = 0;
        $zone = new \DateTimeZone(date_default_timezone_get());
        $grows = self::growSpans($pdo, $roomId);
        foreach ($todo as $index => $p) {
            if ($p['end'] - $p['start'] < self::MIN_PERIOD) {
                continue;
            }
            $day = self::dayDate($periods, $p, $zone);
            $row = [
                'room_id' => $roomId,
                'grow_id' => self::growFor($grows, $day),
                'day_date' => $day,
                'light' => $p['light'],
                'started_ts' => $p['start'],
                'ended_ts' => $p['end'],
                'started_at' => (new \DateTimeImmutable('@' . $p['start']))->setTimezone($zone)->format('Y-m-d\TH:i:sP'),
                'ended_at' => (new \DateTimeImmutable('@' . $p['end']))->setTimezone($zone)->format('Y-m-d\TH:i:sP'),
                'seconds' => $p['end'] - $p['start'],
                'computed_at' => Clock::stamp(),
            ] + self::summarise($series, $p['start'], $p['end']);
            $columns = implode(', ', array_keys($row));
            $marks = implode(', ', array_fill(0, count($row), '?'));
            $saved += Db::run($pdo, "INSERT OR IGNORE INTO climate_periods ($columns) VALUES ($marks)", array_values($row));
        }
        return $saved;
    }

    /**
     * A room's light periods between two times: from its light entity, or
     * from its typed schedule when it has none. Null if Home Assistant
     * didn't answer.
     *
     * @return list<array{start: int, end: int, light: string, complete: bool}>|null
     */
    public static function periods(\PDO $pdo, HomeAssistant $ha, array $room, int $from, int $to): ?array
    {
        if ($room['light_entity'] !== '') {
            $history = $ha->history([$room['light_entity']], $from, $to);
            return $history === null ? null : LightPeriods::fromStates($history[$room['light_entity']] ?? [], $from, $to);
        }
        $grows = self::growSpans($pdo, (int) $room['id']);
        $hoursFor = static function (string $date) use ($grows, $room): ?int {
            foreach ($grows as $g) {
                if ($date >= $g['start'] && $date < $g['last_harvest']) {
                    return $date < $g['flip'] ? (int) $room['vege_hours'] : (int) $room['flower_hours'];
                }
            }
            return null;
        };
        return LightPeriods::fromSchedule((string) $room['lights_on'], $hoursFor, $from, $to, new \DateTimeZone(date_default_timezone_get()));
    }

    /**
     * One series per reading from the sensors' history, several sensors of a
     * kind averaged, temperatures in °C, and VPD worked out from temperature
     * and humidity when the room has no VPD sensor.
     *
     * @param array<string, list<string>> $sensors
     * @param array<string, list<array{0: int, 1: string}>> $history
     * @return array<string, list<array{0: int, 1: ?float}>>
     */
    public static function series(?HomeAssistant $ha, array $sensors, array $history): array
    {
        $series = [];
        foreach (self::COLUMNS as $measure => $column) {
            $each = [];
            foreach ($sensors[$measure] ?? [] as $entity) {
                $each[] = ClimateMath::steps($history[$entity] ?? [], self::converter($ha, $measure, $entity));
            }
            $series[$measure] = ClimateMath::mean($each);
        }
        if (($sensors['vpd'] ?? []) === []) {
            $series['vpd'] = ClimateMath::vpdSteps($series['temperature'], $series['humidity']);
        }
        return $series;
    }

    /**
     * The saved columns for one period: temp_avg, temp_min ... co2_max, and
     * coverage (the share of the period with a reading, from 0 to 1).
     *
     * @param array<string, list<array{0: int, 1: ?float}>> $series
     * @return array<string, float|null>
     */
    public static function summarise(array $series, int $start, int $end): array
    {
        $row = [];
        $covered = 0;
        foreach (self::COLUMNS as $measure => $column) {
            $s = ClimateMath::summarise($series[$measure] ?? [], $start, $end);
            $digits = $measure === 'vpd' ? 3 : ($measure === 'co2' ? 0 : 2);
            foreach (['avg', 'min', 'max'] as $kind) {
                $row["{$column}_$kind"] = $s[$kind] === null ? null : round($s[$kind], $digits);
            }
            $covered = max($covered, $s['seconds']);
        }
        $row['coverage'] = $end > $start ? round($covered / ($end - $start), 3) : 0.0;
        return $row;
    }

    /**
     * A grow's or room's climate by day: day => ['on' => period, 'off' =>
     * period], newest day first.
     *
     * @return array<string, array{on?: array, off?: array}>
     */
    public static function days(\PDO $pdo, int $roomId, ?string $from = null, ?string $to = null, int $limit = 400): array
    {
        $sql = 'SELECT * FROM climate_periods WHERE room_id = ?';
        $params = [$roomId];
        if ($from !== null) {
            $sql .= ' AND day_date >= ?';
            $params[] = $from;
        }
        if ($to !== null) {
            $sql .= ' AND day_date <= ?';
            $params[] = $to;
        }
        $days = [];
        foreach (Db::all($pdo, $sql . ' ORDER BY day_date DESC, started_ts LIMIT ?', [...$params, $limit * 2]) as $row) {
            $days[$row['day_date']][$row['light']] = $row;
        }
        return $days;
    }

    /** The most recent day with any climate saved for a room, or null. */
    public static function latestDay(\PDO $pdo, int $roomId): ?array
    {
        $days = self::days($pdo, $roomId, null, null, 1);
        if ($days === []) {
            return null;
        }
        $date = array_key_first($days);
        return ['date' => $date] + $days[$date];
    }

    /** "26.5 °C", "62 %", "1.10 kPa", "850 ppm", or null with no reading. */
    public static function format(string $measure, $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = (float) $value;
        switch ($measure) {
            case 'temperature':
                return number_format($value, 1) . ' °C';
            case 'humidity':
                return number_format($value, 0) . ' %';
            case 'vpd':
                return number_format($value, 2) . ' kPa';
            default:
                return number_format($value, 0, '.', '') . ' ppm';
        }
    }

    /** The grows in a room, as date spans: start, flip, last harvest, reset. */
    private static function growSpans(\PDO $pdo, int $roomId): array
    {
        $spans = [];
        foreach (Grows::forRoom($pdo, $roomId, false) as $grow) {
            $dates = Db::one($pdo, "SELECT
                    MAX(CASE WHEN kind = 'flip' THEN planned_date END) AS flip,
                    MAX(CASE WHEN kind = 'harvest' THEN planned_date END) AS last_harvest
                FROM checkpoints WHERE grow_id = ?", [$grow['id']]);
            if ($grow['start_date'] !== null && $dates['flip'] !== null) {
                $spans[] = [
                    'id' => (int) $grow['id'],
                    'start' => $grow['start_date'],
                    'flip' => $dates['flip'],
                    'last_harvest' => $dates['last_harvest'] ?? $dates['flip'],
                    'end' => $grow['end_date'] ?? $dates['last_harvest'],
                ];
            }
        }
        return $spans;
    }

    /** The grow that was in the room on $date, if any. */
    private static function growFor(array $spans, string $date): ?int
    {
        foreach ($spans as $span) {
            if ($date >= $span['start'] && $date <= $span['end']) {
                return $span['id'];
            }
        }
        return null;
    }

    /**
     * The day a period belongs to: the date its lights came on. A lights-off
     * period belongs to the lights-on period before it, so a night that runs
     * past midnight stays with the day before.
     *
     * @param list<array{start: int, end: int, light: string, complete: bool}> $periods
     */
    private static function dayDate(array $periods, array $period, \DateTimeZone $zone): string
    {
        $start = $period['start'];
        if ($period['light'] === 'off') {
            foreach ($periods as $p) {
                if ($p['light'] === 'on' && $p['end'] === $period['start']) {
                    $start = $p['start'];
                    break;
                }
            }
        }
        return (new \DateTimeImmutable('@' . $start))->setTimezone($zone)->format('Y-m-d');
    }

    /**
     * Turns an entity's readings into the units PISTIL keeps: °C, kPa.
     * Null when they're already right.
     */
    private static function converter(?HomeAssistant $ha, string $measure, string $entity): ?callable
    {
        if ($ha === null || ($measure !== 'temperature' && $measure !== 'vpd')) {
            return null;
        }
        static $units = [];
        if (!array_key_exists($entity, $units)) {
            $state = $ha->state($entity);
            $units[$entity] = (string) ($state['attributes']['unit_of_measurement'] ?? '');
        }
        switch ($units[$entity]) {
            case '°F':
                return [ClimateMath::class, 'fahrenheitToCelsius'];
            case 'hPa':
            case 'mbar':
                return static fn (float $v): float => $v / 10;
            case 'Pa':
                return static fn (float $v): float => $v / 1000;
            default:
                return null;
        }
    }
}
