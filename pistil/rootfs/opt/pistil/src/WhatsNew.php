<?php

declare(strict_types=1);

namespace Pistil;

use Pistil\Web\Markdown;

/**
 * "What's new" after an update, as GRACe Portal and PHASE Control do it: the
 * first person to open PISTIL after an update sees what changed, once for
 * the whole install (not once per phone).
 *
 * - A new install never sees it. The first time this runs on a database with
 *   no rooms or cultivars, the version it's running counts as seen.
 * - An install already in use sees the notes for every version nobody on it
 *   has seen yet, newest first. So a version that came and went while nobody
 *   opened PISTIL, or one an update jumped past, still gets shown.
 * - An install from before this (0.1.x) has nothing to start from, so it
 *   sees only the newest notes, not the whole history.
 *
 * The notes come straight from pistil/CHANGELOG.md, which the Dockerfile
 * copies to /opt/pistil/CHANGELOG.md. What's been seen is the meta value
 * whats_new_seen ('' means "from before this").
 */
final class WhatsNew
{
    private const SEEN = 'whats_new_seen';

    /** The changelog: inside the app image, or in a checkout of the repository (dev PCs and tests). */
    public static function changelog(): string
    {
        foreach ([dirname(__DIR__) . '/CHANGELOG.md', dirname(__DIR__, 4) . '/CHANGELOG.md'] as $file) {
            if (is_file($file)) {
                return (string) file_get_contents($file);
            }
        }
        return '';
    }

    /**
     * Each version's notes, in the file's order (newest first), from headings
     * like "## 0.2.0".
     *
     * @return list<array{version: string, lines: list<string>}>
     */
    public static function sections(string $markdown): array
    {
        $sections = [];
        foreach (preg_split('/\R/', $markdown) ?: [] as $line) {
            if (preg_match('/^## (\S+)\s*$/', $line, $m)) {
                $sections[] = ['version' => $m[1], 'lines' => []];
            } elseif ($sections !== []) {
                $sections[count($sections) - 1]['lines'][] = rtrim($line);
            }
        }
        foreach ($sections as &$section) {
            while ($section['lines'] !== [] && $section['lines'][0] === '') {
                array_shift($section['lines']);
            }
            while ($section['lines'] !== [] && end($section['lines']) === '') {
                array_pop($section['lines']);
            }
        }
        return $sections;
    }

    /** Decide, once, where this install's What's new starts from. */
    public static function baseline(\PDO $pdo, string $version = VERSION): void
    {
        if (Settings::meta($pdo, self::SEEN) !== null) {
            return;
        }
        $inUse = (int) Db::value($pdo, 'SELECT EXISTS (SELECT 1 FROM rooms) OR EXISTS (SELECT 1 FROM cultivars)') === 1;
        Settings::setMeta($pdo, self::SEEN, $inUse ? '' : $version);
    }

    /**
     * What the pop-up should show, or null when there's nothing new. 'version'
     * is the one running, which is what closing the pop-up marks seen.
     *
     * @param string|null $markdown the changelog, or null for PISTIL's own
     * @return array{version: string, html: string, several: bool}|null
     */
    public static function toShow(\PDO $pdo, ?string $markdown = null, string $version = VERSION): ?array
    {
        self::baseline($pdo, $version);
        $seen = (string) Settings::meta($pdo, self::SEEN, '');
        if ($seen !== '' && version_compare($version, $seen, '<=')) {
            return null; // seen it, or this is an older version than the one seen
        }
        $sections = array_values(array_filter(
            self::sections($markdown ?? self::changelog()),
            static fn (array $s): bool => version_compare($s['version'], $version, '<=') && ($seen === '' || version_compare($s['version'], $seen, '>'))
        ));
        if ($sections === []) {
            return null;
        }
        if ($seen === '') {
            $sections = [$sections[0]]; // from before this: just the newest
        }
        $html = '';
        foreach ($sections as $section) {
            $notes = Markdown::simple(implode("\n", $section['lines']));
            $html .= count($sections) === 1 ? $notes
                : '<div class="whats-new-version"><p class="whats-new-label">PISTIL ' . htmlspecialchars($section['version'], ENT_QUOTES) . '</p>' . $notes . '</div>';
        }
        return ['version' => $version, 'html' => $html, 'several' => count($sections) > 1];
    }

    /** Record that the notes for $version have been seen. Only the version running counts. */
    public static function markSeen(\PDO $pdo, string $version, string $running = VERSION): bool
    {
        if ($version !== $running) {
            return false;
        }
        Settings::setMeta($pdo, self::SEEN, $running);
        return true;
    }
}
