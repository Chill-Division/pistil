<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Who did what and when: ticking off, moving dates, planning and cancelling
 * grows, photos. Each grow's page shows its history from here.
 */
final class Events
{
    /** @param array<string, mixed> $details */
    public static function log(\PDO $pdo, string $action, ?int $growId, string $subject, array $details, string $user): void
    {
        Db::insert($pdo, 'events', [
            'at' => Clock::stamp(),
            'user' => $user,
            'action' => $action,
            'grow_id' => $growId,
            'subject' => $subject,
            'details' => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    /** @return list<array<string, mixed>> a grow's history, newest first */
    public static function forGrow(\PDO $pdo, int $growId, int $limit = 100): array
    {
        $rows = Db::all($pdo, 'SELECT * FROM events WHERE grow_id = ? ORDER BY at DESC, id DESC LIMIT ?', [$growId, $limit]);
        foreach ($rows as &$row) {
            $row['details'] = json_decode((string) $row['details'], true) ?: [];
        }
        return $rows;
    }

    /** One history line, such as "Ticked off Flip to flower, 2 days late". */
    public static function describe(array $event): string
    {
        $d = $event['details'];
        $what = (string) ($d['label'] ?? '');
        switch ($event['action']) {
            case 'grow.planned':
                return 'Planned the grow';
            case 'grow.cancelled':
                return 'Cancelled the grow';
            case 'grow.notes':
                return 'Changed the notes';
            case 'checkpoint.done':
                $late = (int) ($d['late_days'] ?? 0);
                $text = "Ticked off $what";
                if ($late > 0) {
                    $text .= ', ' . Dates::days($late) . ' late';
                } elseif ($late < 0) {
                    $text .= ', ' . Dates::days(-$late) . ' early';
                }
                return $text . self::moved($d);
            case 'checkpoint.reopened':
                return "Un-ticked $what";
            case 'checkpoint.moved':
                return "Moved $what to " . Dates::short((string) ($d['to'] ?? '')) . self::moved($d);
            case 'checkpoint.added':
                return "Added $what";
            case 'checkpoint.deleted':
                return "Deleted $what";
            case 'batch.renamed':
                return 'Changed the batch ID of ' . ($d['cultivar'] ?? 'a cultivar') . ' from ' . ($d['from'] ?? '') . ' to ' . ($d['to'] ?? '');
            case 'batch.followed':
                return 'The batch ID of ' . ($d['cultivar'] ?? 'a cultivar') . ' followed its date, from ' . ($d['from'] ?? '') . ' to ' . ($d['to'] ?? '');
            case 'photo.added':
                return 'Added a photo';
            case 'photo.deleted':
                return 'Deleted a photo';
            default:
                return $event['action'];
        }
    }

    /** ", and moved 9 checkpoints after it" when a change carried others along. */
    private static function moved(array $details): string
    {
        $count = (int) ($details['moved'] ?? 0);
        if ($count === 0) {
            return '';
        }
        return $count === 1 ? ', and moved 1 checkpoint after it' : ", and moved $count checkpoints after it";
    }
}
