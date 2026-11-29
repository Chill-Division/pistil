<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Today's date and the time, in Home Assistant's time zone.
 *
 * Everything asks here rather than calling date() or new DateTime(), so the
 * tests can pin the clock (Clock::freeze) and demo screenshots can be taken
 * on a chosen day (PISTIL_NOW).
 */
final class Clock
{
    private static ?\DateTimeImmutable $frozen = null;

    /** Pin "now" to $when, or go back to the real clock with null. */
    public static function freeze(?string $when): void
    {
        self::$frozen = $when === null ? null : new \DateTimeImmutable($when);
    }

    public static function now(): \DateTimeImmutable
    {
        $zone = new \DateTimeZone(date_default_timezone_get());
        if (self::$frozen !== null) {
            return self::$frozen->setTimezone($zone);
        }
        $env = getenv('PISTIL_NOW');
        if ($env !== false && $env !== '') {
            return (new \DateTimeImmutable($env))->setTimezone($zone);
        }
        return new \DateTimeImmutable('now', $zone);
    }

    /** Today as Y-m-d. */
    public static function today(): string
    {
        return self::now()->format('Y-m-d');
    }

    /** Now as an ISO 8601 time with its offset, the way times are stored. */
    public static function stamp(): string
    {
        return self::now()->format('Y-m-d\TH:i:sP');
    }
}
