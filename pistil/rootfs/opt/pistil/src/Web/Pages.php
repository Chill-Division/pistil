<?php

declare(strict_types=1);

namespace Pistil\Web;

use Pistil\Checkpoints;
use Pistil\Climate;
use Pistil\Clock;
use Pistil\Config;
use Pistil\Cultivars;
use Pistil\Db;
use Pistil\Events;
use Pistil\Grows;
use Pistil\HaSensors;
use Pistil\HomeAssistant;
use Pistil\Overview;
use Pistil\Photos;
use Pistil\Planner;
use Pistil\Rooms;
use Pistil\Settings;
use Pistil\Stage;

/**
 * The pages people look at (GET requests). Each gathers what its template
 * needs and hands it over. Changing anything happens in Actions.
 */
final class Pages
{
    /** The messages a page shows after a form, by the ok= code Actions sends. */
    private const MESSAGES = [
        'done' => 'Ticked off.',
        'reopened' => 'Un-ticked. It stays on the day it was done.',
        'moved' => 'Date changed.',
        'added' => 'Checkpoint added.',
        'deleted' => 'Checkpoint deleted.',
        'room-saved' => 'Room saved.',
        'room-retired' => 'Room retired. Its past grows are kept.',
        'room-restored' => 'Room back in use.',
        'cultivar-saved' => 'Cultivar saved.',
        'cultivar-retired' => 'Cultivar retired. Grows already planned keep it.',
        'cultivar-restored' => 'Cultivar back in the library.',
        'planned' => 'Grow planned.',
        'cancelled' => 'Grow cancelled.',
        'notes' => 'Notes saved.',
        'photo-deleted' => 'Photo deleted.',
        'caption' => 'Caption saved.',
        'settings' => 'Settings saved.',
        'sent' => 'Sent to Home Assistant.',
        'caught-up' => 'Caught up.',
        'batch' => 'Batch ID saved.',
    ];

    public static function handle(\PDO $pdo, string $page): void
    {
        View::share('message', self::message());
        switch ($page) {
            case 'today':
                self::today($pdo);
                return;
            case 'rooms':
                self::rooms($pdo);
                return;
            case 'room':
                self::room($pdo, Http::getInt('id'));
                return;
            case 'room-edit':
                self::roomEdit($pdo, Http::getInt('id'));
                return;
            case 'grow':
                self::grow($pdo, Http::getInt('id'));
                return;
            case 'plan':
                self::plan($pdo, ['room_id' => Http::getInt('room')]);
                return;
            case 'cultivars':
                self::cultivars($pdo);
                return;
            case 'cultivar-edit':
                self::cultivarEdit($pdo, Http::getInt('id'));
                return;
            case 'checkpoint':
                self::checkpoint($pdo, Http::getInt('id'));
                return;
            case 'photos':
                self::photos($pdo, Http::getInt('grow'));
                return;
            case 'photo':
                self::photo($pdo, Http::getInt('id'), Http::get('s') === 't');
                return;
            case 'settings':
                self::settings($pdo);
                return;
            case 'whats-new':
                self::whatsNew();
                return;
            case 'logs':
                self::logs(Http::get('show') === 'problems');
                return;
            case 'logs-download':
                self::logsDownload();
                return;
            default:
                throw new NotFound("There's no page called that.");
        }
    }

    public static function today(\PDO $pdo): void
    {
        $today = Clock::today();
        $open = Checkpoints::upcoming($pdo, $today, 14);
        $now = array_values(array_filter($open, static fn (array $c): bool => $c['planned_date'] <= $today));
        $soon = array_values(array_filter($open, static fn (array $c): bool => $c['planned_date'] > $today));
        View::page('today', [
            'title' => 'Today',
            'nav' => 'today',
            'needsDoing' => $now,
            'comingUp' => $soon,
            'rooms' => Overview::rooms($pdo, $today),
            'hasCultivars' => Cultivars::all($pdo) !== [],
        ]);
    }

    public static function rooms(\PDO $pdo): void
    {
        View::page('rooms', [
            'title' => 'Rooms',
            'nav' => 'rooms',
            'rooms' => Overview::rooms($pdo, Clock::today()),
            'retired' => array_values(array_filter(Rooms::all($pdo, true), static fn (array $r): bool => $r['retired_at'] !== null)),
        ]);
    }

    public static function room(\PDO $pdo, int $id): void
    {
        $room = Rooms::find($pdo, $id);
        if ($room === null) {
            throw new NotFound("That room doesn't exist.");
        }
        $today = Clock::today();
        $grows = Grows::forRoom($pdo, $id);
        $stages = [];
        foreach ($grows as $grow) {
            $stages[$grow['id']] = Stage::of($grow, Checkpoints::forGrow($pdo, (int) $grow['id']), $today);
        }
        View::page('room', [
            'title' => $room['name'],
            'nav' => 'rooms',
            'room' => $room,
            'overview' => Overview::room($pdo, $room, $today),
            'grows' => $grows,
            'stages' => $stages,
            'sensors' => Rooms::sensors($pdo, $id),
            'upcoming' => Checkpoints::upcoming($pdo, $today, 21, $id),
            'climate' => Climate::days($pdo, $id, null, null, 14),
        ]);
    }

    /** @param array<string, mixed>|null $values what was typed, when showing the form again with an error */
    public static function roomEdit(\PDO $pdo, int $id, ?array $values = null, ?array $sensors = null, string $error = ''): void
    {
        $room = $id > 0 ? Rooms::find($pdo, $id) : Rooms::blank($pdo);
        if ($room === null) {
            throw new NotFound("That room doesn't exist.");
        }
        $ha = HomeAssistant::fromConfig();
        $states = $ha ? $ha->states() : null;
        View::page('room_edit', [
            'title' => $id > 0 ? 'Edit ' . $room['name'] : 'Add a room',
            'nav' => 'rooms',
            'room' => array_merge($room, $values ?? []),
            'sensors' => $sensors ?? ($id > 0 ? Rooms::sensors($pdo, $id) : array_fill_keys(Rooms::MEASURES, [])),
            'entities' => $states === null ? null : EntityPicker::group($states),
            'haError' => $ha !== null && $states === null,
            'error' => $error,
        ], $error === '' ? 200 : 400);
    }

    public static function grow(\PDO $pdo, int $id, string $error = ''): void
    {
        $grow = Grows::find($pdo, $id);
        if ($grow === null) {
            throw new NotFound("That grow doesn't exist.");
        }
        $today = Clock::today();
        $checkpoints = Checkpoints::forGrow($pdo, $id);
        $photos = Photos::forGrow($pdo, $id);
        $climate = $grow['start_date'] === null ? [] : Climate::days($pdo, (int) $grow['room_id'], $grow['start_date'], $grow['end_date'] ?? $today);
        View::page('grow', [
            'title' => $grow['code'],
            'nav' => 'rooms',
            'grow' => $grow,
            'stage' => Stage::of($grow, $checkpoints, $today),
            'checkpoints' => $checkpoints,
            'cultivars' => Grows::cultivars($pdo, $id),
            'photos' => $photos,
            'climate' => $climate,
            'events' => Events::forGrow($pdo, $id, 50),
            'finished' => $grow['end_done'] !== null,
            'batchDate' => Settings::get($pdo, 'batch_date'),
            'error' => $error,
        ], $error === '' ? 200 : 400);
    }

    /** @param array<string, mixed> $input the plan form, or just a room to start with */
    public static function plan(\PDO $pdo, array $input, ?array $draft = null, string $error = ''): void
    {
        $rooms = Rooms::all($pdo);
        $cultivars = Cultivars::all($pdo);
        if ($draft === null && (int) ($input['room_id'] ?? 0) === 0 && count($rooms) === 1) {
            $input['room_id'] = $rooms[0]['id'];
        }
        $draft ??= (int) ($input['room_id'] ?? 0) > 0 ? Planner::draft($pdo, $input + ['rows' => []]) : null;
        // Each room's grows, so the form can follow whichever room is picked:
        // what Straight after follows, the first free day, and when it's taken
        $times = [];
        foreach ($rooms as $room) {
            $busy = Planner::busy($pdo, (int) $room['id']);
            $times[(int) $room['id']] = [
                'busy' => $busy,
                'next_free' => Planner::nextFree($busy, Clock::today()),
                'after' => Grows::lastInRoom($pdo, (int) $room['id']),
            ];
        }
        View::page('plan', [
            'title' => 'Plan a grow',
            'nav' => 'rooms',
            'input' => $input,
            'draft' => $draft,
            'rooms' => $rooms,
            'times' => $times,
            'cultivars' => $cultivars,
            'error' => $error,
        ], $error === '' ? 200 : 400);
    }

    public static function cultivars(\PDO $pdo): void
    {
        $all = Cultivars::all($pdo, true);
        $extras = [];
        foreach ($all as $c) {
            $extras[$c['id']] = Cultivars::extras($pdo, (int) $c['id']);
        }
        View::page('cultivars', [
            'title' => 'Cultivars',
            'nav' => 'cultivars',
            'cultivars' => array_values(array_filter($all, static fn (array $c): bool => $c['retired_at'] === null)),
            'retired' => array_values(array_filter($all, static fn (array $c): bool => $c['retired_at'] !== null)),
            'extras' => $extras,
            'fadeLabel' => Settings::get($pdo, 'fade_label'),
        ]);
    }

    public static function cultivarEdit(\PDO $pdo, int $id, ?array $values = null, ?array $extras = null, string $error = ''): void
    {
        if ($id > 0) {
            $cultivar = Cultivars::find($pdo, $id);
            if ($cultivar === null) {
                throw new NotFound("That cultivar doesn't exist.");
            }
            $cultivar['extras'] = array_map([Cultivars::class, 'extraForForm'], Cultivars::extras($pdo, $id));
        } else {
            $cultivar = Cultivars::blank($pdo);
        }
        if ($values !== null) {
            $cultivar = array_merge($cultivar, $values);
        }
        if ($extras !== null) {
            $cultivar['extras'] = $extras;
        }
        View::page('cultivar_edit', [
            'title' => $id > 0 ? 'Edit ' . $cultivar['name'] : 'Add a cultivar',
            'nav' => 'cultivars',
            'cultivar' => $cultivar,
            'fadeLabel' => Settings::get($pdo, 'fade_label'),
            'error' => $error,
        ], $error === '' ? 200 : 400);
    }

    public static function checkpoint(\PDO $pdo, int $id, string $error = ''): void
    {
        $c = Checkpoints::find($pdo, $id);
        if ($c === null) {
            throw new NotFound("That checkpoint doesn't exist any more.");
        }
        $all = Checkpoints::forGrow($pdo, (int) $c['grow_id']);
        $anchor = null;
        foreach ($all as $other) {
            if ((int) $other['id'] === (int) $c['anchor_id']) {
                $anchor = $other;
            }
        }
        View::page('checkpoint', [
            'title' => \Pistil\Labels::checkpoint($c),
            'nav' => 'rooms',
            'c' => $c,
            'anchor' => $anchor,
            'back' => Http::back(url('grow', ['id' => $c['grow_id']])),
            'error' => $error,
        ], $error === '' ? 200 : 400);
    }

    public static function photos(\PDO $pdo, int $growId): void
    {
        $grow = Grows::find($pdo, $growId);
        if ($grow === null) {
            throw new NotFound("That grow doesn't exist.");
        }
        $checkpoints = Checkpoints::forGrow($pdo, $growId);
        $byDay = [];
        foreach (array_reverse(Photos::forGrow($pdo, $growId)) as $photo) {
            $byDay[substr($photo['taken_at'], 0, 10)][] = $photo;
        }
        View::page('photos', [
            'title' => 'Photos of ' . $grow['code'],
            'nav' => 'rooms',
            'grow' => $grow,
            'byDay' => $byDay,
            'checkpoints' => $checkpoints,
            'cultivars' => Grows::cultivars($pdo, $growId),
            'others' => self::otherGrowsWithPhotos($pdo, $grow),
        ]);
    }

    /** A photo or its thumbnail. They never change, so the browser keeps them. */
    public static function photo(\PDO $pdo, int $id, bool $thumb): void
    {
        $photo = Photos::find($pdo, $id);
        $path = $photo === null ? null : Photos::path($photo, $thumb);
        if ($path === null || !is_file($path)) {
            http_response_code(404);
            header('Content-Type: text/plain');
            echo 'No such photo';
            return;
        }
        $etag = '"' . md5($path . filesize($path)) . '"';
        header('Cache-Control: private, max-age=31536000, immutable');
        header('ETag: ' . $etag);
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            http_response_code(304);
            return;
        }
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="pistil-' . $id . ($thumb ? '-thumb' : '') . '.jpg"');
        readfile($path);
    }

    public static function settings(\PDO $pdo, string $error = ''): void
    {
        $ha = HomeAssistant::fromConfig();
        $entities = HaSensors::build($pdo, Clock::today());
        $dbBytes = 0;
        foreach (['', '-wal'] as $suffix) {
            $dbBytes += is_file(Config::dbPath() . $suffix) ? (int) filesize(Config::dbPath() . $suffix) : 0;
        }
        // The batch ID hint box shows what each part gives for a real cultivar
        // and room where there are some: one with an abbreviation first
        $cultivars = Cultivars::all($pdo);
        usort($cultivars, static fn (array $a, array $b): int => ($a['abbreviation'] === '') <=> ($b['abbreviation'] === ''));
        $rooms = Rooms::all($pdo);
        $sample = [
            'name' => $cultivars[0]['name'] ?? 'Cultivar A',
            'abbreviation' => $cultivars === [] ? 'CA' : (string) $cultivars[0]['abbreviation'],
            'room' => $rooms[0]['name'] ?? 'GR1',
            'grow' => $rooms === [] ? 1 : Grows::nextNumber($pdo, (int) $rooms[0]['id']),
        ];
        $gives = static fn (string $format): string => \Pistil\Batches::format($format, Clock::today(), $sample['name'], $sample['room'], $sample['grow'], $sample['abbreviation']);
        $tokens = [];
        foreach (\Pistil\Batches::TOKENS as $token => $meaning) {
            $tokens[] = ['token' => $token, 'meaning' => $meaning, 'gives' => $gives($token)];
        }
        $cards = [];
        foreach (array_keys(HaSensors::CARD_LOOKS) as $look) {
            $cards[$look] = HaSensors::dashboardCard($look);
        }
        View::page('settings', [
            'example' => $gives(Settings::get($pdo, 'batch_format')),
            'sample' => $sample,
            'tokens' => $tokens,
            'cards' => $cards,
            'title' => 'Settings',
            'nav' => 'settings',
            'settings' => Settings::all($pdo),
            'connected' => $ha !== null,
            'sentAt' => Settings::meta($pdo, 'ok_sensors'),
            'sensorError' => Settings::meta($pdo, 'error_sensors', ''),
            'climateAt' => Settings::meta($pdo, 'ok_climate'),
            'climateError' => Settings::meta($pdo, 'error_climate', ''),
            'entities' => $entities,
            'photos' => Photos::totals($pdo),
            'problems' => \Pistil\Log::recent(5, 'warning'),
            'dbBytes' => $dbBytes,
            'error' => $error,
        ], $error === '' ? 200 : 400);
    }

    /** The log, newest first: everything, or just warnings and errors. */
    public static function logs(bool $problemsOnly): void
    {
        View::page('logs', [
            'title' => 'Log',
            'nav' => 'settings',
            'entries' => \Pistil\Log::recent(500, $problemsOnly ? 'warning' : null),
            'problemsOnly' => $problemsOnly,
        ]);
    }

    /** The whole log as a text file, to send to support. */
    public static function logsDownload(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="pistil-log-' . Clock::now()->format('Y-m-d-Hi') . '.txt"');
        header('Cache-Control: no-store');
        echo \Pistil\Log::export();
    }

    public static function whatsNew(): void
    {
        View::page('whats_new', ['title' => "What's new", 'nav' => 'settings', 'changelog' => Markdown::simple(\Pistil\WhatsNew::changelog())]);
    }

    /** The message for ?ok=, with how many dates moved when that's given. */
    private static function message(): string
    {
        $code = Http::get('ok');
        $text = self::MESSAGES[$code] ?? '';
        $moved = Http::getInt('n');
        if ($code === 'caught-up') {
            return 'Ticked off ' . plural($moved, 'checkpoint', 'checkpoints') . ' on the days they were planned.';
        }
        if ($code === 'settings' && $moved > 0) {
            return 'Settings saved, and ' . plural($moved, 'planned batch ID', 'planned batch IDs') . ' now follow the new format.';
        }
        if ($text !== '' && $moved > 0) {
            $text = rtrim($text, '.') . ', and ' . plural($moved, 'checkpoint', 'checkpoints') . ' after it moved too.';
        }
        return $text;
    }

    /**
     * Earlier grows of the same cultivars that have photos, to look back on.
     *
     * @return list<array<string, mixed>>
     */
    private static function otherGrowsWithPhotos(\PDO $pdo, array $grow): array
    {
        return Db::all($pdo, 'SELECT DISTINCT g.id, g.code, r.name AS room_name, COUNT(DISTINCT p.id) AS photos
              FROM grows g
              JOIN rooms r ON r.id = g.room_id
              JOIN photos p ON p.grow_id = g.id
              JOIN grow_cultivars gc ON gc.grow_id = g.id
             WHERE g.id != ? AND gc.cultivar_id IN (SELECT cultivar_id FROM grow_cultivars WHERE grow_id = ?)
             GROUP BY g.id ORDER BY g.id DESC LIMIT 12', [$grow['id'], $grow['id']]);
    }

}
