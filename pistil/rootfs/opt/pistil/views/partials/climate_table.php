<?php
/**
 * Daily climate, newest first: each day's lights-on and lights-off
 * averages. On a phone each day stacks into a small card.
 *
 * Needs $climate (Climate::days) and $today. Optional: $checkpoints (a
 * grow's, to say which grow day each was).
 */
use Pistil\Climate;
use Pistil\Dates;
use Pistil\Stage;

$cell = static function (?array $p): string {
    if ($p === null) {
        return '<span class="quiet">No reading</span>';
    }
    $parts = [];
    foreach (['temperature' => 'temp_avg', 'humidity' => 'rh_avg', 'vpd' => 'vpd_avg', 'co2' => 'co2_avg'] as $measure => $column) {
        $text = Climate::format($measure, $p[$column]);
        if ($text !== null) {
            $parts[] = '<span class="reading reading-' . $measure . '">' . e($text) . '</span>';
        }
    }
    if ($parts === []) {
        return '<span class="quiet">No reading</span>';
    }
    $coverage = (float) $p['coverage'];
    $note = $coverage < 0.9 ? ' <small class="quiet" title="Share of the period with readings">' . (int) round($coverage * 100) . ' % covered</small>' : '';
    return implode(' ', $parts) . $note;
};
?>
<div class="table-wrap">
    <table class="climate-table stack-on-phone">
        <thead>
            <tr><th>Day</th><th><?= icon('sun') ?> Lights on</th><th><?= icon('moon') ?> Lights off</th></tr>
        </thead>
        <tbody>
            <?php foreach ($climate as $date => $periods): ?>
            <tr>
                <td class="cell-name">
                    <?= e(Dates::short($date)) ?>
                    <?php if (!empty($checkpoints) && ($dayLabel = Stage::dayOf($checkpoints, $date)) !== null): ?>
                    <small class="quiet"><?= e($dayLabel) ?></small>
                    <?php endif; ?>
                </td>
                <td data-label="Lights on"><?= $cell($periods['on'] ?? null) ?></td>
                <td data-label="Lights off"><?= $cell($periods['off'] ?? null) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
