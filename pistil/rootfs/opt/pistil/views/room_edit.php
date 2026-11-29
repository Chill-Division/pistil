<?php
/**
 * Add or edit a room: its name, canopy and reset time, its light, and the
 * sensors for its daily climate, picked from Home Assistant's entities.
 */
$isNew = (int) $room['id'] === 0;
$example = \Pistil\HaSensors::slug((string) $room['name']) ?: 'gr2';
$measures = [
    'temperature' => ['Temperature', 'More than one is averaged.'],
    'humidity' => ['Humidity', 'More than one is averaged.'],
    'vpd' => ['VPD', 'Leave it empty and PISTIL works VPD out from the temperature and humidity.'],
    'co2' => ['CO2', 'Optional.'],
];
?>
<header class="page-header">
    <span class="eyebrow"><a href="<?= e(url('rooms')) ?>">Rooms</a></span>
    <h1><?= $isNew ? 'Add a room' : 'Edit ' . e($room['name']) ?></h1>
</header>

<?php if ($error !== ''): ?>
<p class="status-message error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></p>
<?php endif; ?>

<form method="post" action="<?= e(url('room-save')) ?>" class="stack-form">
    <?= token_field() ?>
    <input type="hidden" name="id" value="<?= e($room['id']) ?>">

    <section class="panel">
        <h2>The room</h2>
        <div class="grid-fields">
            <label>Name
                <input type="text" name="name" value="<?= e($room['name']) ?>" maxlength="40" required placeholder="GR2" autocomplete="off">
            </label>
            <label>Canopy (m²)
                <input type="text" inputmode="decimal" name="canopy_m2" value="<?= e($room['canopy_m2']) ?>" required placeholder="10">
                <small>The area the plants can fill. Each cultivar in a grow takes a share of it.</small>
            </label>
            <label>Days to clean and reset
                <input type="number" name="reset_days" value="<?= e($room['reset_days']) ?>" min="0" max="60" required>
                <small>From the last harvest until the next grow can go in.</small>
            </label>
        </div>
    </section>

    <section class="panel">
        <h2>Lights</h2>
        <p class="section-intro">PISTIL averages the climate separately for lights on and lights off. It reads when the room's light was really on from Home Assistant, or uses the times below.</p>
        <label>Light in Home Assistant
            <?php if ($entities !== null): ?>
            <select name="light_entity">
                <option value="">None, use the times below</option>
                <?php $known = false;
                foreach ($entities['light'] as $entity):
                    $known = $known || $entity['entity_id'] === $room['light_entity']; ?>
                <option value="<?= e($entity['entity_id']) ?>"<?= $entity['entity_id'] === $room['light_entity'] ? ' selected' : '' ?>><?= e($entity['name']) ?> (<?= e($entity['entity_id']) ?>)</option>
                <?php endforeach; ?>
                <?php if (!$known && $room['light_entity'] !== ''): ?>
                <option value="<?= e($room['light_entity']) ?>" selected><?= e($room['light_entity']) ?> (not in Home Assistant now)</option>
                <?php endif; ?>
            </select>
            <?php else: ?>
            <input type="text" name="light_entity" value="<?= e($room['light_entity']) ?>" placeholder="switch.<?= e($example) ?>_lights" autocomplete="off">
            <?php endif; ?>
        </label>
        <div class="grid-fields">
            <label>Lights on at
                <input type="time" name="lights_on" value="<?= e($room['lights_on']) ?>" required>
            </label>
            <label>Hours on in vege
                <input type="number" name="vege_hours" value="<?= e($room['vege_hours']) ?>" min="1" max="24" required>
            </label>
            <label>Hours on in flower
                <input type="number" name="flower_hours" value="<?= e($room['flower_hours']) ?>" min="1" max="24" required>
            </label>
        </div>
    </section>

    <section class="panel">
        <h2>Climate sensors</h2>
        <?php if ($haError): ?>
        <p class="callout callout-warning">Home Assistant didn't answer, so type the sensors' entity ids, one per line.</p>
        <?php elseif ($entities === null): ?>
        <p class="callout">PISTIL isn't running inside Home Assistant here, so type the sensors' entity ids, one per line.</p>
        <?php endif; ?>
        <?php foreach ($measures as $measure => [$label, $help]): ?>
        <fieldset class="entity-field">
            <legend><?= e($label) ?> <small><?= e($help) ?></small></legend>
            <?php if ($entities !== null):
                $chosen = $sensors[$measure];
                $listed = array_column($entities[$measure], 'entity_id');
                $missing = array_diff($chosen, $listed); ?>
            <?php if (count($entities[$measure]) > 6): ?>
            <input type="search" class="entity-filter" placeholder="Filter <?= e(strtolower($label)) ?> sensors" aria-label="Filter <?= e(strtolower($label)) ?> sensors" data-filter-for="list-<?= e($measure) ?>">
            <?php endif; ?>
            <div class="entity-list" id="list-<?= e($measure) ?>">
                <?php foreach ($missing as $entityId): ?>
                <label class="entity-option"><input type="checkbox" name="sensors[<?= e($measure) ?>][]" value="<?= e($entityId) ?>" checked><span><?= e($entityId) ?> <small>not in Home Assistant now</small></span></label>
                <?php endforeach; ?>
                <?php foreach ($entities[$measure] as $entity): ?>
                <label class="entity-option"><input type="checkbox" name="sensors[<?= e($measure) ?>][]" value="<?= e($entity['entity_id']) ?>"<?= in_array($entity['entity_id'], $chosen, true) ? ' checked' : '' ?>><span><?= e($entity['name']) ?> <small><?= e($entity['entity_id']) ?><?= $entity['state'] !== '' ? ' · ' . e($entity['state'] . ($entity['unit'] !== '' ? ' ' . $entity['unit'] : '')) : '' ?></small></span></label>
                <?php endforeach; ?>
                <?php if ($entities[$measure] === [] && $missing === []): ?>
                <p class="quiet">No <?= e(strtolower($label)) ?> sensors found in Home Assistant.</p>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <textarea name="sensors[<?= e($measure) ?>]" rows="2" placeholder="sensor.<?= e($example . '_' . $measure) ?>"><?= e(implode("\n", $sensors[$measure])) ?></textarea>
            <?php endif; ?>
        </fieldset>
        <?php endforeach; ?>
    </section>

    <p class="form-actions">
        <button type="submit"><?= $isNew ? 'Add room' : 'Save room' ?></button>
        <a role="button" class="btn-outline" href="<?= e($isNew ? url('rooms') : url('room', ['id' => $room['id']])) ?>">Cancel</a>
    </p>
</form>
