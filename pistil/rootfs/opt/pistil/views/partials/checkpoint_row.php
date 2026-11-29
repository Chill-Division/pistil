<?php
/**
 * One checkpoint in a list (Today, a room's upcoming list).
 *
 * Needs $c (with room_name and cultivar_name) and $today. Optional:
 * $withRoom (start with the room's name), $back (where its forms return to).
 * Overdue ones say so in words as well as red, so colour is never the only sign.
 */
use Pistil\Dates;
use Pistil\Labels;

$withRoom = $withRoom ?? false;
$back = $back ?? url('today');
$days = Dates::diff($today, $c['planned_date']);
$late = $days < 0;
$due = $days <= 0;
?>
<li class="cp-row<?= $late ? ' is-late' : '' ?><?= $days === 0 ? ' is-today' : '' ?><?= $due ? ' has-done' : '' ?>">
    <span class="cp-when"><?= $late ? icon('alert') : '' ?><?= e(Dates::due($c['planned_date'], $today)) ?></span>
    <a class="cp-label" href="<?= e(url('checkpoint', ['id' => $c['id'], 'back' => $back])) ?>">
        <span class="cp-title"><?php if ($withRoom): ?><strong><?= e($c['room_name']) ?></strong> · <?php endif; ?><?= e(Labels::checkpoint($c)) ?></span>
        <small class="cp-date"><?= e(Dates::short($c['planned_date'])) ?> · <?= e($c['batch_id'] ?? $c['grow_code']) ?></small>
    </a>
    <?php if ($due): ?>
    <form method="post" action="<?= e(url('checkpoint-done')) ?>" class="cp-done">
        <?= token_field() ?>
        <input type="hidden" name="id" value="<?= e($c['id']) ?>">
        <input type="hidden" name="back" value="<?= e($back) ?>">
        <button type="submit" class="btn-sm"><?= icon('check') ?>Done</button>
    </form>
    <?php endif; ?>
</li>
