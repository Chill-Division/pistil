<?php
/**
 * One grow: where it's up to, its canopy split, every checkpoint on a
 * timeline (tick off or move from here), photos, daily climate, notes and
 * its history.
 */
use Pistil\Batches;
use Pistil\Dates;
use Pistil\Events;
use Pistil\Input;
use Pistil\Labels;
use Pistil\Stage;

$cancelled = $grow['cancelled_at'] !== null;
$open = !$cancelled && !$finished;
$harvests = array_values(array_filter($checkpoints, static fn (array $c): bool => $c['kind'] === 'harvest'));
$recent = array_slice(array_reverse($photos), 0, 6);
$back = url('grow', ['id' => $grow['id']]);
$overdue = count(array_filter($checkpoints, static fn (array $c): bool => $c['done_at'] === null && $c['planned_date'] < $today));
// The line under the name gives each date once. These stages' labels carry
// a date of their own ("Planned, into the room Tue 9 Feb"), so here they're
// just named, and the dates follow.
$dated = in_array($stage['key'], ['planned', 'rooting', 'resetting', 'finished'], true);
$notInYet = in_array($stage['key'], ['planned', 'rooting'], true);
?>
<header class="page-header page-header-row">
    <div>
        <span class="eyebrow"><a href="<?= e(url('room', ['id' => $grow['room_id']])) ?>"><?= e($grow['room_name']) ?></a> · Grow</span>
        <h1><?= e($grow['code']) ?> <span class="stage-badge stage-<?= e($stage['key']) ?>"><?= e($stage['short']) ?></span></h1>
        <p>
            <?= e($dated ? $stage['short'] : $stage['label']) ?>.
            <?php if ($grow['start_date']): ?><?= $notInYet ? 'Into' : 'In' ?> the room <?= e(Dates::shortWithYear($grow['start_date'], $today)) ?><?php endif; ?><?php if ($grow['end_date']): ?>, room ready <?= e(Dates::shortWithYear($grow['end_date'], $today)) ?><?php endif; ?>.
        </p>
    </div>
    <?php if ($open): ?>
    <div class="header-actions">
        <?= partial('photo_button', ['growId' => $grow['id']]) ?>
    </div>
    <?php endif; ?>
</header>

<?php if ($cultivars !== []): ?>
<p class="batch-line">
    <?php foreach ($cultivars as $gc): ?>
    <span class="batch-chip" title="Batch ID of <?= e($gc['name']) ?>"><span><?= e($gc['name']) ?></span> <strong><?= e($gc['batch_id']) ?></strong></span>
    <?php endforeach; ?>
</p>
<?php endif; ?>

<?php if (($error ?? '') !== ''): ?>
<p class="status-message error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></p>
<?php endif; ?>

<?php if ($stage['progress'] !== null): ?>
<div class="progress progress-lg" role="progressbar" aria-label="<?= e($stage['label']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) round($stage['progress'] * 100) ?>"><i style="width: <?= round($stage['progress'] * 100, 1) ?>%"></i></div>
<?php endif; ?>

<div class="grow-top grow-top-wide-first">
    <section class="panel">
        <h2>Canopy</h2>
        <?= partial('split_bar', ['cultivars' => $cultivars, 'canopy' => $grow['canopy_m2']]) ?>
        <div class="table-wrap table-plain">
            <table class="stack-on-phone">
                <thead><tr><th>Cultivar</th><th>Canopy</th><th>Plants</th><th>Harvest</th></tr></thead>
                <tbody>
                    <?php foreach ($cultivars as $gc):
                        $harvest = null;
                        foreach ($harvests as $h) {
                            if ((int) $h['grow_cultivar_id'] === (int) $gc['id']) {
                                $harvest = $h;
                            }
                        } ?>
                    <tr>
                        <td class="cell-name"><?= e($gc['name']) ?></td>
                        <td data-label="Canopy" class="cell-nowrap"><?= e(Input::formatNumber((float) $gc['canopy_m2'])) ?> m²</td>
                        <td data-label="Plants" class="cell-plants"><span class="no-wrap"><?= (int) $gc['plants'] ?> <small class="quiet">at <?= e(Input::formatNumber((float) $gc['plants_per_m2'])) ?> per m²</small></span><br><small class="quiet no-wrap plant-clones"><?= e(plural((int) $gc['clones'], 'clone', 'clones')) ?>, <?= (int) $gc['clone_extra_pct'] ?>% extra</small></td>
                        <td data-label="Harvest" class="cell-nowrap"><?= $harvest ? e(Dates::shortWithYear($harvest['planned_date'], $today)) . ($harvest['done_at'] ? ' ' . icon('check', 'inline-icon') : '') : '' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="quiet"><?= e(plural(\Pistil\Grows::plantCount($cultivars), 'plant', 'plants')) ?> on <?= e(Input::formatNumber((float) array_sum(array_column($cultivars, 'canopy_m2')))) ?> of <?= e(Input::formatNumber((float) $grow['canopy_m2'])) ?> m².</p>
    </section>

    <section class="panel">
        <div class="section-head">
            <h2>Photos</h2>
            <?php if ($photos !== []): ?><a class="btn-link" href="<?= e(url('photos', ['grow' => $grow['id']])) ?>">All <?= count($photos) ?><?= icon('chevron-right') ?></a><?php endif; ?>
        </div>
        <?php if ($recent === []): ?>
        <p class="quiet" data-photo-empty>No photos yet. Add one as the grow goes, and look back on it next time.</p>
        <?php endif; ?>
        <div class="photo-strip" data-photo-grid="<?= e($grow['id']) ?>">
            <?php foreach ($recent as $photo):
                $day = Stage::dayOf($checkpoints, substr($photo['taken_at'], 0, 10)); ?>
            <a class="photo-thumb" href="<?= e(url('photo', ['id' => $photo['id']])) ?>" data-lightbox data-caption="<?= e(trim(($day ?? '') . ' · ' . Dates::short(substr($photo['taken_at'], 0, 10)) . ($photo['caption'] !== '' ? ' · ' . $photo['caption'] : ''), ' ·')) ?>">
                <img src="<?= e(url('photo', ['id' => $photo['id'], 's' => 't'])) ?>" alt="<?= e($photo['caption'] !== '' ? $photo['caption'] : 'Photo from ' . Dates::short(substr($photo['taken_at'], 0, 10))) ?>" loading="lazy" width="160" height="120">
                <?php if ($day !== null): ?><span><?= e($day) ?></span><?php endif; ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php if ($photos !== []): ?>
        <p><a class="btn-link" href="<?= e(url('photos', ['grow' => $grow['id']])) ?>">See every photo and earlier grows<?= icon('chevron-right') ?></a></p>
        <?php endif; ?>
    </section>
</div>

<section class="section" id="batches">
    <h2>Batch IDs</h2>
    <div class="batch-list">
        <?php foreach ($cultivars as $gc):
            if ((int) $gc['batch_custom'] === 1) {
                $how = 'Typed by hand, so it stays as it is.';
            } elseif (Batches::started($checkpoints, (int) $gc['id'])) {
                $how = 'Set when the batch started, so it stays as it is.';
            } else {
                $how = 'Follows the format and its date until the batch starts, when its clones are taken.';
            } ?>
        <div class="batch-row">
            <form method="post" action="<?= e(url('batch-rename')) ?>" class="inline-form">
                <?= token_field() ?>
                <input type="hidden" name="id" value="<?= e($gc['id']) ?>">
                <input type="hidden" name="grow_id" value="<?= e($grow['id']) ?>">
                <label><?= e($gc['name']) ?>
                    <input type="text" name="batch_id" value="<?= e($gc['batch_id']) ?>" maxlength="<?= Batches::MAX_LENGTH ?>" required autocomplete="off" spellcheck="false"<?= $cancelled ? ' disabled' : '' ?>>
                </label>
                <?php if (!$cancelled): ?><button type="submit" class="btn-outline">Save</button><?php endif; ?>
            </form>
            <p class="quiet batch-how"><?= e($how) ?></p>
            <?php if ((int) $gc['batch_custom'] === 1 && !$cancelled): ?>
            <form method="post" action="<?= e(url('batch-use-format')) ?>">
                <?= token_field() ?>
                <input type="hidden" name="id" value="<?= e($gc['id']) ?>">
                <input type="hidden" name="grow_id" value="<?= e($grow['id']) ?>">
                <button type="submit" class="btn-link-button">Use the format again</button>
            </form>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="section" id="timeline">
    <h2>Checkpoints</h2>
    <ol class="timeline">
        <?php $nextShown = false;
        foreach ($checkpoints as $c):
            $isDone = $c['done_at'] !== null;
            $days = Dates::diff($today, $c['planned_date']);
            $late = !$isDone && $days < 0;
            $isNext = !$isDone && !$nextShown && !$cancelled;
            $nextShown = $nextShown || $isNext;
            $drift = $isDone ? Dates::diff($c['baseline_date'], $c['planned_date']) : 0; ?>
        <li class="tl-item<?= $isDone ? ' is-done' : '' ?><?= $late ? ' is-late' : '' ?><?= $isNext ? ' is-next' : '' ?>">
            <span class="tl-dot"><?= $isDone ? icon('check') : ($late ? icon('alert') : '') ?></span>
            <div class="tl-body">
                <a class="tl-title" href="<?= e(url('checkpoint', ['id' => $c['id'], 'back' => $back])) ?>"><?= e(Labels::checkpoint($c)) ?></a>
                <span class="tl-meta">
                    <?= e(Dates::shortWithYear($c['planned_date'], $today)) ?>
                    <?php if ($isDone): ?>
                    · done<?= $c['done_by'] ? ' by ' . e($c['done_by']) : '' ?><?= $drift > 0 ? ', ' . e(Dates::days($drift)) . ' later than first planned' : ($drift < 0 ? ', ' . e(Dates::days(-$drift)) . ' earlier than first planned' : '') ?>
                    <?php elseif (!$cancelled): ?>
                    · <?= $late ? '<strong>' . e(Dates::due($c['planned_date'], $today)) . '</strong>' : e(Dates::due($c['planned_date'], $today)) ?>
                    <?php endif; ?>
                </span>
                <?php if ($isDone && $c['done_note']): ?><span class="tl-note"><?= e($c['done_note']) ?></span><?php endif; ?>
            </div>
            <?php if (!$isDone && !$cancelled && $days <= 0): ?>
            <form method="post" action="<?= e(url('checkpoint-done')) ?>" class="tl-action">
                <?= token_field() ?>
                <input type="hidden" name="id" value="<?= e($c['id']) ?>">
                <input type="hidden" name="back" value="<?= e($back) ?>">
                <button type="submit" class="btn-sm"><?= icon('check') ?>Done</button>
            </form>
            <?php elseif (!$cancelled): ?>
            <a class="tl-action btn-link" href="<?= e(url('checkpoint', ['id' => $c['id'], 'back' => $back])) ?>"><?= $isDone ? 'Details' : 'Change' ?></a>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ol>

    <?php if ($open && $overdue >= 2): ?>
    <form method="post" action="<?= e(url('grow-catch-up')) ?>" class="catch-up" data-confirm="Tick off all <?= $overdue ?> checkpoints planned before today, each on its planned day? Use this for a grow that was already under way when you added it. Anything done on another day can be fixed on its own page afterwards." data-confirm-title="Catch up this grow?" data-confirm-button="Tick them off">
        <?= token_field() ?>
        <input type="hidden" name="id" value="<?= e($grow['id']) ?>">
        <p class="quiet">Adding a grow that was already under way? Tick off everything planned before today in one go.</p>
        <button type="submit" class="btn-outline btn-sm"><?= icon('check') ?>Tick off the <?= $overdue ?> overdue checkpoints as planned</button>
    </form>
    <?php endif; ?>

    <?php if ($open): ?>
    <details class="add-extra">
        <summary><?= icon('plus') ?>Add a checkpoint to this grow</summary>
        <form method="post" action="<?= e(url('checkpoint-add')) ?>" class="inline-form">
            <?= token_field() ?>
            <input type="hidden" name="grow_id" value="<?= e($grow['id']) ?>">
            <label>What
                <input type="text" name="name" maxlength="60" required placeholder="Lollipop">
            </label>
            <label>Days
                <input type="number" name="days" min="0" max="365" value="7" required>
            </label>
            <label>Before or after
                <select name="direction"><option value="after">after</option><option value="before">before</option></select>
            </label>
            <label>Checkpoint
                <select name="anchor_id">
                    <?php foreach ($checkpoints as $c): ?>
                    <option value="<?= e($c['id']) ?>"<?= $c['kind'] === 'flip' ? ' selected' : '' ?>><?= e(Labels::checkpoint($c)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit">Add</button>
        </form>
        <p class="quiet">It moves with the checkpoint it hangs off. To add it to every grow of a cultivar, add it to the cultivar instead.</p>
    </details>
    <?php endif; ?>
</section>

<section class="section">
    <h2>Climate</h2>
    <?php if ($climate === []): ?>
    <p class="quiet">No climate saved for this grow yet. Pick <?= e($grow['room_name']) ?>'s sensors on its page, and each day's lights-on and lights-off averages show here.</p>
    <?php else: ?>
    <?= partial('climate_table', ['climate' => $climate, 'checkpoints' => $checkpoints]) ?>
    <?php endif; ?>
</section>

<section class="section" id="notes">
    <h2>Notes</h2>
    <form method="post" action="<?= e(url('grow-notes')) ?>">
        <?= token_field() ?>
        <input type="hidden" name="id" value="<?= e($grow['id']) ?>">
        <textarea name="notes" rows="4" maxlength="5000" placeholder="Anything worth remembering about this grow"><?= e($grow['notes']) ?></textarea>
        <button type="submit" class="btn-outline btn-sm">Save notes</button>
    </form>
</section>

<section class="section">
    <h2>History</h2>
    <ul class="history">
        <?php foreach ($events as $event):
            $at = new DateTimeImmutable($event['at']); ?>
        <li><span class="when"><?= e(Dates::short($at->format('Y-m-d')) . ', ' . $at->format('g:i a')) ?></span> <?= e(Events::describe($event)) ?><?= $event['user'] !== '' ? ' <span class="who">' . e($event['user']) . '</span>' : '' ?></li>
        <?php endforeach; ?>
    </ul>
</section>

<?php if ($open): ?>
<section class="section danger-zone">
    <form method="post" action="<?= e(url('grow-cancel')) ?>" data-confirm="Cancel <?= e($grow['code']) ?>? Its checkpoints leave the plan and any grow after it in <?= e($grow['room_name']) ?> keeps its dates. Its photos and history are kept." data-confirm-button="Cancel grow" data-confirm-title="Cancel this grow?">
        <?= token_field() ?>
        <input type="hidden" name="id" value="<?= e($grow['id']) ?>">
        <button type="submit" class="btn-outline btn-danger btn-sm">Cancel this grow</button>
    </form>
</section>
<?php endif; ?>
