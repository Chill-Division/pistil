<?php
/**
 * The choice when a date changes and other checkpoints hang off it: move
 * them by the same days, or keep their dates. Shows exactly what would move
 * (docs/spec.md, "When a date changes").
 *
 * Needs $action (checkpoint-done or checkpoint-move), $c, $date, $preview,
 * $note and $back.
 */
use Pistil\Dates;
use Pistil\Labels;

$done = $action === 'checkpoint-done';
$shift = Dates::diff($c['planned_date'], $date);
$others = array_values(array_filter($preview['move'], static fn (array $m): bool => (int) $m['id'] !== (int) $c['id']));
$sameShift = count(array_filter($others, static fn (array $m): bool => Dates::diff($m['from'], $m['to']) === $shift)) === count($others);
$label = Labels::checkpoint($c);
$late = $shift > 0 ? Dates::days($shift) . ' later' : Dates::days(-$shift) . ' earlier';
$hidden = static function (string $mode) use ($c, $date, $note, $back): string {
    return token_field()
        . '<input type="hidden" name="id" value="' . e($c['id']) . '">'
        . '<input type="hidden" name="date" value="' . e($date) . '">'
        . '<input type="hidden" name="note" value="' . e($note) . '">'
        . '<input type="hidden" name="back" value="' . e($back) . '">'
        . '<input type="hidden" name="mode" value="' . e($mode) . '">';
};
?>
<header class="page-header">
    <span class="eyebrow"><?= e($c['grow_code']) ?> · <?= e($c['room_name']) ?></span>
    <h1>Move what comes after?</h1>
    <p>
        <?= e($label) ?> was planned for <?= e(Dates::full($c['planned_date'])) ?>.
        <?= $done ? 'You\'re ticking it off on ' : 'You\'re moving it to ' ?><?= e(Dates::full($date)) ?>, <?= e($late) ?>.
    </p>
    <p><strong><?= e(plural(count($others), 'checkpoint hangs', 'checkpoints hang')) ?> off it.</strong> Move <?= count($others) === 1 ? 'it' : 'them' ?><?= $sameShift ? ' ' . e($late) . ' too' : ' as well' ?>?</p>
</header>

<div class="table-wrap">
    <table class="stack-on-phone shift-table">
        <thead><tr><th>Checkpoint</th><th>Now</th><th>If it moves</th></tr></thead>
        <tbody>
            <?php foreach ($others as $m):
                $row = $m['row']; ?>
            <tr>
                <td class="cell-name"><?= e(Labels::checkpoint($row)) ?><?= (int) $row['grow_id'] !== (int) $c['grow_id'] ? ' <small class="quiet">' . e($row['grow_code']) . '</small>' : '' ?></td>
                <td data-label="Now"><?= e(Dates::shortWithYear($m['from'], $today)) ?></td>
                <td data-label="If it moves"><strong><?= e(Dates::shortWithYear($m['to'], $today)) ?></strong></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="choice-buttons">
    <form method="post" action="<?= e(url($action)) ?>">
        <?= $hidden('move') ?>
        <button type="submit"><?= icon('arrow-right') ?>Move them too</button>
    </form>
    <form method="post" action="<?= e(url($action)) ?>">
        <?= $hidden('pin') ?>
        <button type="submit" class="btn-outline">Just <?= e($done ? 'tick this one off' : 'move this one') ?></button>
    </form>
    <?php if ($done && $c['planned_date'] <= $today): ?>
    <form method="post" action="<?= e(url($action)) ?>">
        <?= token_field() ?>
        <input type="hidden" name="id" value="<?= e($c['id']) ?>">
        <input type="hidden" name="date" value="<?= e($c['planned_date']) ?>">
        <input type="hidden" name="note" value="<?= e($note) ?>">
        <input type="hidden" name="back" value="<?= e($back) ?>">
        <button type="submit" class="btn-outline">It was done on <?= e(Dates::short($c['planned_date'])) ?>, as planned</button>
    </form>
    <?php endif; ?>
</div>
<p><a class="btn-link" href="<?= e($back) ?>">Cancel</a></p>
