<?php
/**
 * Plan a grow: the room, when it starts, vege length, and each cultivar's
 * share of the canopy. "Show the dates" lays every checkpoint out without
 * saving, and "Plan this grow" saves it. js/pistil.js keeps the canopy bar
 * and plant counts up to date as you type, and follows the room picked
 * (each room's option carries its grows, from Pages::plan's $times).
 */
use Pistil\Dates;
use Pistil\Input;
use Pistil\Labels;
use Pistil\Planner;

$room = $draft['room'] ?? null;
$roomId = (int) ($input['room_id'] ?? 0);
$after = $draft['after'] ?? null;
$start = $draft['start'] ?? ($after ? 'after' : 'date');
// The date starts at the room's first free day, and waits for a room
$startDate = (string) ($input['start_date'] ?? '');
if ($startDate === '' && $room !== null) {
    $startDate = $times[(int) $room['id']]['next_free'] ?? $today;
}
// What Straight after says for a room whose last grow is $grow
$afterText = static fn (array $grow): string => 'Straight after ' . $grow['code'] . ', the day after its room reset finishes ('
    . Dates::shortWithYear(Dates::addDays($grow['end_date'], 1), $today) . '). It moves if ' . $grow['code'] . ' does.';
$sameDayText = static fn (array $grow): string => 'Transplant on the last day of the reset (' . Dates::shortWithYear($grow['end_date'], $today)
    . ') instead. Only if the reset and transplanting both fit in that day.';
// When each room is taken (Planner::busy), for js/pistil.js to warn of a date that shares it
$busyJson = static fn (array $busy): string => (string) json_encode($busy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
$rows = array_values($input['rows'] ?? []);
while (count($rows) < Planner::MAX_CULTIVARS) {
    $rows[] = ['cultivar_id' => '', 'canopy_m2' => '', 'plants_per_m2' => ''];
}
// What a cultivar left without m² gets from the last "Show the dates", for its empty box
$filled = [];
foreach ($draft['rows'] ?? [] as $row) {
    if (!empty($row['fills']) && $row['canopy_m2'] !== null) {
        $filled[(int) $row['cultivar_id']] = Input::formatNumber((float) $row['canopy_m2']);
    }
}
$errors = $draft !== null && $error === '' && !isset($input['rows']) ? [] : ($draft['errors'] ?? []);
// The batch ID each cultivar would get, from the last "Show the dates"
$madeIds = [];
foreach ($draft['rows'] ?? [] as $row) {
    if (isset($row['batch_id']) && (int) ($row['batch_custom'] ?? 0) === 0) {
        $madeIds[(int) $row['cultivar_id']] = $row['batch_id'];
    }
}
?>
<header class="page-header">
    <span class="eyebrow">Plan</span>
    <h1>Plan a grow</h1>
    <p>Pick the room, when it starts and the cultivars. PISTIL lays out every checkpoint from the cultivars' beats.</p>
</header>

<?php if ($rooms === [] || $cultivars === []): ?>
<section class="panel empty-state">
    <div class="icon-tile"><?= icon('sprout') ?></div>
    <h2>First, a room and a cultivar</h2>
    <p>A grow needs a room to go in and at least one cultivar from the library.</p>
    <p class="actions">
        <?php if ($rooms === []): ?><a role="button" href="<?= e(url('room-edit')) ?>">Add a room</a><?php endif; ?>
        <?php if ($cultivars === []): ?><a role="button" href="<?= e(url('cultivar-edit')) ?>">Add a cultivar</a><?php endif; ?>
    </p>
</section>
<?php else: ?>

<?php if ($error !== '' || $errors !== []): ?>
<div class="status-message error" role="alert"><?= icon('alert') ?><span><?= e($error !== '' ? $error : implode(' ', $errors)) ?></span></div>
<?php endif; ?>

<form method="post" action="<?= e(url('plan-save')) ?>" class="stack-form" data-plan-form data-today="<?= e($today) ?>">
    <?= token_field() ?>

    <section class="panel">
        <h2>Room and start</h2>
        <div class="grid-fields">
            <label>Room
                <select name="room_id" data-plan-room required>
                    <option value="">Pick a room</option>
                    <?php foreach ($rooms as $r):
                        $t = $times[(int) $r['id']]; ?>
                    <option value="<?= e($r['id']) ?>" data-name="<?= e($r['name']) ?>" data-canopy="<?= e($r['canopy_m2']) ?>" data-reset-days="<?= (int) $r['reset_days'] ?>"
                        data-next-free="<?= e($t['next_free']) ?>" data-busy="<?= e($busyJson($t['busy'])) ?>"
                        data-after="<?= e($t['after'] !== null ? $afterText($t['after']) : '') ?>" data-same-day="<?= e($t['after'] !== null ? $sameDayText($t['after']) : '') ?>"<?= (int) $r['id'] === $roomId ? ' selected' : '' ?>><?= e($r['name']) ?> (<?= e(Input::formatNumber((float) $r['canopy_m2'])) ?> m²)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Vege days
                <input type="number" name="vege_days" min="0" max="180" value="<?= e($input['vege_days'] ?? '') ?>" placeholder="From the cultivars" data-plan-vege>
                <small>Left empty, it's the longest preferred vege of the cultivars.</small>
            </label>
        </div>
        <fieldset class="start-choice">
            <legend>Into the room</legend>
            <label class="radio-row" data-plan-after<?= $after === null ? ' hidden' : '' ?>><input type="radio" name="start" value="after"<?= $after !== null && $start === 'after' ? ' checked' : '' ?>>
                <span data-plan-after-text><?= $after !== null ? e($afterText($after)) : '' ?></span></label>
            <label class="radio-row same-day" data-plan-same-day<?= $after === null ? ' hidden' : '' ?>><input type="checkbox" name="same_day" value="1"<?= !empty($input['same_day']) ? ' checked' : '' ?>>
                <span data-plan-same-day-text><?= $after !== null ? e($sameDayText($after)) : '' ?></span></label>
            <label class="radio-row on-date-row"><input type="radio" name="start" value="date"<?= $start === 'date' || $after === null ? ' checked' : '' ?> data-plan-on-date>
                <span class="plan-on-date">On a date <input type="date" name="start_date" value="<?= e($startDate) ?>" aria-label="Date it goes into the room" data-plan-date></span>
                <small class="plan-pick-room" data-plan-pick-room hidden>Pick a room first</small></label>
            <p class="callout callout-warning plan-busy" role="status" data-plan-busy hidden></p>
        </fieldset>
    </section>

    <section class="panel">
        <h2>Cultivars</h2>
        <p class="section-intro">Split the canopy between up to <?= Planner::MAX_CULTIVARS ?> cultivars. Leave a cultivar's m² empty and it takes the rest of the room. Plants are each one's m² times its plants per m², rounded down, and its clones add the cultivar's extra. Each cultivar is a batch, and its ID comes from <a href="<?= e(url('settings')) ?>#batch-options">the format on the Settings page</a> unless you type one.</p>
        <?php
        // A picked cultivar's own plants per m² shows in its empty box (js/pistil.js keeps it up to date)
        $perM2 = [];
        foreach ($cultivars as $c) {
            $perM2[(int) $c['id']] = Input::formatNumber((float) $c['plants_per_m2']);
        }
        ?>
        <div class="plan-rows">
            <?php foreach (array_slice($rows, 0, Planner::MAX_CULTIVARS) as $i => $row): ?>
            <div class="plan-row" data-plan-row>
                <label>Cultivar
                    <select name="rows[<?= $i ?>][cultivar_id]" data-plan-cultivar>
                        <option value="">None</option>
                        <?php foreach ($cultivars as $c): ?>
                        <option value="<?= e($c['id']) ?>" data-per-m2="<?= e(Input::formatNumber((float) $c['plants_per_m2'])) ?>" data-extra-clones="<?= (int) $c['clone_extra_pct'] ?>" data-vege="<?= e($c['vege_days']) ?>" data-flower="<?= (int) $c['flower_days'] ?>"<?= (int) ($row['cultivar_id'] ?? 0) === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>m²
                    <input type="text" inputmode="decimal" name="rows[<?= $i ?>][canopy_m2]" value="<?= e($row['canopy_m2'] ?? '') ?>" placeholder="<?= e($filled[(int) ($row['cultivar_id'] ?? 0)] ?? '') ?>" data-plan-m2>
                </label>
                <label>Plants per m²
                    <input type="text" inputmode="decimal" name="rows[<?= $i ?>][plants_per_m2]" value="<?= e($row['plants_per_m2'] ?? '') ?>" placeholder="<?= e($perM2[(int) ($row['cultivar_id'] ?? 0)] ?? '') ?>" data-plan-per-m2>
                </label>
                <label>Batch ID
                    <input type="text" name="rows[<?= $i ?>][batch_id]" value="<?= e($row['batch_id'] ?? '') ?>" maxlength="<?= \Pistil\Batches::MAX_LENGTH ?>" placeholder="<?= e($madeIds[(int) ($row['cultivar_id'] ?? 0)] ?? 'From the format') ?>" autocomplete="off" spellcheck="false">
                </label>
                <output class="plan-plants" data-plan-plants aria-live="polite"></output>
            </div>
            <?php endforeach; ?>
        </div>
        <div class="split split-live" data-plan-split hidden></div>
        <p class="quiet" data-plan-total></p>
    </section>

    <section class="panel">
        <h2>Notes</h2>
        <textarea name="notes" rows="3" maxlength="5000" placeholder="Optional"><?= e($input['notes'] ?? '') ?></textarea>
    </section>

    <p class="form-actions">
        <button type="submit" name="go" value="preview" class="btn-outline">Show the dates</button>
        <button type="submit" name="go" value="save">Plan this grow</button>
    </p>
</form>

<?php if ($draft !== null && $draft['errors'] === [] && $draft['checkpoints'] !== []): ?>
<section class="section" id="dates">
    <h2>The dates</h2>
    <p class="quiet"><?= e(plural((int) $draft['plants'], 'plant', 'plants')) ?> on <?= e(Input::formatNumber((float) $draft['total_m2'])) ?> m², from <?= e(plural((int) $draft['clones'], 'clone', 'clones')) ?>, <?= e((string) $draft['vege_days']) ?> days of vege. Nothing is saved until you plan it.</p>
    <p class="batch-line">
        <?php foreach ($draft['rows'] as $row): ?>
        <span class="batch-chip"><span><?= e($row['name']) ?></span> <strong><?= e($row['batch_id']) ?></strong></span>
        <?php endforeach; ?>
    </p>
    <?php $lateClones = array_filter($draft['checkpoints'], static fn (array $c): bool => $c['kind'] === 'clone' && $c['planned_date'] < $today);
    if ($lateClones !== []): ?>
    <p class="callout callout-warning">With this start, clones should already have been taken (the earliest on <?= e(Dates::short(min(array_column($lateClones, 'planned_date')))) ?>). If they were, tick them off on the day they were taken. If not, start the grow later.</p>
    <?php endif; ?>
    <ol class="timeline timeline-preview">
        <?php foreach (Planner::byDate($draft['checkpoints']) as $c):
            $c['room_name'] = $room['name']; ?>
        <li class="tl-item">
            <span class="tl-dot"></span>
            <div class="tl-body">
                <span class="tl-title"><?= e(Labels::checkpoint($c + ['clones' => $c['row'] === null ? 0 : (int) ($draft['rows'][$c['row']]['clones'] ?? 0)])) ?></span>
                <span class="tl-meta"><?= e(Dates::shortWithYear($c['planned_date'], $today)) ?> · <?= e(Dates::relative($c['planned_date'], $today)) ?></span>
            </div>
        </li>
        <?php endforeach; ?>
    </ol>
</section>
<?php endif; ?>
<?php endif; ?>
