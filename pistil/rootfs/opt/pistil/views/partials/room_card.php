<?php
/**
 * One room at a glance: its grow's stage, the canopy split, the next
 * checkpoint, the latest climate and the Add photo button.
 *
 * Needs $view (from Overview::room) and $today.
 */
use Pistil\Climate;
use Pistil\Dates;
use Pistil\Input;
use Pistil\Labels;

$room = $view['room'];
$grow = $view['grow'];
$stage = $view['stage'];
$climate = $view['climate'];
?>
<article class="room-card">
    <header class="room-card-head">
        <h3><a href="<?= e(url('room', ['id' => $room['id']])) ?>"><?= e($room['name']) ?></a></h3>
        <span class="stage-badge stage-<?= e($stage['key'] ?? 'empty') ?>"><?= e($stage['short'] ?? 'Empty') ?></span>
    </header>
    <?php if ($grow !== null): ?>
    <p class="room-card-sub">
        <a href="<?= e(url('grow', ['id' => $grow['id']])) ?>"><?= e($grow['code']) ?></a>
        · <?= e($stage['label']) ?>
        · <?= e(Input::formatNumber((float) $room['canopy_m2'])) ?> m²
    </p>
    <?php if ($stage['progress'] !== null): ?>
    <div class="progress" role="progressbar" aria-label="<?= e($stage['label']) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) round($stage['progress'] * 100) ?>"><i style="width: <?= round($stage['progress'] * 100, 1) ?>%"></i></div>
    <?php endif; ?>
    <?= partial('split_bar', ['cultivars' => $view['cultivars'], 'canopy' => $room['canopy_m2']]) ?>
    <?php if ($view['next'] !== null):
        $next = $view['next'];
        $nextDays = Dates::diff($today, $next['planned_date']); ?>
    <p class="room-next<?= $nextDays < 0 ? ' is-late' : '' ?>">
        <span class="label">Next</span>
        <a href="<?= e(url('checkpoint', ['id' => $next['id'], 'back' => url('today')])) ?>"><?= e(Labels::checkpoint($next)) ?></a>
        <span class="when"><?= $nextDays < 0 ? icon('alert') : '' ?><?= e(Dates::due($next['planned_date'], $today)) ?></span>
    </p>
    <?php endif; ?>
    <?php else: ?>
    <p class="room-card-sub"><?= e(Input::formatNumber((float) $room['canopy_m2'])) ?> m² of canopy, nothing planned.</p>
    <?php endif; ?>
    <?php if ($climate !== null):
        $day = $climate['date'] === Dates::addDays($today, -1) ? 'Yesterday' : ($climate['date'] === $today ? 'Today' : Dates::short($climate['date']));
        $readings = static function (?array $p): string {
            $parts = [];
            foreach (['temperature' => 'temp_avg', 'humidity' => 'rh_avg', 'vpd' => 'vpd_avg'] as $measure => $column) {
                if ($p !== null && $p[$column] !== null) {
                    $parts[] = Climate::format($measure, $p[$column]);
                }
            }
            return implode(' · ', $parts);
        }; ?>
    <div class="room-climate" aria-label="<?= e($day) ?>'s averages">
        <span class="label"><?= e($day) ?></span>
        <?php if (($on = $readings($climate['on'] ?? null)) !== ''): ?><span title="Lights on"><?= icon('sun') ?><?= e($on) ?></span><?php endif; ?>
        <?php if (($off = $readings($climate['off'] ?? null)) !== ''): ?><span title="Lights off"><?= icon('moon') ?><?= e($off) ?></span><?php endif; ?>
    </div>
    <?php endif; ?>
    <footer class="room-card-actions">
        <?php if ($grow !== null): ?>
        <?= partial('photo_button', ['growId' => $grow['id'], 'class' => 'btn-sm']) ?>
        <a role="button" class="btn-outline btn-sm" href="<?= e(url('grow', ['id' => $grow['id']])) ?>">Open grow</a>
        <?php else: ?>
        <a role="button" class="btn-sm" href="<?= e(url('plan', ['room' => $room['id']])) ?>"><?= icon('plus') ?>Plan a grow</a>
        <?php endif; ?>
    </footer>
</article>
