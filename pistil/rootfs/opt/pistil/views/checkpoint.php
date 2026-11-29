<?php
/**
 * One checkpoint: tick it off (today or another day), change its date, or
 * for a ticked-off one, fix the day it was done or un-tick it. Changes that
 * would move other checkpoints ask first (views/shift.php).
 */
use Pistil\Dates;
use Pistil\Labels;

$isDone = $c['done_at'] !== null;
$cancelled = $c['cancelled_at'] !== null;
$days = Dates::diff($today, $c['planned_date']);
$drift = Dates::diff($c['baseline_date'], $c['planned_date']);
?>
<header class="page-header">
    <span class="eyebrow"><a href="<?= e(url('grow', ['id' => $c['grow_id']])) ?>"><?= e($c['grow_code']) ?></a> · <a href="<?= e(url('room', ['id' => $c['room_id']])) ?>"><?= e($c['room_name']) ?></a></span>
    <h1><?= e(Labels::checkpoint($c)) ?></h1>
    <p>
        <?php if ($isDone): ?>
        Done <?= e(Dates::full($c['planned_date'])) ?><?= $c['done_by'] ? ' by ' . e($c['done_by']) : '' ?>.
        <?php else: ?>
        Planned for <?= e(Dates::full($c['planned_date'])) ?>, <?= e(strtolower(Dates::due($c['planned_date'], $today))) ?>.
        <?php endif; ?>
        <?php if ($drift !== 0): ?>First planned for <?= e(Dates::short($c['baseline_date'])) ?>.<?php endif; ?>
    </p>
    <?php if ($anchor !== null): ?>
    <p class="quiet">It hangs off <?= e(Labels::checkpoint($anchor)) ?>, <?= e((int) $c['offset_days'] === 0 ? 'on the same day' : Dates::days(abs((int) $c['offset_days'])) . ((int) $c['offset_days'] > 0 ? ' after' : ' before')) ?>.</p>
    <?php elseif ($c['anchor_rule'] === 'last_harvest'): ?>
    <p class="quiet">It comes <?= e(Dates::days((int) $c['offset_days'])) ?> after the last harvest.</p>
    <?php endif; ?>
    <?php if ($isDone && $c['done_note']): ?><p class="note"><?= e($c['done_note']) ?></p><?php endif; ?>
</header>

<?php if ($error !== ''): ?>
<p class="status-message error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></p>
<?php endif; ?>

<?php if ($cancelled): ?>
<p class="callout">This grow was cancelled, so its dates are kept as they were.</p>
<?php elseif (!$isDone): ?>
<div class="two-panels">
    <section class="panel">
        <h2>Tick it off</h2>
        <form method="post" action="<?= e(url('checkpoint-done')) ?>">
            <?= token_field() ?>
            <input type="hidden" name="id" value="<?= e($c['id']) ?>">
            <input type="hidden" name="back" value="<?= e($back) ?>">
            <label>Done on
                <input type="date" name="date" value="<?= e($days < 0 ? $today : min($today, $c['planned_date'])) ?>" max="<?= e($today) ?>" required>
            </label>
            <label>Note <span class="optional">(optional)</span>
                <input type="text" name="note" maxlength="1000" autocomplete="off">
            </label>
            <button type="submit"><?= icon('check') ?>Tick off</button>
        </form>
    </section>
    <section class="panel">
        <h2>Change the date</h2>
        <form method="post" action="<?= e(url('checkpoint-move')) ?>">
            <?= token_field() ?>
            <input type="hidden" name="id" value="<?= e($c['id']) ?>">
            <input type="hidden" name="back" value="<?= e($back) ?>">
            <label>New date
                <input type="date" name="date" value="<?= e($c['planned_date']) ?>" required>
            </label>
            <p class="quiet">If anything hangs off it, PISTIL asks whether that moves too.</p>
            <button type="submit" class="btn-outline"><?= icon('calendar') ?>Change date</button>
        </form>
    </section>
</div>
<?php else: ?>
<div class="two-panels">
    <section class="panel">
        <h2>Done on another day?</h2>
        <form method="post" action="<?= e(url('checkpoint-move')) ?>">
            <?= token_field() ?>
            <input type="hidden" name="id" value="<?= e($c['id']) ?>">
            <input type="hidden" name="back" value="<?= e($back) ?>">
            <label>Done on
                <input type="date" name="date" value="<?= e($c['planned_date']) ?>" max="<?= e($today) ?>" required>
            </label>
            <button type="submit" class="btn-outline"><?= icon('calendar') ?>Fix the date</button>
        </form>
    </section>
    <section class="panel">
        <h2>Not done after all?</h2>
        <p class="quiet">Un-ticking leaves it on <?= e(Dates::short($c['planned_date'])) ?>, and nothing else moves.</p>
        <form method="post" action="<?= e(url('checkpoint-reopen')) ?>">
            <?= token_field() ?>
            <input type="hidden" name="id" value="<?= e($c['id']) ?>">
            <input type="hidden" name="back" value="<?= e($back) ?>">
            <button type="submit" class="btn-outline"><?= icon('undo') ?>Un-tick</button>
        </form>
    </section>
</div>
<?php endif; ?>

<?php if ($c['kind'] === 'extra' && !$cancelled): ?>
<form method="post" action="<?= e(url('checkpoint-delete')) ?>" class="danger-zone" data-confirm="Delete <?= e(Labels::checkpoint($c)) ?> from this grow? Anything hanging off it keeps its date." data-confirm-button="Delete">
    <?= token_field() ?>
    <input type="hidden" name="id" value="<?= e($c['id']) ?>">
    <button type="submit" class="btn-outline btn-danger btn-sm"><?= icon('trash') ?>Delete this checkpoint</button>
</form>
<?php endif; ?>

<p><a class="btn-link" href="<?= e($back) ?>">Back</a></p>
