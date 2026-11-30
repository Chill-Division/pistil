<?php

declare(strict_types=1);

namespace Pistil\Web;

use Pistil\Batches;
use Pistil\Checkpoints;
use Pistil\Clock;
use Pistil\Cultivars;
use Pistil\Dates;
use Pistil\Grows;
use Pistil\HaSensors;
use Pistil\HomeAssistant;
use Pistil\Input;
use Pistil\Log;
use Pistil\Photos;
use Pistil\Planner;
use Pistil\Rooms;
use Pistil\Schedule;
use Pistil\Settings;
use Pistil\UserError;
use Pistil\Worker;

/**
 * Everything that changes something (POST requests). Each action checks,
 * does it, marks the Home Assistant entities to be sent again, and goes to
 * a page with a message. A form that needs fixing is shown again with what
 * was typed and what's wrong.
 */
final class Actions
{
    public static function handle(\PDO $pdo, string $action): void
    {
        $user = Http::user();
        switch ($action) {
            case 'room-save':
                self::roomSave($pdo);
                break;
            case 'room-retire':
                Rooms::retire($pdo, Http::postInt('id'));
                Http::redirect(Http::withMessage(url('rooms'), 'room-retired'));
                break;
            case 'room-restore':
                Rooms::restore($pdo, Http::postInt('id'));
                Http::redirect(Http::withMessage(url('room', ['id' => Http::postInt('id')]), 'room-restored'));
                break;
            case 'cultivar-save':
                self::cultivarSave($pdo);
                break;
            case 'cultivar-retire':
                Cultivars::retire($pdo, Http::postInt('id'));
                Http::redirect(Http::withMessage(url('cultivars'), 'cultivar-retired'));
                break;
            case 'cultivar-restore':
                Cultivars::restore($pdo, Http::postInt('id'));
                Http::redirect(Http::withMessage(url('cultivars'), 'cultivar-restored'));
                break;
            case 'plan-save':
                self::planSave($pdo, $user);
                break;
            case 'grow-cancel':
                Grows::cancel($pdo, Http::postInt('id'), $user);
                Http::redirect(Http::withMessage(url('grow', ['id' => Http::postInt('id')]), 'cancelled'));
                break;
            case 'grow-notes':
                Grows::saveNotes($pdo, Http::postInt('id'), Http::post('notes'), $user);
                Http::redirect(Http::withMessage(url('grow', ['id' => Http::postInt('id')]), 'notes') . '#notes');
                break;
            case 'checkpoint-done':
            case 'checkpoint-move':
                self::checkpointDate($pdo, $action, $user);
                break;
            case 'checkpoint-reopen':
                Checkpoints::reopen($pdo, Http::postInt('id'), $user);
                Http::redirect(Http::withMessage(Http::back(url('today')), 'reopened'));
                break;
            case 'batch-rename':
                self::batchRename($pdo, $user);
                break;
            case 'batch-use-format':
                Batches::useFormat($pdo, Http::postInt('id'), $user);
                Http::redirect(Http::withMessage(url('grow', ['id' => Http::postInt('grow_id')]), 'batch') . '#batches');
                break;
            case 'grow-catch-up':
                $caught = Checkpoints::catchUp($pdo, Http::postInt('id'), $user);
                Http::redirect(Http::withMessage(url('grow', ['id' => Http::postInt('id')]), 'caught-up', ['n' => $caught]));
                break;
            case 'checkpoint-add':
                self::checkpointAdd($pdo, $user);
                break;
            case 'checkpoint-delete':
                $c = Checkpoints::find($pdo, Http::postInt('id'));
                Checkpoints::deleteExtra($pdo, Http::postInt('id'), $user);
                Http::redirect(Http::withMessage(url('grow', ['id' => $c['grow_id'] ?? 0]), 'deleted'));
                break;
            case 'photo-upload':
                self::photoUpload($pdo, $user);
                return; // answers with JSON, and changes nothing Home Assistant shows
            case 'whats-new-seen':
                // js/pistil.js: the What's new pop-up was closed, so it's seen, for everyone here
                Http::json(['ok' => \Pistil\WhatsNew::markSeen($pdo, Http::post('version'))]);
                return;
            case 'photo-upload-failed':
                // js/photos.js: a photo was turned away before it reached PISTIL
                $status = Http::postInt('status');
                Log::warning("A photo from a phone didn't reach PISTIL. Something on the way answered " . $status . '.', [
                    'answered' => trim($status . ' ' . substr(preg_replace('/[^A-Za-z0-9 .,()-]/', '', Http::post('status_text')) ?? '', 0, 60)),
                    'bytes' => Http::postInt('bytes'),
                    'seconds' => Http::postInt('seconds'),
                ]);
                Http::json(['ok' => true]);
                return;
            case 'photo-caption':
                Photos::setCaption($pdo, Http::postInt('id'), Http::post('caption'));
                Http::redirect(Http::withMessage(Http::back(url('today')), 'caption'));
                return;
            case 'photo-delete':
                $photo = Photos::find($pdo, Http::postInt('id'));
                Photos::delete($pdo, Http::postInt('id'), $user);
                Http::redirect(Http::withMessage(url('photos', ['grow' => $photo['grow_id'] ?? 0]), 'photo-deleted'));
                return;
            case 'settings-save':
                self::settingsSave($pdo);
                break;
            case 'ha-push':
                self::haPush($pdo);
                return;
            default:
                throw new NotFound("PISTIL doesn't know how to do that.");
        }
        Worker::markStale($pdo);
    }

    private static function roomSave(\PDO $pdo): void
    {
        $id = Http::postInt('id');
        $sensors = [];
        foreach (Rooms::MEASURES as $measure) {
            $picked = Http::postArray('sensors')[$measure] ?? [];
            $sensors[$measure] = is_array($picked) ? array_map('strval', $picked) : preg_split('/[\s,]+/', (string) $picked);
        }
        $fields = ['name', 'canopy_m2', 'reset_days', 'light_entity', 'lights_on', 'vege_hours', 'flower_hours'];
        $values = array_intersect_key($_POST, array_flip($fields));
        try {
            $saved = Rooms::save($pdo, $values, $sensors, $id > 0 ? $id : null);
        } catch (UserError $e) {
            Pages::roomEdit($pdo, $id, $values, $sensors, $e->getMessage());
            return;
        }
        Http::redirect(Http::withMessage(url('room', ['id' => $saved]), 'room-saved'));
    }

    private static function cultivarSave(\PDO $pdo): void
    {
        $id = Http::postInt('id');
        $fields = ['name', 'abbreviation', 'notes', 'rooting_days', 'vege_days', 'flower_days', 'dry_days', 'plants_per_m2', 'clone_extra_pct', 'fade_days'];
        $values = array_intersect_key($_POST, array_flip($fields));
        $extras = array_values(array_filter(Http::postArray('extras'), 'is_array'));
        try {
            Cultivars::save($pdo, $values, $extras, $id > 0 ? $id : null);
        } catch (UserError $e) {
            Pages::cultivarEdit($pdo, $id, $values, $extras, $e->getMessage());
            return;
        }
        Http::redirect(Http::withMessage(url('cultivars'), 'cultivar-saved'));
    }

    private static function planSave(\PDO $pdo, string $user): void
    {
        $input = [
            'room_id' => Http::postInt('room_id'),
            'start' => Http::post('start'),
            'start_date' => Http::post('start_date'),
            'same_day' => Http::post('same_day') === '1',
            'vege_days' => Http::post('vege_days'),
            'rows' => array_values(array_filter(Http::postArray('rows'), 'is_array')),
            'notes' => Http::post('notes'),
        ];
        if (Http::post('go') !== 'save') {
            // "Show the dates": the plan with its dates, nothing saved
            $draft = Planner::draft($pdo, $input);
            Pages::plan($pdo, $input, $draft, '');
            return;
        }
        try {
            $growId = Planner::save($pdo, $input, $user);
        } catch (UserError $e) {
            Pages::plan($pdo, $input, Planner::draft($pdo, $input), $e->getMessage());
            return;
        }
        Http::redirect(Http::withMessage(url('grow', ['id' => $growId]), 'planned'));
    }

    /**
     * Ticking off or moving a checkpoint. When other checkpoints hang off it
     * and would move, and the form didn't say which way, show the choice
     * first (views/shift.php).
     */
    private static function checkpointDate(\PDO $pdo, string $action, string $user): void
    {
        $id = Http::postInt('id');
        $c = Checkpoints::find($pdo, $id);
        if ($c === null) {
            throw new UserError("That checkpoint doesn't exist any more.");
        }
        $done = $action === 'checkpoint-done';
        $date = trim(Http::post('date', $done ? Clock::today() : ''));
        $mode = Http::post('mode');
        $back = Http::back(url('grow', ['id' => $c['grow_id']]));
        if (!Dates::isDate($date)) {
            Pages::checkpoint($pdo, $id, $done ? 'Pick the day it was done.' : 'Pick the new date.');
            return;
        }
        // Checked before asking what moves, so nobody is asked about a change that can't happen
        if (($done || $c['done_at'] !== null) && $date > Clock::today()) {
            Pages::checkpoint($pdo, $id, $done
                ? "That day hasn't come yet. Tick it off on the day it's done."
                : "It's ticked off, so it can't be done on a day that hasn't come yet.");
            return;
        }

        if ($mode !== Schedule::MOVE && $mode !== Schedule::PIN) {
            if ($done && $c['done_at'] !== null) {
                throw new UserError(\Pistil\Labels::checkpoint($c) . ' is already ticked off.');
            }
            $preview = $date === $c['planned_date'] ? null : Checkpoints::preview($pdo, $id, $date);
            if ($preview !== null && $preview['choice']) {
                View::page('shift', [
                    'title' => $done ? 'Tick off ' . \Pistil\Labels::checkpoint($c) : 'Move ' . \Pistil\Labels::checkpoint($c),
                    'nav' => 'today',
                    'action' => $action,
                    'c' => $c,
                    'date' => $date,
                    'preview' => $preview,
                    'note' => Http::post('note'),
                    'back' => $back,
                ]);
                return;
            }
            $mode = Schedule::MOVE;
        }

        try {
            $changes = $done
                ? Checkpoints::complete($pdo, $id, $date, $mode, $user, Http::post('note'))
                : Checkpoints::move($pdo, $id, $date, $mode, $user);
        } catch (UserError $e) {
            Pages::checkpoint($pdo, $id, $e->getMessage());
            return;
        }
        $moved = count(array_diff_key($changes, [$id => true]));
        Http::redirect(Http::withMessage($back, $done ? 'done' : 'moved', $moved > 0 ? ['n' => $moved] : []));
    }

    /** A batch ID typed on the grow page. A taken or odd one comes back to fix. */
    private static function batchRename(\PDO $pdo, string $user): void
    {
        $growId = Http::postInt('grow_id');
        try {
            Batches::rename($pdo, Http::postInt('id'), Http::post('batch_id'), $user);
        } catch (UserError $e) {
            Pages::grow($pdo, $growId, $e->getMessage());
            return;
        }
        Http::redirect(Http::withMessage(url('grow', ['id' => $growId]), 'batch') . '#batches');
    }

    private static function checkpointAdd(\PDO $pdo, string $user): void
    {
        $growId = Http::postInt('grow_id');
        $days = Input::int(Http::post('days'), 0, 365);
        if ($days === null) {
            throw new UserError('Give the number of days, from 0 to 365.');
        }
        $offset = Http::post('direction') === 'before' ? -$days : $days;
        Checkpoints::addExtra($pdo, $growId, Http::post('name'), Http::postInt('anchor_id'), $offset, $user);
        Http::redirect(Http::withMessage(url('grow', ['id' => $growId]), 'added') . '#timeline');
    }

    /** A photo from js/photos.js, already shrunk on the phone. Answers with JSON. */
    private static function photoUpload(\PDO $pdo, string $user): void
    {
        $file = $_FILES['photo']['tmp_name'] ?? '';
        $thumb = $_FILES['thumb']['tmp_name'] ?? '';
        $uploadError = max((int) ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE), (int) ($_FILES['thumb']['error'] ?? UPLOAD_ERR_NO_FILE));
        try {
            if ($uploadError !== UPLOAD_ERR_OK) {
                throw new UserError($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE
                    ? 'The photo is too big. Take it again, or pick a smaller one.'
                    : "The photo didn't arrive. Try again.");
            }
            $cultivar = Http::postInt('grow_cultivar_id');
            $id = Photos::store($pdo, Http::postInt('grow_id'), $cultivar > 0 ? $cultivar : null, Http::post('taken_at'), Http::post('caption'), $user, (string) $file, (string) $thumb);
        } catch (UserError $e) {
            Http::json(['ok' => false, 'error' => $e->getMessage()], 400);
            return;
        }
        $photo = Photos::find($pdo, $id);
        Http::json([
            'ok' => true,
            'id' => $id,
            'thumb' => url('photo', ['id' => $id, 's' => 't']),
            'full' => url('photo', ['id' => $id]),
            'taken' => $photo['taken_at'],
            'message' => 'Photo added to ' . (Grows::find($pdo, (int) $photo['grow_id'])['code'] ?? 'the grow') . '.',
        ]);
    }

    private static function settingsSave(\PDO $pdo): void
    {
        $checks = [
            'rooting_days' => [0, 120], 'vege_days' => [0, 180], 'flower_days' => [1, 180], 'dry_days' => [0, 120],
            'fade_days' => [0, 60], 'defoliate_day' => [0, 180], 'reset_days' => [0, 60],
        ];
        $errors = [];
        $clean = [];
        foreach ($checks as $key => [$min, $max]) {
            $value = Input::int(Http::post($key), $min, $max);
            if ($value === null) {
                $errors[] = "Keep every number of days a whole number from $min to $max.";
                break;
            }
            $clean[$key] = (string) $value;
        }
        $perM2 = Input::number(Http::post('plants_per_m2'), 0, 100);
        if ($perM2 === null) {
            $errors[] = 'Plants per m² needs to be a number more than 0.';
        } else {
            $clean['plants_per_m2'] = Input::formatNumber($perM2);
        }
        $extraClones = Input::int(Http::post('clone_extra_pct'), 0, 200);
        if ($extraClones === null) {
            $errors[] = 'Extra clones needs to be a whole number from 0 to 200 percent.';
        } else {
            $clean['clone_extra_pct'] = (string) $extraClones;
        }
        $fade = Input::text(Http::post('fade_label'), 40);
        if ($fade === '') {
            $errors[] = 'Give the fade a name, like Athena Fade.';
        } else {
            $clean['fade_label'] = $fade;
        }
        $format = trim(Http::post('batch_format'));
        if (($formatError = Batches::checkFormat($format)) !== null) {
            $errors[] = $formatError;
        } else {
            $clean['batch_format'] = $format;
        }
        $clean['batch_date'] = array_key_exists(Http::post('batch_date'), Batches::DATES) ? Http::post('batch_date') : 'clone';
        if ($errors !== []) {
            Pages::settings($pdo, implode(' ', $errors));
            return;
        }
        $renamed = \Pistil\Db::transaction($pdo, static function () use ($pdo, $clean): int {
            foreach ($clean as $key => $value) {
                Settings::set($pdo, $key, $value);
            }
            // Batches that haven't started take the new format or date
            return Batches::refresh($pdo, null, Http::user());
        });
        Http::redirect(Http::withMessage(url('settings'), 'settings', $renamed > 0 ? ['n' => $renamed] : []));
    }

    /** Send the entities to Home Assistant now, from the Settings page. */
    private static function haPush(\PDO $pdo): void
    {
        $ha = HomeAssistant::fromConfig();
        if ($ha === null) {
            throw new UserError('PISTIL only talks to Home Assistant when it runs as a Home Assistant app.');
        }
        $result = HaSensors::push($pdo, $ha, Clock::today());
        if ($result['error'] !== '') {
            Settings::setMeta($pdo, 'error_sensors', $result['error']);
            Pages::settings($pdo, "That didn't reach Home Assistant. " . $result['error']);
            return;
        }
        Settings::setMeta($pdo, 'error_sensors', '');
        Settings::setMeta($pdo, 'ok_sensors', Clock::stamp());
        Settings::setMeta($pdo, 'ha_pushed_at', (string) Clock::now()->getTimestamp());
        Http::redirect(Http::withMessage(url('settings'), 'sent'));
    }
}
