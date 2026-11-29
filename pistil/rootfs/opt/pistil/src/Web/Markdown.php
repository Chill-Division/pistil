<?php

declare(strict_types=1);

namespace Pistil\Web;

/**
 * Just enough Markdown for the changelog on the What's new page: headings,
 * lists, paragraphs, bold and code. Everything is escaped first, so nothing
 * in the file can add HTML of its own.
 */
final class Markdown
{
    public static function simple(string $text): string
    {
        $html = [];
        $paragraph = [];
        $inList = false;
        $flush = static function () use (&$paragraph, &$html): void {
            if ($paragraph !== []) {
                $html[] = '<p>' . self::inline(implode(' ', $paragraph)) . '</p>';
                $paragraph = [];
            }
        };
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = rtrim($line);
            if (preg_match('/^(#{1,4})\s+(.*)$/', $line, $m)) {
                $flush();
                if ($inList) {
                    $html[] = '</ul>';
                    $inList = false;
                }
                $level = min(4, strlen($m[1]) + 1);
                $html[] = "<h$level>" . self::inline($m[2]) . "</h$level>";
            } elseif (preg_match('/^\s*[-*]\s+(.*)$/', $line, $m)) {
                $flush();
                if (!$inList) {
                    $html[] = '<ul>';
                    $inList = true;
                }
                $html[] = '<li>' . self::inline($m[1]) . '</li>';
            } elseif ($line === '') {
                $flush();
                if ($inList) {
                    $html[] = '</ul>';
                    $inList = false;
                }
            } else {
                if ($inList) {
                    // A list item carried onto the next line
                    $last = array_pop($html);
                    $html[] = substr($last, 0, -5) . ' ' . self::inline(trim($line)) . '</li>';
                    continue;
                }
                $paragraph[] = trim($line);
            }
        }
        $flush();
        if ($inList) {
            $html[] = '</ul>';
        }
        return implode("\n", $html);
    }

    private static function inline(string $text): string
    {
        $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        $text = (string) preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
        return (string) preg_replace('/`(.+?)`/', '<code>$1</code>', $text);
    }
}
