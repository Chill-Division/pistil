<?php

/**
 * Databases as data, for the upgrade tests: saving one as SQL text (the
 * fixtures in tests/fixtures/db), loading one back, and the shape of a
 * schema (tables, columns, indexes, foreign keys) to compare an upgraded
 * database with a new one.
 */

declare(strict_types=1);

/** The whole database as SQL text that makes it again, user_version and all. */
function dumpDatabase(PDO $pdo): string
{
    $out = [
        '-- A PISTIL database, saved by tests/make_fixture.php. Load it with',
        '-- loadDatabase() in tests/lib/database.php. Never edit a released one.',
        'PRAGMA foreign_keys = OFF;',
        'BEGIN;',
    ];
    $objects = $pdo->query("SELECT type, name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%'
        ORDER BY CASE type WHEN 'table' THEN 0 ELSE 1 END, rowid")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($objects as $object) {
        if ($object['type'] !== 'table') {
            continue;
        }
        $out[] = $object['sql'] . ';';
        foreach ($pdo->query('SELECT * FROM "' . $object['name'] . '" ORDER BY rowid')->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $values = array_map(static function ($value) use ($pdo): string {
                if ($value === null) {
                    return 'NULL';
                }
                if (is_int($value) || is_float($value)) {
                    return var_export($value, true);
                }
                return $pdo->quote((string) $value);
            }, array_values($row));
            $out[] = 'INSERT INTO "' . $object['name'] . '" ("' . implode('", "', array_keys($row)) . '") VALUES (' . implode(', ', $values) . ');';
        }
    }
    foreach ($objects as $object) {
        if ($object['type'] !== 'table') {
            $out[] = $object['sql'] . ';';
        }
    }
    $out[] = 'PRAGMA user_version = ' . (int) $pdo->query('PRAGMA user_version')->fetchColumn() . ';';
    $out[] = 'COMMIT;';
    return implode("\n", $out) . "\n";
}

/** Make a database file from SQL text, as it was saved, without upgrading it. */
function loadDatabase(string $sql, string $path): void
{
    @unlink($path);
    $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec($sql);
    $pdo = null;
}

/** Rows in each table. */
function rowCounts(PDO $pdo): array
{
    $counts = [];
    foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $counts[$table] = (int) $pdo->query('SELECT COUNT(*) FROM "' . $table . '"')->fetchColumn();
    }
    return $counts;
}

/**
 * What a schema is, whatever order its columns were added in: each table's
 * columns (type, not null, default, key), whether it's STRICT, its indexes
 * (columns, collation, unique, partial) and foreign keys.
 */
function schemaShape(PDO $pdo): array
{
    $shape = [];
    $strict = [];
    foreach ($pdo->query('PRAGMA table_list')->fetchAll(PDO::FETCH_ASSOC) as $t) {
        $strict[$t['name']] = (int) $t['strict'];
    }
    foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $columns = [];
        foreach ($pdo->query("PRAGMA table_xinfo(\"$table\")")->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $columns[$c['name']] = [strtoupper((string) $c['type']), (int) $c['notnull'], $c['dflt_value'], (int) $c['pk']];
        }
        ksort($columns);
        $indexes = [];
        foreach ($pdo->query("PRAGMA index_list(\"$table\")")->fetchAll(PDO::FETCH_ASSOC) as $i) {
            $parts = [];
            foreach ($pdo->query('PRAGMA index_xinfo("' . $i['name'] . '")')->fetchAll(PDO::FETCH_ASSOC) as $col) {
                if ((int) $col['key'] === 1) {
                    $parts[] = ($col['name'] ?? 'expression') . ' ' . $col['coll'];
                }
            }
            // Indexes SQLite makes itself are named by position, so key them by what they hold
            $key = $i['origin'] === 'c' ? $i['name'] : $i['origin'] . ':' . implode(',', $parts);
            $indexes[$key] = ['unique' => (int) $i['unique'], 'partial' => (int) $i['partial'], 'columns' => $parts];
        }
        ksort($indexes);
        $keys = [];
        foreach ($pdo->query("PRAGMA foreign_key_list(\"$table\")")->fetchAll(PDO::FETCH_ASSOC) as $fk) {
            $keys[] = $fk['from'] . ' -> ' . $fk['table'] . '.' . $fk['to'] . ' on delete ' . $fk['on_delete'];
        }
        sort($keys);
        $shape[$table] = ['strict' => $strict[$table] ?? 0, 'columns' => $columns, 'indexes' => $indexes, 'foreign_keys' => $keys];
    }
    return $shape;
}

/** What differs between two schema shapes, as readable lines (empty when they match). */
function shapeDifferences(array $expected, array $actual): array
{
    $lines = [];
    foreach (array_unique(array_merge(array_keys($expected), array_keys($actual))) as $table) {
        if (!isset($actual[$table])) {
            $lines[] = "table $table is missing";
            continue;
        }
        if (!isset($expected[$table])) {
            $lines[] = "table $table is extra";
            continue;
        }
        foreach (['strict', 'columns', 'indexes', 'foreign_keys'] as $part) {
            if ($expected[$table][$part] !== $actual[$table][$part]) {
                $lines[] = "$table $part differ: expected " . json_encode($expected[$table][$part]) . ' got ' . json_encode($actual[$table][$part]);
            }
        }
    }
    return $lines;
}
