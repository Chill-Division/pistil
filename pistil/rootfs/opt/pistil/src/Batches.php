<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Batch IDs. Each cultivar in a grow is a batch, with an ID like 261214-CA,
 * made from a format set on the Settings page. The default ends with the
 * cultivar's abbreviation, or its name when it has none.
 *
 * The rules:
 * - A new batch's ID comes from the format and its date: the day its clones
 *   are taken, or the day it goes into the room (Settings).
 * - Until the batch starts (its clones are taken, or it goes into the room
 *   if that comes first), the ID follows the date, so a planned grow whose
 *   dates move keeps a matching ID. Changing the format or the date in
 *   Settings, or a cultivar's abbreviation, moves these planned IDs too.
 * - Once the batch has started, or someone types an ID, it never changes by
 *   itself. A typed ID can be handed back to the format.
 * - IDs are unique, whatever their capitals. A made-up ID that's taken gets
 *   -2, -3 and so on. A typed one that's taken is refused.
 */
final class Batches
{
    /** What a format can use. The Settings page lists them, with what each gives today. */
    public const TOKENS = [
        '{YY}' => 'The year, in two digits',
        '{YYYY}' => 'The year, in full',
        '{MM}' => 'The month',
        '{DD}' => 'The day',
        '{YYMMDD}' => 'The whole date',
        '{abbr}' => "The cultivar's abbreviation, or its name if it has none",
        '{cultivar}' => "The cultivar's name",
        '{CULTIVAR}' => "The cultivar's name in capitals",
        '{initials}' => "The cultivar's initials",
        '{room}' => 'The room',
        '{grow}' => "The grow's number in its room",
    ];

    /** Which day's date the format uses. */
    public const DATES = [
        'clone' => 'The day its clones are taken',
        'transplant' => 'The day it goes into the room',
    ];

    public const MAX_LENGTH = 40;

    /**
     * Fill in a format. Anything that can't go in an ID (spaces, symbols) is
     * left out, and macrons become plain letters (Kūmara is Kumara).
     *
     * @param string $date Y-m-d
     * @param string $abbreviation the cultivar's, or '' when it has none
     */
    public static function format(string $format, string $date, string $cultivar, string $room, int $growNumber, string $abbreviation = ''): string
    {
        [$year, $month, $day] = explode('-', $date);
        $id = strtr($format, [
            '{YYYY}' => $year,
            '{YYMMDD}' => substr($year, 2) . $month . $day,
            '{YY}' => substr($year, 2),
            '{MM}' => $month,
            '{DD}' => $day,
            '{abbr}' => self::squash(trim($abbreviation) !== '' ? $abbreviation : $cultivar),
            '{cultivar}' => self::squash($cultivar),
            '{CULTIVAR}' => strtoupper(self::squash($cultivar)),
            '{initials}' => self::initials($cultivar),
            '{room}' => self::squash($room),
            '{grow}' => (string) $growNumber,
        ]);
        $id = (string) preg_replace('/[^A-Za-z0-9._\/-]+/', '', self::plain($id));
        $id = trim(substr($id, 0, self::MAX_LENGTH), '-_./');
        return $id === '' ? 'Batch' : $id;
    }

    /** What's wrong with a format from the Settings page, or null if nothing. */
    public static function checkFormat(string $format): ?string
    {
        if (trim($format) === '') {
            return 'Give the batch ID a format, like {YY}{MM}{DD}-{abbr}.';
        }
        if (strlen($format) > 80) {
            return 'Keep the batch ID format under 80 characters.';
        }
        preg_match_all('/\{[^}]*\}/', $format, $m);
        foreach ($m[0] as $token) {
            if (!isset(self::TOKENS[$token])) {
                return "The batch ID format has $token in it, which isn't one PISTIL knows. Check its capitals.";
            }
        }
        return null;
    }

    /** What's wrong with a batch ID someone typed, or null if nothing. */
    public static function checkId(string $id): ?string
    {
        if ($id === '') {
            return 'Give the batch an ID.';
        }
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/', $id) || strlen($id) > self::MAX_LENGTH) {
            return 'A batch ID can have letters, numbers, full stops, slashes, hyphens and underscores, up to ' . self::MAX_LENGTH . ' characters, and starts with a letter or number.';
        }
        return null;
    }

    /**
     * The batch that already has an ID (any capitals), other than
     * $exceptGrowCultivarId. Null when it's free.
     */
    public static function owner(\PDO $pdo, string $id, ?int $exceptGrowCultivarId = null): ?array
    {
        return Db::one($pdo, 'SELECT gc.id, gc.name, g.code FROM grow_cultivars gc JOIN grows g ON g.id = gc.grow_id
            WHERE gc.batch_id = ? COLLATE NOCASE AND gc.id != ?', [$id, $exceptGrowCultivarId ?? 0]);
    }

    /**
     * $id if it's free, or $id-2, $id-3 and so on. $alsoTaken holds IDs taken
     * by batches not saved yet (the other cultivars of a plan).
     *
     * @param list<string> $alsoTaken
     */
    public static function unique(\PDO $pdo, string $id, ?int $exceptGrowCultivarId = null, array $alsoTaken = []): string
    {
        $taken = array_map('strtolower', $alsoTaken);
        $candidate = $id;
        for ($n = 2; self::owner($pdo, $candidate, $exceptGrowCultivarId) !== null || in_array(strtolower($candidate), $taken, true); $n++) {
            $suffix = '-' . $n;
            $candidate = substr($id, 0, self::MAX_LENGTH - strlen($suffix)) . $suffix;
        }
        return $candidate;
    }

    /**
     * The date a batch's ID uses, by the Settings choice: its clone
     * checkpoint's date or its grow's transplant date. Null if it has none.
     *
     * @param list<array<string, mixed>> $checkpoints the grow's, with grow_cultivar_id
     * @param int|null $row the batch's grow_cultivar id (or the plan row for a draft)
     */
    public static function dateFor(array $checkpoints, ?int $row, string $which): ?array
    {
        foreach ($checkpoints as $c) {
            if ($which === 'transplant' && $c['kind'] === 'transplant') {
                return $c;
            }
            if ($which !== 'transplant' && $c['kind'] === 'clone' && $row !== null && (int) $c['grow_cultivar_id'] === $row) {
                return $c;
            }
        }
        return null;
    }

    /**
     * Has a batch started: its clones taken, or its grow in the room? From
     * then on its ID is fixed, whichever date the format uses.
     *
     * @param list<array<string, mixed>> $checkpoints the grow's
     */
    public static function started(array $checkpoints, int $growCultivarId): bool
    {
        foreach ($checkpoints as $c) {
            if ($c['done_at'] !== null && (($c['kind'] === 'clone' && (int) $c['grow_cultivar_id'] === $growCultivarId) || $c['kind'] === 'transplant')) {
                return true;
            }
        }
        return false;
    }

    /** Give a batch an ID someone typed. It stays as typed from then on. */
    public static function rename(\PDO $pdo, int $growCultivarId, string $id, string $user): void
    {
        $id = trim($id);
        Db::transaction($pdo, static function () use ($pdo, $growCultivarId, $id, $user): void {
            $batch = Db::one($pdo, 'SELECT gc.*, g.cancelled_at FROM grow_cultivars gc JOIN grows g ON g.id = gc.grow_id WHERE gc.id = ?', [$growCultivarId]);
            if ($batch === null) {
                throw new UserError("That batch doesn't exist any more.");
            }
            if (($error = self::checkId($id)) !== null) {
                throw new UserError($error);
            }
            if (($owner = self::owner($pdo, $id, $growCultivarId)) !== null) {
                throw new UserError("$id is already the batch ID of " . $owner['name'] . ' in ' . $owner['code'] . '.');
            }
            if ($id === $batch['batch_id'] && (int) $batch['batch_custom'] === 1) {
                return;
            }
            Db::update($pdo, 'grow_cultivars', $growCultivarId, ['batch_id' => $id, 'batch_custom' => 1]);
            Events::log($pdo, 'batch.renamed', (int) $batch['grow_id'], "batch:$growCultivarId", ['from' => $batch['batch_id'], 'to' => $id, 'cultivar' => $batch['name']], $user);
        });
    }

    /** Hand a typed batch ID back to the format, so it follows its date again until the batch starts. */
    public static function useFormat(\PDO $pdo, int $growCultivarId, string $user): void
    {
        Db::transaction($pdo, static function () use ($pdo, $growCultivarId, $user): void {
            $batch = Db::one($pdo, 'SELECT gc.*, g.room_id FROM grow_cultivars gc JOIN grows g ON g.id = gc.grow_id WHERE gc.id = ?', [$growCultivarId]);
            if ($batch === null) {
                throw new UserError("That batch doesn't exist any more.");
            }
            Db::update($pdo, 'grow_cultivars', $growCultivarId, ['batch_custom' => 0]);
            self::refresh($pdo, (int) $batch['room_id'], $user, $growCultivarId);
        });
    }

    /**
     * Bring every batch ID that follows the format up to date with its date
     * and the format, in one room or all of them. Batches that have started,
     * typed IDs and cancelled grows are left alone. Returns how many changed.
     *
     * $handedBack is a batch whose typed ID was just handed back to the
     * format. It takes the format even if it has started, and no other
     * started batch changes.
     */
    public static function refresh(\PDO $pdo, ?int $roomId, string $user = 'PISTIL', ?int $handedBack = null): int
    {
        $format = Settings::get($pdo, 'batch_format');
        $which = Settings::get($pdo, 'batch_date');
        // The abbreviation comes from the cultivar as it is now, like the format
        $sql = "SELECT gc.*, g.room_id, g.number, r.name AS room_name, COALESCE(c.abbreviation, '') AS abbreviation FROM grow_cultivars gc
                  JOIN grows g ON g.id = gc.grow_id JOIN rooms r ON r.id = g.room_id
                  LEFT JOIN cultivars c ON c.id = gc.cultivar_id
                 WHERE gc.batch_custom = 0 AND g.cancelled_at IS NULL";
        $params = [];
        if ($roomId !== null) {
            $sql .= ' AND g.room_id = ?';
            $params[] = $roomId;
        }
        $changed = 0;
        $checkpoints = [];
        foreach (Db::all($pdo, $sql . ' ORDER BY gc.id', $params) as $batch) {
            $growId = (int) $batch['grow_id'];
            $checkpoints[$growId] ??= Checkpoints::forGrow($pdo, $growId);
            $dated = self::dateFor($checkpoints[$growId], (int) $batch['id'], $which);
            if ($dated === null || (self::started($checkpoints[$growId], (int) $batch['id']) && (int) $batch['id'] !== $handedBack)) {
                continue; // started: its ID is fixed now
            }
            $wanted = self::format($format, $dated['planned_date'], $batch['name'], $batch['room_name'], (int) $batch['number'], (string) $batch['abbreviation']);
            if (strcasecmp($wanted, (string) $batch['batch_id']) === 0 || preg_match('/^' . preg_quote($wanted, '/') . '-\d+$/i', (string) $batch['batch_id'])) {
                continue; // already right (or right with a -2 because another batch has it)
            }
            $id = self::unique($pdo, $wanted, (int) $batch['id']);
            Db::update($pdo, 'grow_cultivars', (int) $batch['id'], ['batch_id' => $id]);
            Events::log($pdo, 'batch.followed', $growId, 'batch:' . $batch['id'], ['from' => $batch['batch_id'], 'to' => $id, 'cultivar' => $batch['name']], $user);
            $changed++;
        }
        return $changed;
    }

    /** "Cultivar A" as CultivarA: letters and numbers only. */
    private static function squash(string $text): string
    {
        return (string) preg_replace('/[^A-Za-z0-9]+/', '', self::plain($text));
    }

    /** "Cultivar A" as CA. */
    private static function initials(string $text): string
    {
        $initials = '';
        foreach (preg_split('/[^A-Za-z0-9]+/', self::plain($text)) ?: [] as $word) {
            $initials .= $word === '' ? '' : strtoupper($word[0]);
        }
        return $initials;
    }

    /** Macrons and accents as plain letters, for IDs that go on labels and in spreadsheets. */
    private static function plain(string $text): string
    {
        return strtr($text, [
            'ā' => 'a', 'ē' => 'e', 'ī' => 'i', 'ō' => 'o', 'ū' => 'u', 'Ā' => 'A', 'Ē' => 'E', 'Ī' => 'I', 'Ō' => 'O', 'Ū' => 'U',
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'à' => 'a', 'è' => 'e', 'ü' => 'u', 'ö' => 'o', 'ä' => 'a', 'ñ' => 'n',
        ]);
    }
}
