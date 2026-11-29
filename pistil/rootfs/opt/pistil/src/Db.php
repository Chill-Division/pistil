<?php

declare(strict_types=1);

namespace Pistil;

/**
 * The SQLite database: opening it, and small helpers for the queries every
 * part of PISTIL makes.
 *
 * Always pass values as parameters (the ? in the SQL), never pasted into the
 * SQL text.
 */
final class Db
{
    /** @var \WeakMap<\PDO, int>|null how deep each connection is in transaction() */
    private static ?\WeakMap $depth = null;

    /**
     * Open the database at $path, creating it or bringing it up to date
     * first if it needs it (Schema::migrate).
     */
    public static function open(string $path): \PDO
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException("Can't make the folder for the database: $dir");
        }
        $pdo = new \PDO('sqlite:' . $path, null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        // Wait up to 10 seconds for the background loop (or another page) to
        // finish writing, rather than failing straight away
        $pdo->exec('PRAGMA busy_timeout = 10000');
        $pdo->exec('PRAGMA foreign_keys = ON');
        // Write-ahead logging lets pages read while the background loop
        // writes. NORMAL is safe with it and much kinder to SD cards.
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA synchronous = NORMAL');
        Schema::migrate($pdo);
        return $pdo;
    }

    /** @return list<array<string, mixed>> */
    public static function all(\PDO $pdo, string $sql, array $params = []): array
    {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null the first row, or null when there's none */
    public static function one(\PDO $pdo, string $sql, array $params = []): ?array
    {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        $stmt->closeCursor();
        return $row === false ? null : $row;
    }

    /** @return mixed the first column of the first row, or null when there's none */
    public static function value(\PDO $pdo, string $sql, array $params = [])
    {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        $stmt->closeCursor();
        return $value === false ? null : $value;
    }

    /** Run a statement and say how many rows it changed. */
    public static function run(\PDO $pdo, string $sql, array $params = []): int
    {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /**
     * Insert $row (column => value) into $table and return its new id. The
     * table and column names come from PISTIL's own code, never from a form.
     */
    public static function insert(\PDO $pdo, string $table, array $row): int
    {
        self::checkNames($table, array_keys($row));
        $columns = implode(', ', array_keys($row));
        $marks = implode(', ', array_fill(0, count($row), '?'));
        self::run($pdo, "INSERT INTO $table ($columns) VALUES ($marks)", array_values($row));
        return (int) $pdo->lastInsertId();
    }

    /** Update the row with $id in $table with $row (column => value). */
    public static function update(\PDO $pdo, string $table, int $id, array $row): void
    {
        if ($row === []) {
            return;
        }
        self::checkNames($table, array_keys($row));
        $sets = implode(', ', array_map(static fn (string $c): string => "$c = ?", array_keys($row)));
        self::run($pdo, "UPDATE $table SET $sets WHERE id = ?", [...array_values($row), $id]);
    }

    /**
     * Run $work inside a transaction: everything it writes is saved, or none
     * of it is. BEGIN IMMEDIATE takes the write lock at the start, so two
     * saves never trip over each other half way. Calls inside another
     * transaction() just join it.
     *
     * @template T
     * @param callable(\PDO): T $work
     * @return T
     */
    public static function transaction(\PDO $pdo, callable $work)
    {
        self::$depth ??= new \WeakMap();
        $level = self::$depth[$pdo] ?? 0;
        if ($level > 0) {
            self::$depth[$pdo] = $level + 1;
            try {
                return $work($pdo);
            } finally {
                self::$depth[$pdo] = $level;
            }
        }

        $pdo->exec('BEGIN IMMEDIATE');
        self::$depth[$pdo] = 1;
        try {
            $result = $work($pdo);
            $pdo->exec('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            try {
                $pdo->exec('ROLLBACK');
            } catch (\Throwable $ignored) {
                // SQLite rolls some failures back by itself. The first error
                // is the one worth reporting.
            }
            throw $e;
        } finally {
            self::$depth[$pdo] = 0;
        }
    }

    /** @param list<string> $columns */
    private static function checkNames(string $table, array $columns): void
    {
        foreach ([$table, ...$columns] as $name) {
            if (!preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
                throw new \InvalidArgumentException("Not a table or column name: $name");
            }
        }
    }
}
