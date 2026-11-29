<?php

declare(strict_types=1);

namespace Pistil;

/**
 * The background loop's work (bin/worker.php runs this once a minute):
 *
 * - send the Home Assistant entities, when something changed (a page marks
 *   them stale) or every 5 minutes, so they come back soon after Home
 *   Assistant restarts
 * - every 10 minutes, save the climate of any lights-on or lights-off
 *   period that has finished
 *
 * Each job catches its own errors, so one failing never stops the other,
 * and a repeated error is only written to the log the first time.
 */
final class Worker
{
    private const SENSOR_EVERY = 300;
    private const CLIMATE_EVERY = 600;

    /** What each job is called in the log. */
    private const NAMES = ['sensors' => 'sending the dashboard entities to Home Assistant', 'climate' => 'working out the daily climate'];

    /** Run whatever is due. Returns what was done, for the log and tests. */
    public static function run(\PDO $pdo, ?HomeAssistant $ha, int $now): array
    {
        $did = [];
        if ($ha === null) {
            return $did; // a dev PC with no Home Assistant
        }

        $pushedAt = (int) Settings::meta($pdo, 'ha_pushed_at', '0');
        $stale = Settings::meta($pdo, 'ha_stale', '0') === '1';
        $newDay = Settings::meta($pdo, 'ha_pushed_day', '') !== Clock::today();
        if ($stale || $newDay || $now - $pushedAt >= self::SENSOR_EVERY) {
            $did['sensors'] = self::guard($pdo, 'sensors', static function () use ($pdo, $ha): array {
                // Cleared first, so a change made while sending is sent next time
                Settings::setMeta($pdo, 'ha_stale', '0');
                $result = HaSensors::push($pdo, $ha, Clock::today());
                if ($result['error'] !== '') {
                    Settings::setMeta($pdo, 'ha_stale', '1');
                    throw new \RuntimeException($result['error']);
                }
                return $result;
            });
            Settings::setMeta($pdo, 'ha_pushed_at', (string) $now);
            Settings::setMeta($pdo, 'ha_pushed_day', Clock::today());
        }

        if ($now - (int) Settings::meta($pdo, 'climate_run_at', '0') >= self::CLIMATE_EVERY) {
            Settings::setMeta($pdo, 'climate_run_at', (string) $now);
            $did['climate'] = self::guard($pdo, 'climate', static function () use ($pdo, $ha, $now): array {
                $result = Climate::run($pdo, $ha, $now);
                if ($result['errors'] !== []) {
                    throw new \RuntimeException(implode(' ', $result['errors']));
                }
                return $result;
            });
        }
        return $did;
    }

    /** Pages call this after a change, so the entities go out on the next pass. */
    public static function markStale(\PDO $pdo): void
    {
        Settings::setMeta($pdo, 'ha_stale', '1');
    }

    /**
     * Run a job, catching anything it throws. The error is kept (Settings
     * shows the last one) and logged once, not every minute.
     */
    private static function guard(\PDO $pdo, string $job, callable $work): array
    {
        try {
            $result = $work();
            if (Settings::meta($pdo, "error_$job", '') !== '') {
                Log::info(ucfirst(self::NAMES[$job]) . ' is working again');
                Settings::setMeta($pdo, "error_$job", '');
            }
            Settings::setMeta($pdo, "ok_$job", Clock::stamp());
            return ['ok' => true] + $result;
        } catch (\Throwable $e) {
            $message = $e->getMessage();
            if (Settings::meta($pdo, "error_$job", '') !== $message) {
                // Once per new problem, not every minute it carries on
                Log::error(ucfirst(self::NAMES[$job]) . ' failed. ' . $message);
                Settings::setMeta($pdo, "error_$job", $message);
            }
            return ['ok' => false, 'error' => $message];
        }
    }
}
