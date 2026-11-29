<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Calendar dates (Y-m-d strings) and the ways PISTIL writes them.
 *
 * Checkpoints are whole days, so the maths here works on dates, not times.
 * It's done in UTC, where every day is 24 hours long. Daylight saving can't
 * make a day go missing or count twice.
 */
final class Dates
{
    /** Is $value a real date written as Y-m-d? */
    public static function isDate(string $value): bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** $date moved by $days (negative goes back). */
    public static function addDays(string $date, int $days): string
    {
        return self::parse($date)->modify(sprintf('%+d days', $days))->format('Y-m-d');
    }

    /** Days from $from to $to: positive when $to is later. */
    public static function diff(string $from, string $to): int
    {
        return intdiv(self::parse($to)->getTimestamp() - self::parse($from)->getTimestamp(), 86400);
    }

    /** "Mon 30 Nov", for lists. */
    public static function short(string $date): string
    {
        return self::parse($date)->format('D j M');
    }

    /** "30 Nov 2026", the brand's date style for tables. */
    public static function long(string $date): string
    {
        return self::parse($date)->format('j M Y');
    }

    /** "Monday 30 November", for page headings. */
    public static function full(string $date): string
    {
        return self::parse($date)->format('l j F');
    }

    /** "Mon 30 Nov", with the year added when it isn't $today's year. */
    public static function shortWithYear(string $date, string $today): string
    {
        $text = self::short($date);
        return substr($date, 0, 4) === substr($today, 0, 4) ? $text : $text . ' ' . substr($date, 0, 4);
    }

    /**
     * When something is due, said from $today: "Today", "Tomorrow",
     * "In 3 days", "Yesterday" or "3 days ago".
     */
    public static function relative(string $date, string $today): string
    {
        $days = self::diff($today, $date);
        if ($days === 0) {
            return 'Today';
        }
        if ($days === 1) {
            return 'Tomorrow';
        }
        if ($days === -1) {
            return 'Yesterday';
        }
        return $days > 0 ? "In $days days" : abs($days) . ' days ago';
    }

    /**
     * When a checkpoint not yet ticked off is due, said from $today:
     * "Today", "Tomorrow", "In 3 days", or "Overdue 2 days" once it's past.
     */
    public static function due(string $date, string $today): string
    {
        $days = self::diff($today, $date);
        return $days < 0 ? 'Overdue ' . self::days(-$days) : self::relative($date, $today);
    }

    /** "1 day" or "3 days". */
    public static function days(int $count): string
    {
        return $count === 1 || $count === -1 ? "$count day" : "$count days";
    }

    private static function parse(string $date): \DateTimeImmutable
    {
        if (!self::isDate($date)) {
            throw new \InvalidArgumentException("Not a date: $date");
        }
        return new \DateTimeImmutable($date . ' 00:00:00', new \DateTimeZone('UTC'));
    }
}
