<?php
/**
 * One room: what's in it now and what comes next, every grow it has had,
 * its upcoming checkpoints and recent climate, and its setup.
 */
use Pistil\Dates;
use Pistil\Input;

$retired = $room['retired_at'] !== null;
$sensorCount = count(array_merge(...array_values($sensors)));
?>
<header class="page-header page-header-row">
    <div>
        <span class="eyebrow"><a href="<?= e(url('rooms')) ?>">Rooms</a></span>
        <h1><?= e($room['name']) ?><?= $retired ? ' <span class="stage-badge stage-cancelled">Retired</span>' : '' ?></h1>
        <p><?= e(Input::formatNumber((float) $room['canopy_m2'])) ?> m² of canopy, <?= e(plural((int) $room['reset_days'], 'day', 'days')) ?> to clean and reset.</p>
    </div>
    <div class="header-actions">
        <?php if (!$retired): ?>
        <a role="button" href="<?= e(url('plan', ['room' => $room['id']])) ?>"><?= icon('plus') ?>Plan a grow</a>
        <a role="button" class="btn-outline" href="<?= e(url('room-edit', ['id' => $room['id']])) ?>"><?= icon('pencil') ?>Edit room</a>
        <?php endif; ?>
    </div>
</header>

<?php if (!$retired): ?>
<div class="room-grid room-grid-single">
    <?= partial('room_card', ['view' => $overview]) ?>
</div>

<section class="section">
    <h2>Coming up in <?= e($room['name']) ?></h2>
    <?php if ($upcoming === []): ?>
    <p class="quiet">Nothing in the next three weeks.</p>
    <?php else: ?>
    <ul class="cp-list">
        <?php foreach ($upcoming as $c): ?>
        <?= partial('checkpoint_row', ['c' => $c, 'back' => url('room', ['id' => $room['id']])]) ?>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="section">
    <h2>Grows</h2>
    <?php if ($grows === []): ?>
    <p class="quiet">No grows yet.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="stack-on-phone">
            <thead><tr><th>Grow</th><th>Stage</th><th>In the room</th><th>Room ready</th></tr></thead>
            <tbody>
                <?php foreach (array_reverse($grows) as $grow): ?>
                <tr<?= $grow['cancelled_at'] !== null ? ' class="is-cancelled"' : '' ?>>
                    <td class="cell-name"><a href="<?= e(url('grow', ['id' => $grow['id']])) ?>"><?= e($grow['code']) ?></a></td>
                    <td data-label="Stage"><?= e($stages[$grow['id']]['label']) ?></td>
                    <td data-label="In the room"><?= $grow['start_date'] ? e(Dates::long($grow['start_date'])) : '' ?></td>
                    <td data-label="Room ready"><?= $grow['end_date'] ? e(Dates::long($grow['end_date'])) : '' ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<section class="section">
    <h2>Climate</h2>
    <?php if ($climate === []): ?>
    <p class="quiet">
        <?= $sensorCount === 0
            ? 'No sensors yet. Edit the room to pick its temperature and humidity sensors from Home Assistant, and its daily climate will show here.'
            : 'The first day shows here once a lights-on or lights-off period has finished.' ?>
    </p>
    <?php else: ?>
    <?= partial('climate_table', ['climate' => $climate]) ?>
    <?php endif; ?>
</section>

<section class="section">
    <h2>Setup</h2>
    <dl class="facts">
        <div><dt>Light</dt><dd><?= $room['light_entity'] !== '' ? '<code>' . e($room['light_entity']) . '</code>' : e('Lights on at ' . $room['lights_on'] . ', ' . $room['vege_hours'] . ' hours in vege and ' . $room['flower_hours'] . ' in flower') ?></dd></div>
        <?php foreach (['temperature' => 'Temperature', 'humidity' => 'Humidity', 'vpd' => 'VPD', 'co2' => 'CO2'] as $measure => $label): ?>
        <div><dt><?= e($label) ?></dt><dd><?= $sensors[$measure] === [] ? ($measure === 'vpd' ? 'Worked out from temperature and humidity' : '<span class="quiet">None</span>') : implode('<br>', array_map(static fn (string $s): string => '<code>' . e($s) . '</code>', $sensors[$measure])) ?></dd></div>
        <?php endforeach; ?>
    </dl>
    <?php if ($retired): ?>
    <form method="post" action="<?= e(url('room-restore')) ?>">
        <?= token_field() ?><input type="hidden" name="id" value="<?= e($room['id']) ?>">
        <button type="submit" class="btn-outline">Put this room back in use</button>
    </form>
    <?php else: ?>
    <form method="post" action="<?= e(url('room-retire')) ?>" data-confirm="Retire <?= e($room['name']) ?>? It leaves the lists and the dashboard. Its past grows and photos are kept, and it can come back later." data-confirm-button="Retire room">
        <?= token_field() ?><input type="hidden" name="id" value="<?= e($room['id']) ?>">
        <button type="submit" class="btn-outline btn-danger btn-sm">Retire this room</button>
    </form>
    <?php endif; ?>
</section>
