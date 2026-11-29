<?php

declare(strict_types=1);

namespace Pistil;

/**
 * PISTIL's own log, for when something goes wrong: /data/logs/pistil.log,
 * one JSON entry per line, newest at the end.
 *
 * - Errors carry a short reference (like 7F3A2C) that the error page shows,
 *   so a grower can tell support exactly which one they hit.
 * - Every entry also goes to the app's Log tab in Home Assistant.
 * - The file is kept small for SD cards: at 512 KB it moves to pistil.log.1
 *   and the oldest of three old files goes, so it never passes about 2 MB.
 * - Logging never breaks anything. If the log can't be written, the entry
 *   still goes to Home Assistant's log and PISTIL carries on.
 *
 * Log what a person or support would need to understand a problem: what
 * failed, where, and why. Never passwords, tokens or form contents.
 */
final class Log
{
    public const LEVELS = ['info' => 1, 'warning' => 2, 'error' => 3];

    /** Old files kept after rotating: pistil.log.1 up to pistil.log.3. */
    public const KEEP = 3;

    private static int $maxBytes = 512 * 1024;

    /** Where the code is (like "page grow" or "worker"), and who's using it. */
    private static string $where = '';
    private static string $user = '';

    public static function context(string $where, string $user = ''): void
    {
        self::$where = $where;
        self::$user = $user;
    }

    /** For the tests: rotate at a smaller size. */
    public static function setMaxBytes(int $bytes): void
    {
        self::$maxBytes = $bytes;
    }

    public static function info(string $message, array $data = []): void
    {
        self::write('info', $message, $data);
    }

    public static function warning(string $message, array $data = []): void
    {
        self::write('warning', $message, $data);
    }

    /** Returns the entry's reference, to show a person. */
    public static function error(string $message, array $data = []): string
    {
        return self::write('error', $message, $data);
    }

    /**
     * An exception PISTIL didn't expect, with where it happened and the trail
     * of calls that led there. Returns its reference.
     */
    public static function exception(\Throwable $e, string $message = 'Something went wrong'): string
    {
        return self::write('error', $message . ': ' . $e->getMessage(), [
            'exception' => get_class($e),
            'at' => self::shortPath($e->getFile()) . ':' . $e->getLine(),
            'trace' => substr(self::shortPath($e->getTraceAsString()), 0, 4000),
        ]);
    }

    public static function dir(): string
    {
        return Config::dataDir() . '/logs';
    }

    public static function path(): string
    {
        return self::dir() . '/pistil.log';
    }

    /**
     * The newest entries first, from every file kept.
     *
     * @param string|null $atLeast only entries this serious or worse ('warning', 'error')
     * @return list<array{t: string, level: string, ref: string, msg: string, where: string, user: string, v: string, data: array}>
     */
    public static function recent(int $limit = 200, ?string $atLeast = null): array
    {
        $min = self::LEVELS[$atLeast ?? 'info'] ?? 1;
        $entries = [];
        foreach (self::files() as $file) {
            $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            for ($i = count($lines) - 1; $i >= 0 && count($entries) < $limit; $i--) {
                $entry = json_decode($lines[$i], true);
                if (!is_array($entry) || !isset($entry['level'], $entry['msg'])) {
                    continue;
                }
                if ((self::LEVELS[$entry['level']] ?? 1) >= $min) {
                    $entries[] = $entry + ['t' => '', 'ref' => '', 'where' => '', 'user' => '', 'v' => '', 'data' => []];
                }
            }
            if (count($entries) >= $limit) {
                break;
            }
        }
        return $entries;
    }

    /** Everything kept, oldest first, as plain text for support. */
    public static function export(): string
    {
        $out = "PISTIL log, exported " . Clock::stamp() . " from version " . VERSION . "\n\n";
        foreach (array_reverse(self::files()) as $file) {
            foreach (@file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $e = json_decode($line, true);
                if (!is_array($e)) {
                    continue;
                }
                $out .= self::plainLine($e) . "\n";
                foreach ((array) ($e['data'] ?? []) as $key => $value) {
                    $text = is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $out .= '    ' . $key . ' = ' . str_replace("\n", "\n      ", (string) $text) . "\n";
                }
            }
        }
        return $out;
    }

    /** One entry as a line of text: time, level, reference, where, who, message. */
    public static function plainLine(array $e): string
    {
        $parts = [str_replace('T', ' ', substr((string) ($e['t'] ?? ''), 0, 19)), strtoupper((string) ($e['level'] ?? ''))];
        foreach (['ref', 'where', 'user'] as $key) {
            if (($e[$key] ?? '') !== '') {
                $parts[] = $key === 'ref' ? '[' . $e['ref'] . ']' : $e[$key];
            }
        }
        return implode(' ', $parts) . ' ' . ($e['msg'] ?? '');
    }

    /** @return list<string> the log files that exist, newest first */
    private static function files(): array
    {
        try {
            $path = self::path();
        } catch (\Throwable $e) {
            return [];
        }
        $files = [];
        foreach (array_merge([$path], array_map(static fn (int $n): string => "$path.$n", range(1, self::KEEP))) as $file) {
            if (is_file($file)) {
                $files[] = $file;
            }
        }
        return $files;
    }

    private static function write(string $level, string $message, array $data): string
    {
        $ref = $level === 'error' ? strtoupper(bin2hex(random_bytes(3))) : '';
        $entry = [
            't' => Clock::stamp(),
            'level' => $level,
            'ref' => $ref,
            'msg' => $message,
            'where' => self::$where,
            'user' => self::$user,
            'v' => VERSION,
            'data' => $data,
        ];
        // Home Assistant's Log tab, always
        error_log('PISTIL ' . strtoupper($level) . ($ref !== '' ? " [$ref]" : '') . (self::$where !== '' ? ' (' . self::$where . ')' : '') . ': ' . $message);
        try {
            $dir = self::dir();
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return $ref;
            }
            $path = self::path();
            if (is_file($path) && (int) @filesize($path) >= self::$maxBytes) {
                self::rotate($path);
            }
            $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            @file_put_contents($path, $line . "\n", FILE_APPEND | LOCK_EX);
        } catch (\Throwable $ignored) {
            // The entry is in Home Assistant's log. Nothing more to do.
        }
        return $ref;
    }

    /** pistil.log becomes .1, .1 becomes .2 and so on, and the oldest goes. Once, even with two processes at it. */
    private static function rotate(string $path): void
    {
        $lock = @fopen(self::dir() . '/.rotate.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            return;
        }
        clearstatcache(true, $path);
        if (is_file($path) && (int) filesize($path) >= self::$maxBytes) {
            @unlink($path . '.' . self::KEEP);
            for ($n = self::KEEP - 1; $n >= 1; $n--) {
                if (is_file("$path.$n")) {
                    @rename("$path.$n", "$path." . ($n + 1));
                }
            }
            @rename($path, "$path.1");
        }
        flock($lock, LOCK_UN);
        fclose($lock);
    }

    /** Paths inside the app, without the folders above it. */
    private static function shortPath(string $text): string
    {
        return str_replace([dirname(__DIR__) . '/', dirname(__DIR__, 5) . '/'], '', $text);
    }

    /**
     * Send PHP's own warnings and notices to the log instead of the page.
     * The pages (Web\App) and the scripts in bin/ call this. The tests don't,
     * so a warning there fails loudly.
     */
    public static function catchPhpWarnings(): void
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false; // silenced with @ on purpose
            }
            self::write('warning', 'PHP: ' . $message, ['at' => self::shortPath($file) . ':' . $line]);
            return true;
        });
    }
}
