<?php

declare(strict_types=1);

namespace Pistil;

/**
 * The database's tables, and the steps that bring an older database up to
 * date.
 *
 * SQLite's user_version says which step a database has reached. Every start
 * and every page checks it (one quick read) and runs every step still to do,
 * in order, so people never upgrade anything by hand, and someone jumping
 * from 0.1 straight to 0.4 gets every step in between.
 *
 * An upgrade is all or nothing:
 * - first a copy of the database as it was goes in /data/backups
 * - every step runs in one transaction, with foreign keys off so a step can
 *   rebuild a table
 * - before anything is saved, every foreign key and the whole file are
 *   checked. A problem undoes the lot, the database stays as it was, and
 *   the error goes in the log.
 *
 * Rules for changing the schema (AGENTS.md, rule 2):
 * - Never edit a step that has been released. Add a new one at the end of
 *   steps().
 * - A step must keep every grow, photo and climate reading.
 * - Each release saves a database in tests/fixtures/db, and
 *   tests/php/test_upgrades.php upgrades every one of them.
 */
final class Schema
{
    /** The step a fully up to date database is on. Keep it the last key of steps(). */
    public const LATEST = 2;

    /** Copies of the database kept from before upgrades, newest first. */
    public const KEEP_COPIES = 3;

    /**
     * The steps, in order. Step N takes a database from N - 1 to N.
     *
     * @return array<int, callable(\PDO): void>
     */
    public static function steps(): array
    {
        return [
            1 => static fn (\PDO $pdo) => self::step1($pdo),
            2 => static fn (\PDO $pdo) => self::step2($pdo),
        ];
    }

    /**
     * Bring $pdo up to date. Safe to call any number of times, from any
     * number of processes. $steps is for the tests, to try upgrades with
     * steps of their own.
     *
     * @param array<int, callable(\PDO): void>|null $steps
     */
    public static function migrate(\PDO $pdo, ?array $steps = null): void
    {
        $steps ??= self::steps();
        $latest = max(array_keys($steps));
        $version = self::version($pdo);
        if ($version === $latest) {
            return;
        }
        if ($version > $latest) {
            // A backup from a newer PISTIL restored under an older one. Carrying
            // on could damage it, so stop and say why.
            throw new UserError('This database was made by a newer version of PISTIL. Update PISTIL to open it.');
        }

        $started = microtime(true);
        $copy = $version > 0 ? self::safetyCopy($pdo, $version) : null;

        // Foreign keys can only be switched outside a transaction. Off while
        // the steps run, so one can rebuild a table, and every key is checked
        // before anything is saved.
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $from = $version;
        try {
            // The write lock first, then read the version again: another
            // process may have upgraded the database while this one waited
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                $from = self::version($pdo);
                for ($step = $from + 1; $step <= $latest; $step++) {
                    if (!isset($steps[$step])) {
                        throw new \LogicException("Upgrade step $step is missing");
                    }
                    $steps[$step]($pdo);
                    $pdo->exec('PRAGMA user_version = ' . $step);
                }
                self::check($pdo);
                $pdo->exec('COMMIT');
            } catch (\Throwable $e) {
                $pdo->exec('ROLLBACK');
                Log::exception($e, "Upgrading the database from step $from failed, so it was left as it was");
                throw $e;
            }
        } finally {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }

        if ($from < $latest) {
            Log::info($from === 0 ? 'Made a new database' : "Upgraded the database from step $from to $latest", [
                'milliseconds' => (int) round((microtime(true) - $started) * 1000),
                'copy_before' => $copy === null ? '' : basename($copy),
            ]);
        }
    }

    public static function version(\PDO $pdo): int
    {
        return (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    }

    /**
     * Every foreign key points at a row that exists, and the file itself is
     * sound. Throws if not.
     */
    public static function check(\PDO $pdo): void
    {
        $broken = $pdo->query('PRAGMA foreign_key_check')->fetchAll(\PDO::FETCH_ASSOC);
        if ($broken !== []) {
            throw new \RuntimeException(count($broken) . ' rows point at rows that are missing, the first in ' . $broken[0]['table']);
        }
        $result = (string) $pdo->query('PRAGMA quick_check')->fetchColumn();
        if ($result !== 'ok') {
            throw new \RuntimeException("The database's own check found a problem: $result");
        }
    }

    /**
     * A copy of the database as it is, in backups/ beside it, before an
     * upgrade. Keeps the newest few. Returns the copy's path, or null when
     * there's no file to copy or the copy failed (logged, and the upgrade
     * goes ahead: it's all or nothing anyway).
     */
    private static function safetyCopy(\PDO $pdo, int $version): ?string
    {
        $file = '';
        foreach ($pdo->query('PRAGMA database_list')->fetchAll(\PDO::FETCH_ASSOC) as $db) {
            if ($db['name'] === 'main') {
                $file = (string) $db['file'];
            }
        }
        if ($file === '') {
            return null;
        }
        $dir = dirname($file) . '/backups';
        $copy = $dir . '/pistil-step' . $version . '-' . Clock::now()->format('Ymd-His') . '.db';
        try {
            if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new \RuntimeException("Can't make $dir");
            }
            if (!is_file($copy)) {
                $pdo->exec('VACUUM INTO ' . $pdo->quote($copy));
            }
        } catch (\Throwable $e) {
            Log::warning("Couldn't keep a copy of the database before upgrading it", ['error' => $e->getMessage()]);
            return null;
        }
        $copies = glob($dir . '/pistil-step*.db') ?: [];
        usort($copies, static fn (string $a, string $b): int => [filemtime($b), $b] <=> [filemtime($a), $a]);
        foreach (array_slice($copies, self::KEEP_COPIES) as $old) {
            @unlink($old);
        }
        return $copy;
    }

    /** 0.1.0: the first tables. */
    private static function step1(\PDO $pdo): void
    {
        $pdo->exec(<<<'SQL'
            -- Values the app keeps for itself: the form token secret, when the
            -- background loop last did each job, and so on
            CREATE TABLE meta (
                key TEXT PRIMARY KEY,
                value TEXT NOT NULL
            ) STRICT;

            -- The Settings page (Settings::DEFAULTS covers anything not saved)
            CREATE TABLE settings (
                key TEXT PRIMARY KEY,
                value TEXT NOT NULL
            ) STRICT;

            CREATE TABLE rooms (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                canopy_m2 REAL NOT NULL CHECK (canopy_m2 > 0),
                reset_days INTEGER NOT NULL CHECK (reset_days BETWEEN 0 AND 60),
                -- The room's light in Home Assistant, for the climate periods
                light_entity TEXT NOT NULL DEFAULT '',
                -- Without a light entity: lights-on time (HH:MM) and hours on
                lights_on TEXT NOT NULL DEFAULT '06:00',
                vege_hours INTEGER NOT NULL DEFAULT 18 CHECK (vege_hours BETWEEN 0 AND 24),
                flower_hours INTEGER NOT NULL DEFAULT 12 CHECK (flower_hours BETWEEN 0 AND 24),
                sort_order INTEGER NOT NULL DEFAULT 0,
                -- Rooms are retired, never deleted: past grows link to them
                retired_at TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            ) STRICT;

            -- The sensors whose readings make a room's climate
            CREATE TABLE room_sensors (
                id INTEGER PRIMARY KEY,
                room_id INTEGER NOT NULL REFERENCES rooms (id),
                measure TEXT NOT NULL CHECK (measure IN ('temperature', 'humidity', 'vpd', 'co2')),
                entity_id TEXT NOT NULL,
                UNIQUE (room_id, measure, entity_id)
            ) STRICT;

            CREATE TABLE cultivars (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                notes TEXT NOT NULL DEFAULT '',
                rooting_days INTEGER NOT NULL CHECK (rooting_days BETWEEN 0 AND 120),
                vege_days INTEGER NOT NULL CHECK (vege_days BETWEEN 0 AND 180),
                flower_days INTEGER NOT NULL CHECK (flower_days BETWEEN 1 AND 180),
                dry_days INTEGER NOT NULL CHECK (dry_days BETWEEN 0 AND 120),
                plants_per_m2 REAL NOT NULL CHECK (plants_per_m2 > 0 AND plants_per_m2 <= 100),
                fade_days INTEGER NOT NULL DEFAULT 0 CHECK (fade_days BETWEEN 0 AND 60),
                retired_at TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            ) STRICT;

            -- A cultivar's own extra checkpoints, like "Defoliate on flower day 21"
            CREATE TABLE cultivar_extras (
                id INTEGER PRIMARY KEY,
                cultivar_id INTEGER NOT NULL REFERENCES cultivars (id) ON DELETE CASCADE,
                name TEXT NOT NULL,
                anchor TEXT NOT NULL CHECK (anchor IN ('clone', 'transplant', 'flip', 'harvest')),
                offset_days INTEGER NOT NULL CHECK (offset_days BETWEEN -365 AND 365),
                sort_order INTEGER NOT NULL DEFAULT 0
            ) STRICT;

            CREATE TABLE grows (
                id INTEGER PRIMARY KEY,
                room_id INTEGER NOT NULL REFERENCES rooms (id),
                code TEXT NOT NULL,
                -- Which of the room's grows this is (the 4 in GR2 #4)
                number INTEGER NOT NULL DEFAULT 0,
                -- Copies of the room's numbers when the grow was planned
                canopy_m2 REAL NOT NULL,
                reset_days INTEGER NOT NULL,
                vege_days INTEGER NOT NULL,
                notes TEXT NOT NULL DEFAULT '',
                cancelled_at TEXT,
                created_at TEXT NOT NULL,
                created_by TEXT NOT NULL DEFAULT '',
                updated_at TEXT NOT NULL
            ) STRICT;
            CREATE INDEX grows_room ON grows (room_id);

            -- Each cultivar in a grow, with a copy of its numbers at planning
            -- time, so changing the cultivar later never changes this grow
            CREATE TABLE grow_cultivars (
                id INTEGER PRIMARY KEY,
                grow_id INTEGER NOT NULL REFERENCES grows (id),
                cultivar_id INTEGER NOT NULL REFERENCES cultivars (id),
                name TEXT NOT NULL,
                -- Each cultivar in a grow is a batch (src/Batches.php). The ID
                -- follows the format and its date until the batch starts,
                -- unless someone typed it (batch_custom = 1).
                batch_id TEXT NOT NULL,
                batch_custom INTEGER NOT NULL DEFAULT 0 CHECK (batch_custom IN (0, 1)),
                canopy_m2 REAL NOT NULL CHECK (canopy_m2 > 0),
                plants_per_m2 REAL NOT NULL CHECK (plants_per_m2 > 0),
                plants INTEGER NOT NULL CHECK (plants >= 0),
                rooting_days INTEGER NOT NULL,
                flower_days INTEGER NOT NULL,
                dry_days INTEGER NOT NULL,
                fade_days INTEGER NOT NULL,
                sort_order INTEGER NOT NULL DEFAULT 0
            ) STRICT;
            CREATE INDEX grow_cultivars_grow ON grow_cultivars (grow_id);
            CREATE UNIQUE INDEX grow_cultivars_batch ON grow_cultivars (batch_id COLLATE NOCASE);

            -- The dated beats of a grow. See Schedule for how the dates hang
            -- off each other.
            CREATE TABLE checkpoints (
                id INTEGER PRIMARY KEY,
                grow_id INTEGER NOT NULL REFERENCES grows (id),
                grow_cultivar_id INTEGER REFERENCES grow_cultivars (id),
                kind TEXT NOT NULL CHECK (kind IN ('clone', 'transplant', 'flip', 'fade', 'harvest', 'dry', 'reset', 'extra')),
                name TEXT NOT NULL,
                anchor_rule TEXT NOT NULL CHECK (anchor_rule IN ('fixed', 'checkpoint', 'last_harvest')),
                anchor_id INTEGER REFERENCES checkpoints (id),
                offset_days INTEGER NOT NULL DEFAULT 0,
                -- The date it's planned for, or the date it was done once ticked off
                planned_date TEXT NOT NULL,
                -- The date it was first planned for, to see how the plan went
                baseline_date TEXT NOT NULL,
                done_at TEXT,
                done_by TEXT,
                done_note TEXT,
                sort_order INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                CHECK ((anchor_rule = 'checkpoint') = (anchor_id IS NOT NULL))
            ) STRICT;
            CREATE INDEX checkpoints_grow ON checkpoints (grow_id);
            CREATE INDEX checkpoints_anchor ON checkpoints (anchor_id);
            CREATE INDEX checkpoints_open ON checkpoints (planned_date) WHERE done_at IS NULL;

            CREATE TABLE photos (
                id INTEGER PRIMARY KEY,
                grow_id INTEGER NOT NULL REFERENCES grows (id),
                grow_cultivar_id INTEGER REFERENCES grow_cultivars (id),
                -- When the photo was taken (from the photo where it says), with its offset
                taken_at TEXT NOT NULL,
                caption TEXT NOT NULL DEFAULT '',
                -- File names inside the photos folder
                file TEXT NOT NULL,
                thumb TEXT NOT NULL,
                width INTEGER NOT NULL,
                height INTEGER NOT NULL,
                bytes INTEGER NOT NULL,
                uploaded_at TEXT NOT NULL,
                uploaded_by TEXT NOT NULL DEFAULT ''
            ) STRICT;
            CREATE INDEX photos_grow ON photos (grow_id, taken_at);

            -- One row per lights-on or lights-off period in a room
            CREATE TABLE climate_periods (
                id INTEGER PRIMARY KEY,
                room_id INTEGER NOT NULL REFERENCES rooms (id),
                grow_id INTEGER REFERENCES grows (id),
                -- The date the lights came on, so a lights-off period after
                -- midnight still belongs to the day before
                day_date TEXT NOT NULL,
                light TEXT NOT NULL CHECK (light IN ('on', 'off')),
                -- Unix times for sorting and finding, and the same as local
                -- times (with their offset) for reading
                started_ts INTEGER NOT NULL,
                ended_ts INTEGER NOT NULL,
                started_at TEXT NOT NULL,
                ended_at TEXT NOT NULL,
                seconds INTEGER NOT NULL,
                -- How much of the period had readings, from 0 to 1
                coverage REAL NOT NULL,
                temp_avg REAL, temp_min REAL, temp_max REAL,
                rh_avg REAL, rh_min REAL, rh_max REAL,
                vpd_avg REAL, vpd_min REAL, vpd_max REAL,
                co2_avg REAL, co2_min REAL, co2_max REAL,
                computed_at TEXT NOT NULL,
                UNIQUE (room_id, started_ts)
            ) STRICT;
            CREATE INDEX climate_room_day ON climate_periods (room_id, day_date);

            -- Who did what, for each grow's history
            CREATE TABLE events (
                id INTEGER PRIMARY KEY,
                at TEXT NOT NULL,
                user TEXT NOT NULL DEFAULT '',
                action TEXT NOT NULL,
                grow_id INTEGER,
                subject TEXT NOT NULL DEFAULT '',
                details TEXT NOT NULL DEFAULT '{}'
            ) STRICT;
            CREATE INDEX events_grow ON events (grow_id, at);
            SQL);
    }

    /**
     * 0.2.0:
     * - Each cultivar can have an abbreviation (CA for Cultivar A, say), and
     *   the batch ID's default ends with it rather than the whole name. Batch
     *   IDs read it from the cultivar ({abbr} in Batches::format), and a
     *   cultivar with none still gives its name, so no ID changes here.
     * - Each cultivar takes extra clones over the plants a grow needs, 20%
     *   unless set, for any that don't make it. A grow keeps its own copy of
     *   the percentage, and how many clones that makes, rounded up.
     */
    private static function step2(\PDO $pdo): void
    {
        $pdo->exec("ALTER TABLE cultivars ADD COLUMN abbreviation TEXT NOT NULL DEFAULT ''");
        $pdo->exec('ALTER TABLE cultivars ADD COLUMN clone_extra_pct INTEGER NOT NULL DEFAULT 20 CHECK (clone_extra_pct BETWEEN 0 AND 200)');
        $pdo->exec('ALTER TABLE grow_cultivars ADD COLUMN clone_extra_pct INTEGER NOT NULL DEFAULT 20 CHECK (clone_extra_pct BETWEEN 0 AND 200)');
        $pdo->exec('ALTER TABLE grow_cultivars ADD COLUMN clones INTEGER NOT NULL DEFAULT 0 CHECK (clones >= 0)');
        // Grows planned before this get the clones their plants need, plus 20%
        $pdo->exec('UPDATE grow_cultivars SET clones = (plants * (100 + clone_extra_pct) + 99) / 100');
        // A format saved as the old default moves to the new one. One that
        // was changed in Settings stays as it is.
        $pdo->exec("UPDATE settings SET value = '{YY}{MM}{DD}-{abbr}' WHERE key = 'batch_format' AND value = '{YY}{MM}{DD}-{cultivar}'");
    }
}
