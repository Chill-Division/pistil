<?php
/**
 * The canopy bar: a room's canopy split between a grow's cultivars, with
 * each one's m² and plants, and any canopy left spare.
 *
 * Needs $cultivars (grow_cultivars rows) and $canopy (the room's m²).
 */
use Pistil\Input;

$canopy = (float) $canopy;
$whole = max($canopy, array_sum(array_map(static fn (array $c): float => (float) $c['canopy_m2'], $cultivars)));
// A slice under about a sixth of the bar is too thin for words: they go in its tooltip
$narrow = static fn (float $m2): bool => $whole > 0 && $m2 / $whole < 0.16;
$used = array_sum(array_map(static fn (array $c): float => (float) $c['canopy_m2'], $cultivars));
$spare = max(0.0, $canopy - $used);
$described = [];
foreach ($cultivars as $c) {
    $described[] = $c['name'] . ' ' . Input::formatNumber((float) $c['canopy_m2']) . ' m² with ' . plural((int) $c['plants'], 'plant', 'plants');
}
?>
<div class="split" role="img" aria-label="<?= e(implode(', ', $described) . ($spare > 0.0001 ? ', ' . Input::formatNumber($spare) . ' m² spare' : '')) ?>">
    <?php foreach ($cultivars as $i => $c): ?>
    <div class="split-seg seg-<?= $i % 4 ?><?= $narrow((float) $c['canopy_m2']) ? ' is-narrow' : '' ?>" style="flex-grow: <?= e(Input::formatNumber((float) $c['canopy_m2'], 3)) ?>" title="<?= e($described[$i]) ?>">
        <strong><?= e($c['name']) ?></strong>
        <span><?= e(Input::formatNumber((float) $c['canopy_m2'])) ?> m² · <?= e(plural((int) $c['plants'], 'plant', 'plants')) ?></span>
    </div>
    <?php endforeach; ?>
    <?php if ($spare > 0.0001): ?>
    <div class="split-seg seg-spare<?= $narrow($spare) ? ' is-narrow' : '' ?>" style="flex-grow: <?= e(Input::formatNumber($spare, 3)) ?>" title="<?= e(Input::formatNumber($spare)) ?> m² spare">
        <span><?= e(Input::formatNumber($spare)) ?> m² spare</span>
    </div>
    <?php endif; ?>
</div>
