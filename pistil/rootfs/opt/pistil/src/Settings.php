<?php

declare(strict_types=1);

namespace Pistil;

/**
 * The Settings page's values. Anything never saved reads as its default, so
 * a new setting needs no database step.
 */
final class Settings
{
    /** Every setting and its default. Values are kept as text. */
    public const DEFAULTS = [
        // What a new cultivar starts with
        'rooting_days' => '14',
        'vege_days' => '10',
        'flower_days' => '63',
        'dry_days' => '10',
        'plants_per_m2' => '9',
        // Clones taken over the plants a grow needs, for any that don't make it
        'clone_extra_pct' => '20',
        'fade_days' => '0',
        'defoliate_day' => '21',
        // What a new room starts with
        'reset_days' => '2',
        // The fade checkpoint is "Start Athena Fade" unless a facility uses
        // something else
        'fade_label' => 'Athena Fade',
        // Batch IDs (src/Batches.php): the format, and which day's date it uses
        'batch_format' => '{YY}{MM}{DD}-{abbr}',
        'batch_date' => 'clone',
    ];

    public static function get(\PDO $pdo, string $key): string
    {
        if (!array_key_exists($key, self::DEFAULTS)) {
            throw new \InvalidArgumentException("No setting called $key");
        }
        $value = Db::value($pdo, 'SELECT value FROM settings WHERE key = ?', [$key]);
        return $value === null ? self::DEFAULTS[$key] : (string) $value;
    }

    public static function int(\PDO $pdo, string $key): int
    {
        return (int) self::get($pdo, $key);
    }

    /** @return array<string, string> every setting, saved or default */
    public static function all(\PDO $pdo): array
    {
        $values = self::DEFAULTS;
        foreach (Db::all($pdo, 'SELECT key, value FROM settings') as $row) {
            if (array_key_exists($row['key'], $values)) {
                $values[$row['key']] = (string) $row['value'];
            }
        }
        return $values;
    }

    public static function set(\PDO $pdo, string $key, string $value): void
    {
        if (!array_key_exists($key, self::DEFAULTS)) {
            throw new \InvalidArgumentException("No setting called $key");
        }
        Db::run($pdo, 'INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT (key) DO UPDATE SET value = excluded.value', [$key, $value]);
    }

    /** A value the app keeps for itself (the meta table), or $default. */
    public static function meta(\PDO $pdo, string $key, ?string $default = null): ?string
    {
        $value = Db::value($pdo, 'SELECT value FROM meta WHERE key = ?', [$key]);
        return $value === null ? $default : (string) $value;
    }

    public static function setMeta(\PDO $pdo, string $key, string $value): void
    {
        Db::run($pdo, 'INSERT INTO meta (key, value) VALUES (?, ?) ON CONFLICT (key) DO UPDATE SET value = excluded.value', [$key, $value]);
    }
}
