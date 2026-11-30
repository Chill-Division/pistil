<?php
/**
 * Settings: what new cultivars and rooms start with, the Home Assistant
 * connection and the ready-made dashboard card, and how much is stored.
 */
use Pistil\Dates;
use Pistil\Photos;

$when = static function (?string $stamp): string {
    if ($stamp === null || $stamp === '') {
        return 'not yet';
    }
    $at = new DateTimeImmutable($stamp);
    return Dates::short($at->format('Y-m-d')) . ', ' . $at->format('g:i a');
};
?>
<header class="page-header">
    <span class="eyebrow">Settings</span>
    <h1>Settings</h1>
</header>

<?php if ($error !== ''): ?>
<p class="status-message error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></p>
<?php endif; ?>

<section class="panel" id="dashboard">
    <h2>Home Assistant dashboard</h2>
    <?php if (!$connected): ?>
    <p class="callout">PISTIL isn't running inside Home Assistant here, so it can't send anything to it.</p>
    <?php else: ?>
    <p class="section-intro">
        PISTIL keeps these entities up to date in Home Assistant, for dashboards and automations.
        Last sent <?= e($when($sentAt)) ?>.
    </p>
    <?php if ($sensorError !== ''): ?>
    <p class="status-message error"><?= icon('alert') ?><span>The last try didn't work. <?= e($sensorError) ?></span></p>
    <?php endif; ?>
    <?php endif; ?>
    <ul class="entity-summary">
        <?php foreach ($entities as $entityId => $entity): ?>
        <li><code><?= e($entityId) ?></code> <span class="quiet"><?= e($entity['state']) ?></span></li>
        <?php endforeach; ?>
    </ul>
    <h3>A card for your dashboard</h3>
    <p class="section-intro">In Home Assistant, edit a dashboard, add a card, pick Manual and paste this in. It lists what's coming up, like "In 3 days · Take 108 Cultivar A clones for GR2". For each room, a Tile or Entities card with its <code>sensor.pistil_</code> entity shows where it's up to.</p>
    <fieldset class="card-looks">
        <legend>Its look</legend>
        <?php foreach (\Pistil\HaSensors::CARD_LOOKS as $look => $label): ?>
        <label class="radio-row"><input type="radio" name="card_look" value="<?= e($look) ?>" data-card-look<?= $look === 'plain' ? ' checked' : '' ?>><span><?= e($label) ?></span></label>
        <?php endforeach; ?>
    </fieldset>
    <?php foreach ($cards as $look => $yaml): ?>
    <div class="code-block" data-card-block="<?= e($look) ?>">
        <pre id="dashboard-card-<?= e($look) ?>"><?= e($yaml) ?></pre>
        <button type="button" class="btn-outline btn-sm" data-copy="dashboard-card-<?= e($look) ?>"><?= icon('copy') ?>Copy</button>
    </div>
    <?php endforeach; ?>
    <?php if ($connected): ?>
    <form method="post" action="<?= e(url('ha-push')) ?>">
        <?= token_field() ?>
        <button type="submit" class="btn-outline btn-sm">Send to Home Assistant now</button>
    </form>
    <p class="quiet">Climate last worked out <?= e($when($climateAt)) ?>.<?= $climateError !== '' ? ' The last try said: ' . e($climateError) : '' ?></p>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>New cultivars and rooms start with</h2>
    <form method="post" action="<?= e(url('settings-save')) ?>">
        <?= token_field() ?>
        <div class="grid-fields">
            <label>Days to root clones<input type="number" name="rooting_days" value="<?= e($settings['rooting_days']) ?>" min="0" max="120" required></label>
            <label>Vege days<input type="number" name="vege_days" value="<?= e($settings['vege_days']) ?>" min="0" max="180" required></label>
            <label>Flower days<input type="number" name="flower_days" value="<?= e($settings['flower_days']) ?>" min="1" max="180" required></label>
            <label>Dry days<input type="number" name="dry_days" value="<?= e($settings['dry_days']) ?>" min="0" max="120" required></label>
            <label>Plants per m²<input type="text" inputmode="decimal" name="plants_per_m2" value="<?= e($settings['plants_per_m2']) ?>" required></label>
            <label>Extra clones (%)<input type="number" name="clone_extra_pct" value="<?= e($settings['clone_extra_pct']) ?>" min="0" max="200" required></label>
            <label><?= e($settings['fade_label']) ?> days<input type="number" name="fade_days" value="<?= e($settings['fade_days']) ?>" min="0" max="60" required></label>
            <label>Defoliate on flower day<input type="number" name="defoliate_day" value="<?= e($settings['defoliate_day']) ?>" min="0" max="180" required></label>
            <label>Room reset days<input type="number" name="reset_days" value="<?= e($settings['reset_days']) ?>" min="0" max="60" required></label>
        </div>
        <label>Name of the fade
            <input type="text" name="fade_label" value="<?= e($settings['fade_label']) ?>" maxlength="40" required>
            <small>Its checkpoint is called Start <?= e($settings['fade_label']) ?>. Grows already planned keep the name they had.</small>
        </label>

        <h3 id="batch-ids">Batch IDs</h3>
        <p class="section-intro">Each cultivar in a grow is a batch. Its ID is made from this format when the grow is planned, and you can change any one on its grow's page. Until the batch starts, its ID follows its date and this format. After that, it never changes by itself.</p>
        <div class="grid-fields">
            <label>Format
                <input type="text" name="batch_format" value="<?= e($settings['batch_format']) ?>" maxlength="80" required spellcheck="false" autocomplete="off">
                <small>Today, <?= e($sample['name']) ?> in <?= e($sample['room']) ?> would be <strong><?= e($example) ?></strong></small>
            </label>
            <label>The date in it is
                <select name="batch_date">
                    <?php foreach (\Pistil\Batches::DATES as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= $settings['batch_date'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="hint-box" id="batch-options">
            <p class="hint-title"><?= icon('info') ?>What a batch ID can use, and what each gives today for <?= e($sample['name']) ?><?= $sample['abbreviation'] !== '' ? ' (' . e($sample['abbreviation']) . ')' : '' ?> in <?= e($sample['room']) ?></p>
            <table class="token-table">
                <tbody>
                    <?php foreach ($tokens as $token): ?>
                    <tr><td><code><?= e($token['token']) ?></code></td><td><?= e($token['meaning']) ?></td><td class="token-gives"><?= e($token['gives']) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="quiet">Anything else is kept as typed. Spaces and most symbols are left out of IDs, but full stops, slashes, hyphens and underscores stay. Give a cultivar an abbreviation on its page.</p>
        </div>
        <button type="submit">Save settings</button>
    </form>
</section>

<section class="panel">
    <h2>Storage</h2>
    <p>
        <?= $photos['count'] === 0 ? 'No photos yet.' : e(plural($photos['count'], 'photo', 'photos') . ', ' . Photos::size($photos['bytes']) . '.') ?>
        The database is <?= e(Photos::size($dbBytes)) ?>.
    </p>
    <p class="quiet">Everything is kept inside the app, so it's in your Home Assistant backups. PISTIL stops for the moment a backup takes, so the copy is never half-written.</p>
</section>

<section class="panel" id="log">
    <h2>Log</h2>
    <?php if ($problems === []): ?>
    <p class="quiet"><?= icon('circle-check') ?>No warnings or errors logged.</p>
    <?php else: ?>
    <p class="section-intro">The latest warnings and errors. Errors have a reference, which the page that went wrong showed too.</p>
    <ul class="log-summary">
        <?php foreach ($problems as $entry): ?>
        <li class="log-<?= e($entry['level']) ?>"><span class="log-level"><?= $entry['level'] === 'error' ? 'Error' : 'Warning' ?></span> <?= e($entry['msg']) ?><?= $entry['ref'] !== '' ? ' <span class="quiet">' . e($entry['ref']) . '</span>' : '' ?></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <p class="actions">
        <a role="button" class="btn-outline btn-sm" href="<?= e(url('logs')) ?>">See the log</a>
        <a role="button" class="btn-outline btn-sm" href="<?= e(url('logs-download')) ?>">Download it for support</a>
    </p>
</section>

<section class="panel">
    <h2>About</h2>
    <p>PISTIL <?= e($version) ?>, Planning, Images, Schedules, Timelines, Insights and Logs. Made by Chill Division.</p>
    <p><a class="btn-link" href="<?= e(url('whats-new')) ?>">What's new<?= icon('chevron-right') ?></a></p>
</section>
