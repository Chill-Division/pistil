<?php

declare(strict_types=1);

namespace Pistil;

/**
 * Planning a grow: reading the plan form, checking it, and laying out every
 * checkpoint with its date (the table in docs/spec.md, "How a grow's dates
 * are worked out").
 *
 * draft() saves nothing, so the plan page can show the dates before anyone
 * commits to them. save() checks the same way and then writes it all in one
 * transaction.
 */
final class Planner
{
    /** The order checkpoints on the same day are listed in. */
    public const KIND_ORDER = ['clone' => 1, 'transplant' => 2, 'flip' => 3, 'extra' => 4, 'fade' => 5, 'harvest' => 6, 'dry' => 7, 'reset' => 8];

    /** Cultivars a grow can have. The plan form shows this many rows. */
    public const MAX_CULTIVARS = 4;

    /**
     * Read and check a plan, and work out its checkpoints.
     *
     * $input fields: room_id; start ('after' to follow the room's last grow,
     * or 'date'); start_date (Y-m-d, for 'date'); same_day (following a grow,
     * go in on the day its reset finishes rather than the day after);
     * vege_days (blank takes the
     * longest preferred vege of the cultivars); rows (a list of cultivar_id,
     * canopy_m2 and plants_per_m2); notes. A row with no canopy_m2 takes
     * the rest of the room (shared evenly when several are blank).
     *
     * @return array{errors: list<string>, room: ?array, after: ?array, start: string, start_date: string, same_day: bool,
     *     vege_days: ?int, rows: list<array>, notes: string, checkpoints: list<array>, total_m2: float, plants: int, clones: int}
     */
    public static function draft(\PDO $pdo, array $input): array
    {
        $errors = [];
        $room = Rooms::find($pdo, (int) ($input['room_id'] ?? 0));
        if ($room === null || $room['retired_at'] !== null) {
            $room = null;
            $errors[] = 'Pick a room.';
        }
        $after = $room ? Grows::lastInRoom($pdo, (int) $room['id']) : null;

        // Where the grow starts: straight after the room's last grow, or on a date
        $start = ($input['start'] ?? ($after ? 'after' : 'date')) === 'after' ? 'after' : 'date';
        // A reset can take most of a day and transplanting a few hours more,
        // so a grow goes in the day after the reset finishes unless ticked
        $sameDay = !empty($input['same_day']);
        $startDate = trim((string) ($input['start_date'] ?? ''));
        if ($start === 'after' && $room !== null && $after === null) {
            $errors[] = $room['name'] . ' has nothing planned to follow, so pick a start date.';
        }
        if ($start === 'date' && !Dates::isDate($startDate)) {
            $errors[] = 'Pick the date the grow goes into the room.';
        }

        // The cultivars and their share of the canopy
        $rows = [];
        $seen = [];
        $picked = 0;
        foreach (array_slice(array_values((array) ($input['rows'] ?? [])), 0, self::MAX_CULTIVARS) as $raw) {
            $cultivarId = (int) ($raw['cultivar_id'] ?? 0);
            if ($cultivarId === 0) {
                continue;
            }
            $picked++;
            $cultivar = Cultivars::find($pdo, $cultivarId);
            if ($cultivar === null || $cultivar['retired_at'] !== null) {
                $errors[] = "One of the cultivars isn't in the library any more. Pick it again.";
                continue;
            }
            if (isset($seen[$cultivarId])) {
                $errors[] = $cultivar['name'] . ' is in the plan twice. Give it one row with all its canopy.';
                continue;
            }
            $seen[$cultivarId] = true;
            // Left empty, the cultivar fills the rest of the room (worked out below)
            $m2Text = trim((string) ($raw['canopy_m2'] ?? ''));
            $fills = $m2Text === '';
            $m2 = $fills ? null : Input::number($m2Text, 0, 10000);
            $perM2Text = trim((string) ($raw['plants_per_m2'] ?? ''));
            $perM2 = $perM2Text === '' ? (float) $cultivar['plants_per_m2'] : Input::number($perM2Text, 0, 100);
            if (!$fills && $m2 === null) {
                $errors[] = 'Give ' . $cultivar['name'] . ' some of the canopy, in square metres, or leave it empty to fill the rest of the room.';
            }
            if ($perM2 === null) {
                $errors[] = 'Plants per m² for ' . $cultivar['name'] . ' needs to be a number more than 0.';
            }
            // A batch ID typed on the plan form stays as typed
            $typed = trim((string) ($raw['batch_id'] ?? ''));
            if ($typed !== '') {
                if (($batchError = Batches::checkId($typed)) !== null) {
                    $errors[] = $batchError;
                } elseif (($owner = Batches::owner($pdo, $typed)) !== null) {
                    $errors[] = "$typed is already the batch ID of " . $owner['name'] . ' in ' . $owner['code'] . '.';
                } elseif (in_array(strtolower($typed), array_map('strtolower', array_column($rows, 'batch_typed')), true)) {
                    $errors[] = "Two cultivars can't share the batch ID $typed.";
                }
            }
            $rows[] = [
                'cultivar' => $cultivar,
                'cultivar_id' => $cultivarId,
                'batch_typed' => $typed,
                'name' => $cultivar['name'],
                'canopy_m2' => $m2,
                'fills' => $fills,
                'plants_per_m2' => $perM2,
                'clone_extra_pct' => (int) $cultivar['clone_extra_pct'],
                'plants' => 0,
                'clones' => 0,
                'extras' => Cultivars::extras($pdo, $cultivarId),
            ];
        }
        if ($picked === 0) {
            $errors[] = 'Add at least one cultivar.';
        }

        // Cultivars left without m² share what the others leave of the room
        $fillers = array_keys(array_filter($rows, static fn (array $r): bool => $r['fills']));
        if ($fillers !== [] && $room !== null) {
            $given = array_sum(array_map(static fn (array $r): float => $r['fills'] ? 0.0 : (float) $r['canopy_m2'], $rows));
            $shares = self::shares((float) $room['canopy_m2'] - $given, count($fillers));
            foreach ($fillers as $n => $index) {
                if ($shares[$n] <= 0) {
                    $errors[] = $room['name'] . ' has no canopy left for ' . $rows[$index]['name'] . '. Give it some m², or give the others less.';
                    continue;
                }
                $rows[$index]['canopy_m2'] = $shares[$n];
            }
        }
        foreach ($rows as &$row) {
            if ($row['canopy_m2'] !== null && $row['plants_per_m2'] !== null) {
                $row['plants'] = Cultivars::plants((float) $row['canopy_m2'], (float) $row['plants_per_m2']);
                $row['clones'] = Cultivars::clones($row['plants'], $row['clone_extra_pct']);
            }
        }
        unset($row);
        $totalM2 = array_sum(array_map(static fn (array $r): float => (float) $r['canopy_m2'], $rows));
        if ($room !== null && $totalM2 > (float) $room['canopy_m2'] + 0.0001) {
            $errors[] = 'The cultivars take ' . Rooms::area($totalM2) . ', but ' . $room['name'] . ' only has ' . Rooms::area((float) $room['canopy_m2']) . ' of canopy.';
        }

        // Vege: the longest preferred vege of the cultivars, unless given
        $vegeText = trim((string) ($input['vege_days'] ?? ''));
        $vegeDays = $vegeText === '' ? null : Input::int($vegeText, 0, 180);
        if ($vegeText !== '' && $vegeDays === null) {
            $errors[] = 'Vege days needs to be a whole number from 0 to 180.';
        }
        if ($vegeText === '' && $rows !== []) {
            $vegeDays = max(array_map(static fn (array $r): int => (int) $r['cultivar']['vege_days'], $rows));
        }

        $draft = [
            'errors' => $errors,
            'room' => $room,
            'after' => $after,
            'same_day' => $sameDay,
            'start' => $start,
            'start_date' => $startDate,
            'vege_days' => $vegeDays,
            'rows' => $rows,
            'notes' => Input::note($input['notes'] ?? '', 5000),
            'checkpoints' => [],
            'total_m2' => $totalM2,
            'plants' => array_sum(array_column($rows, 'plants')),
            'clones' => array_sum(array_column($rows, 'clones')),
        ];
        if ($errors === []) {
            $draft['checkpoints'] = self::layOut($pdo, $draft);
            // A room holds one grow at a time, from transplant to room reset
            $dates = array_column($draft['checkpoints'], 'planned_date', 'kind');
            $clash = self::clash(self::busy($pdo, (int) $room['id']), $room['name'], $dates['transplant'], $dates['reset'], Clock::today());
            if ($clash !== null) {
                $draft['errors'][] = $clash;
                $draft['checkpoints'] = [];
            } else {
                $draft['rows'] = self::batchIds($pdo, $draft);
            }
        }
        return $draft;
    }

    /**
     * When a room is taken: each grow in it that isn't cancelled, from the
     * day it goes in to its room reset, in the order they go through it.
     * 'cultivars' says what's in it, like "Cultivar A (261117-CA) and
     * Cultivar B (261119-CB)", and 'many' is true when that's more than one.
     * Clones don't count. They root outside the room, so the next grow's
     * clones can be taken while the one before is still in it.
     *
     * @return list<array{code: string, start: string, end: string, cultivars: string, many: bool}>
     */
    public static function busy(\PDO $pdo, int $roomId): array
    {
        $spans = [];
        foreach (Grows::forRoom($pdo, $roomId, false) as $grow) {
            if ($grow['start_date'] === null || $grow['end_date'] === null) {
                continue;
            }
            $batches = array_map(static fn (array $c): string => $c['name'] . ' (' . $c['batch_id'] . ')', Grows::cultivars($pdo, (int) $grow['id']));
            $spans[] = [
                'code' => (string) $grow['code'],
                'start' => (string) $grow['start_date'],
                'end' => (string) $grow['end_date'],
                'cultivars' => $batches === [] ? (string) $grow['code'] : self::andList($batches),
                'many' => count($batches) > 1,
            ];
        }
        return $spans;
    }

    /**
     * "A", "A and B", or "A, B and C".
     *
     * @param list<string> $items
     */
    public static function andList(array $items): string
    {
        $last = (string) array_pop($items);
        return $items === [] ? $last : implode(', ', $items) . ' and ' . $last;
    }

    /**
     * The first day a new grow can go into a room that's $busy, on a date
     * rather than straight after: the day after the last room reset, or
     * $today when that's past or the room has had nothing.
     *
     * @param list<array<string, mixed>> $busy from busy()
     */
    public static function nextFree(array $busy, string $today): string
    {
        $last = $busy === [] ? '' : max(array_column($busy, 'end'));
        return $last === '' ? $today : max($today, Dates::addDays($last, 1));
    }

    /**
     * The grow that a new one in the room from $in (transplant) to $out (room
     * reset) would share it with, or null when it has the room to itself.
     * Touching is fine. A grow can go in on the day the reset before it
     * finishes (as Straight after can), and its own reset can finish on the
     * day the next one goes in.
     *
     * @param list<array<string, mixed>> $busy from busy()
     * @return array<string, mixed>|null
     */
    public static function sharing(array $busy, string $in, string $out): ?array
    {
        foreach ($busy as $span) {
            if ($in < $span['end'] && $span['start'] < $out) {
                return $span;
            }
        }
        return null;
    }

    /**
     * The first day from $from that a grow $days long (transplant to room
     * reset) has the room to itself: $from, or the day after one of the
     * room resets.
     *
     * @param list<array<string, mixed>> $busy from busy()
     */
    public static function firstFit(array $busy, string $from, int $days): string
    {
        $tries = [$from];
        foreach ($busy as $span) {
            $tries[] = max($from, Dates::addDays($span['end'], 1));
        }
        sort($tries);
        foreach ($tries as $in) {
            if (self::sharing($busy, $in, Dates::addDays($in, max(1, $days))) === null) {
                return $in;
            }
        }
        return $from; // never reached, as the room is free after its last reset
    }

    /**
     * Why a grow in $roomName from $in to $out can't go in, naming the
     * cultivars in the way by their batch IDs, and the first day it can (with
     * what it would follow, when that's a later grow than the one in the
     * way), or null when the room is free for it. js/pistil.js says the same
     * while the date is picked, and the tests check both say it alike.
     *
     * @param list<array<string, mixed>> $busy from busy()
     */
    public static function clash(array $busy, string $roomName, string $in, string $out, string $today): ?string
    {
        $span = self::sharing($busy, $in, $out);
        if ($span === null) {
            return null;
        }
        $fitDay = self::firstFit($busy, $in, Dates::diff($in, $out));
        $follows = '';
        foreach ($busy as $before) {
            if (Dates::addDays($before['end'], 1) === $fitDay) {
                $follows = $before['code'] === $span['code'] ? '' : ', after ' . $before['cultivars'];
            }
        }
        $fit = ' The first day it can go in is ' . Dates::shortWithYear($fitDay, $today) . $follows . '.';
        if ($span['start'] <= $in) {
            return $span['cultivars'] . ($span['many'] ? ' are' : ' is') . ' in ' . $roomName . ' until the room reset on '
                . Dates::shortWithYear($span['end'], $today) . ", so this grow can't go in on " . Dates::shortWithYear($in, $today) . '.' . $fit;
        }
        return 'This grow would still be in ' . $roomName . ' on ' . Dates::shortWithYear($span['start'], $today)
            . ', when ' . $span['cultivars'] . ($span['many'] ? ' go' : ' goes') . ' in.' . $fit;
    }

    /**
     * Split $left square metres evenly between $count cultivars, in tenths
     * of a square metre, so the shares never add up to more than the room
     * has. The first ones take any tenth left over: 19 between 3 is 6.4,
     * 6.3 and 6.3. Nothing left gives shares of 0.
     *
     * @return list<float>
     */
    public static function shares(float $left, int $count): array
    {
        $tenths = max(0, (int) floor($left * 10 + 1e-6));
        $each = intdiv($tenths, $count);
        $over = $tenths % $count;
        $shares = [];
        for ($n = 0; $n < $count; $n++) {
            $shares[] = ($each + ($n < $over ? 1 : 0)) / 10.0;
        }
        return $shares;
    }

    /**
     * Save a plan. Returns the new grow's id.
     *
     * @throws UserError when the plan has something to fix
     */
    public static function save(\PDO $pdo, array $input, string $user): int
    {
        return Db::transaction($pdo, static function () use ($pdo, $input, $user): int {
            // Draft inside the transaction, so the room's last grow can't change under it
            $draft = self::draft($pdo, $input);
            if ($draft['errors'] !== []) {
                throw new UserError(implode(' ', $draft['errors']));
            }
            $room = $draft['room'];
            $now = Clock::stamp();
            $number = Grows::nextNumber($pdo, (int) $room['id']);
            $growId = Db::insert($pdo, 'grows', [
                'room_id' => $room['id'],
                'code' => $room['name'] . ' #' . $number,
                'number' => $number,
                'canopy_m2' => $room['canopy_m2'],
                'reset_days' => $room['reset_days'],
                'vege_days' => $draft['vege_days'],
                'notes' => $draft['notes'],
                'created_at' => $now,
                'created_by' => $user,
                'updated_at' => $now,
            ]);
            $cultivarIds = [];
            foreach ($draft['rows'] as $index => $row) {
                $c = $row['cultivar'];
                $cultivarIds[$index] = Db::insert($pdo, 'grow_cultivars', [
                    'grow_id' => $growId,
                    'cultivar_id' => $row['cultivar_id'],
                    'name' => $c['name'],
                    'batch_id' => $row['batch_id'],
                    'batch_custom' => $row['batch_custom'],
                    'canopy_m2' => $row['canopy_m2'],
                    'plants_per_m2' => $row['plants_per_m2'],
                    'plants' => $row['plants'],
                    'clone_extra_pct' => $row['clone_extra_pct'],
                    'clones' => $row['clones'],
                    'rooting_days' => $c['rooting_days'],
                    'flower_days' => $c['flower_days'],
                    'dry_days' => $c['dry_days'],
                    'fade_days' => $c['fade_days'],
                    'sort_order' => $index,
                ]);
            }
            // Insert anchors before what hangs off them (the database checks
            // every anchor exists), swapping the draft's stand-in ids for real ones
            $realId = [];
            foreach ($draft['checkpoints'] as $c) {
                $realId[$c['id']] = Db::insert($pdo, 'checkpoints', [
                    'grow_id' => $growId,
                    'grow_cultivar_id' => $c['row'] === null ? null : $cultivarIds[$c['row']],
                    'kind' => $c['kind'],
                    'name' => $c['name'],
                    'anchor_rule' => $c['anchor_rule'],
                    'anchor_id' => $c['anchor_id'] === null ? null : ($c['anchor_id'] < 0 ? $realId[$c['anchor_id']] : $c['anchor_id']),
                    'offset_days' => $c['offset_days'],
                    'planned_date' => $c['planned_date'],
                    'baseline_date' => $c['planned_date'],
                    'sort_order' => self::KIND_ORDER[$c['kind']],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            Events::log($pdo, 'grow.planned', $growId, "grow:$growId", ['plants' => $draft['plants']], $user);
            return $growId;
        });
    }

    /**
     * Every checkpoint of the draft with its date, in the order they can be
     * saved in (anchors first). Ids are negative stand-ins until saved, and
     * 'row' says which cultivar a checkpoint belongs to (null for the room).
     *
     * @return list<array<string, mixed>>
     */
    private static function layOut(\PDO $pdo, array $draft): array
    {
        $room = $draft['room'];
        $schedule = Schedule::forRoom($pdo, (int) $room['id']);
        $nextId = -1;
        $made = [];
        $add = static function (array $c) use (&$nextId, &$made, $schedule): int {
            $c['id'] = $nextId--;
            $c['grow_id'] = -1;
            $c += ['anchor_id' => null, 'offset_days' => 0, 'row' => null, 'cultivar_name' => null];
            $schedule->add($c);
            $made[$c['id']] = $c;
            return $c['id'];
        };

        if ($draft['start'] === 'after') {
            $transplant = $add(['kind' => 'transplant', 'name' => 'Transplant', 'anchor_rule' => 'checkpoint', 'anchor_id' => (int) $draft['after']['reset_id'], 'offset_days' => $draft['same_day'] ? 0 : 1]);
        } else {
            $transplant = $add(['kind' => 'transplant', 'name' => 'Transplant', 'anchor_rule' => 'fixed', 'planned_date' => $draft['start_date']]);
        }
        $flip = $add(['kind' => 'flip', 'name' => 'Flip to flower', 'anchor_rule' => 'checkpoint', 'anchor_id' => $transplant, 'offset_days' => $draft['vege_days']]);

        $fadeName = 'Start ' . Settings::get($pdo, 'fade_label');
        foreach ($draft['rows'] as $index => $row) {
            $c = $row['cultivar'];
            $own = ['row' => $index, 'cultivar_name' => $row['name']];
            $clone = $add($own + ['kind' => 'clone', 'name' => 'Take clones', 'anchor_rule' => 'checkpoint', 'anchor_id' => $transplant, 'offset_days' => -(int) $c['rooting_days']]);
            $harvest = $add($own + ['kind' => 'harvest', 'name' => 'Harvest', 'anchor_rule' => 'checkpoint', 'anchor_id' => $flip, 'offset_days' => (int) $c['flower_days']]);
            if ((int) $c['fade_days'] > 0) {
                $add($own + ['kind' => 'fade', 'name' => $fadeName, 'anchor_rule' => 'checkpoint', 'anchor_id' => $harvest, 'offset_days' => -(int) $c['fade_days']]);
            }
            $add($own + ['kind' => 'dry', 'name' => 'Dry finished', 'anchor_rule' => 'checkpoint', 'anchor_id' => $harvest, 'offset_days' => (int) $c['dry_days']]);
            $anchors = ['clone' => $clone, 'transplant' => $transplant, 'flip' => $flip, 'harvest' => $harvest];
            foreach ($row['extras'] as $extra) {
                $add($own + ['kind' => 'extra', 'name' => $extra['name'], 'anchor_rule' => 'checkpoint', 'anchor_id' => $anchors[$extra['anchor']], 'offset_days' => (int) $extra['offset_days']]);
            }
        }
        $add(['kind' => 'reset', 'name' => 'Room reset done', 'anchor_rule' => 'last_harvest', 'offset_days' => (int) $room['reset_days']]);

        $schedule->recompute();
        $ordered = [];
        foreach ($schedule->order() as $id) {
            if ($id < 0) {
                $checkpoint = $made[$id];
                $checkpoint['planned_date'] = $schedule->date($id);
                $ordered[] = $checkpoint;
            }
        }
        return $ordered;
    }

    /**
     * Each row's batch ID: as typed, or made from the format and the date
     * the Settings page picks (its clones, or going into the room), with -2
     * and so on added when another batch has it.
     *
     * @return list<array<string, mixed>> the rows with batch_id and batch_custom
     */
    private static function batchIds(\PDO $pdo, array $draft): array
    {
        $format = Settings::get($pdo, 'batch_format');
        $which = Settings::get($pdo, 'batch_date');
        $number = Grows::nextNumber($pdo, (int) $draft['room']['id']);
        $rows = $draft['rows'];
        $taken = array_values(array_filter(array_column($rows, 'batch_typed')));
        foreach ($rows as $index => &$row) {
            if ($row['batch_typed'] !== '') {
                $row['batch_id'] = $row['batch_typed'];
                $row['batch_custom'] = 1;
                continue;
            }
            $date = null;
            foreach ($draft['checkpoints'] as $c) {
                if (($which === 'transplant' && $c['kind'] === 'transplant') || ($which !== 'transplant' && $c['kind'] === 'clone' && $c['row'] === $index)) {
                    $date = $c['planned_date'];
                }
            }
            $row['batch_id'] = Batches::unique($pdo, Batches::format($format, (string) $date, $row['name'], $draft['room']['name'], $number, (string) ($row['cultivar']['abbreviation'] ?? '')), null, $taken);
            $row['batch_custom'] = 0;
            $taken[] = $row['batch_id'];
        }
        return $rows;
    }

    /**
     * The draft's checkpoints in date order, for showing.
     *
     * @return list<array<string, mixed>>
     */
    public static function byDate(array $checkpoints): array
    {
        usort($checkpoints, static fn (array $a, array $b): int =>
            [$a['planned_date'], self::KIND_ORDER[$a['kind']], $a['row'] ?? -1, -$a['id']]
            <=> [$b['planned_date'], self::KIND_ORDER[$b['kind']], $b['row'] ?? -1, -$b['id']]);
        return $checkpoints;
    }
}
