<?php
/**
 * Add or edit a cultivar: its beats, and its extra checkpoints (like
 * Defoliate on flower day 21), each hung off a stage of the grow.
 */
use Pistil\Cultivars;

$isNew = (int) $cultivar['id'] === 0;
$extras = array_values($cultivar['extras'] ?? []);
// Room for two more
$extras[] = ['name' => '', 'when' => 'flower_day', 'days' => ''];
$extras[] = ['name' => '', 'when' => 'flower_day', 'days' => ''];
$field = static fn (string $key): string => e($cultivar[$key] ?? '');
?>
<header class="page-header">
    <span class="eyebrow"><a href="<?= e(url('cultivars')) ?>">Cultivars</a></span>
    <h1><?= $isNew ? 'Add a cultivar' : 'Edit ' . e($cultivar['name']) ?></h1>
</header>

<?php if ($error !== ''): ?>
<p class="status-message error" role="alert"><?= icon('alert') ?><span><?= e($error) ?></span></p>
<?php endif; ?>

<form method="post" action="<?= e(url('cultivar-save')) ?>" class="stack-form">
    <?= token_field() ?>
    <input type="hidden" name="id" value="<?= e($cultivar['id']) ?>">

    <section class="panel">
        <h2>The beats</h2>
        <div class="grid-fields grid-name">
            <label>Name
                <input type="text" name="name" value="<?= $field('name') ?>" maxlength="60" required autocomplete="off">
            </label>
            <label>Abbreviation <span class="quiet">(optional)</span>
                <input type="text" name="abbreviation" value="<?= $field('abbreviation') ?>" maxlength="<?= Cultivars::ABBREVIATION_LENGTH ?>" autocomplete="off" spellcheck="false" placeholder="Like CA">
                <small>Batch IDs end with it in place of the name, like 261214-CA.</small>
            </label>
        </div>
        <div class="grid-fields">
            <label>Days to root clones
                <input type="number" name="rooting_days" value="<?= $field('rooting_days') ?>" min="0" max="120" required>
                <small>From taking clones to going into the room.</small>
            </label>
            <label>Preferred vege days
                <input type="number" name="vege_days" value="<?= $field('vege_days') ?>" min="0" max="180" required>
                <small>In the room, before the flip.</small>
            </label>
            <label>Flower days
                <input type="number" name="flower_days" value="<?= $field('flower_days') ?>" min="1" max="180" required data-weeks>
                <small data-weeks-out>From the flip to harvest. 63 days is 9 weeks.</small>
            </label>
            <label>Dry days
                <input type="number" name="dry_days" value="<?= $field('dry_days') ?>" min="0" max="120" required>
            </label>
            <label>Plants per m²
                <input type="text" inputmode="decimal" name="plants_per_m2" value="<?= $field('plants_per_m2') ?>" required>
            </label>
            <label>Extra clones (%)
                <input type="number" name="clone_extra_pct" value="<?= $field('clone_extra_pct') ?>" min="0" max="200" required>
                <small>Taken over the plants needed, for any that don't make it. 20% of 90 plants is 108 clones.</small>
            </label>
            <label><?= e($fadeLabel) ?> days
                <input type="number" name="fade_days" value="<?= $field('fade_days') ?>" min="0" max="60" required>
                <small>The last days before harvest. 0 for none.</small>
            </label>
        </div>
    </section>

    <section class="panel">
        <h2>Extra checkpoints</h2>
        <p class="section-intro">Anything else this cultivar needs on the day, like defoliating on flower day 21 or checking trichomes 5 days before harvest. Leave a row empty to remove it.</p>
        <div class="extras-table">
            <?php foreach ($extras as $i => $x): ?>
            <div class="extra-row">
                <label>What
                    <input type="text" name="extras[<?= $i ?>][name]" value="<?= e($x['name']) ?>" maxlength="60" placeholder="Defoliate">
                </label>
                <label>When
                    <select name="extras[<?= $i ?>][when]">
                        <?php foreach (Cultivars::WHEN as $key => $when): ?>
                        <option value="<?= e($key) ?>"<?= ($x['when'] ?? '') === $key ? ' selected' : '' ?>><?= e($when['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Day or days
                    <input type="number" name="extras[<?= $i ?>][days]" value="<?= e($x['days']) ?>" min="0" max="365">
                </label>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="panel">
        <h2>Notes</h2>
        <textarea name="notes" rows="3" maxlength="2000" placeholder="Breeder, mother plant, anything else"><?= $field('notes') ?></textarea>
    </section>

    <p class="form-actions">
        <button type="submit"><?= $isNew ? 'Add cultivar' : 'Save cultivar' ?></button>
        <a role="button" class="btn-outline" href="<?= e(url('cultivars')) ?>">Cancel</a>
    </p>
</form>

<?php if (!$isNew): ?>
<form method="post" action="<?= e(url('cultivar-retire')) ?>" class="danger-zone" data-confirm="Retire <?= e($cultivar['name']) ?>? It leaves the library and the plan form. Grows already planned keep it." data-confirm-button="Retire cultivar">
    <?= token_field() ?><input type="hidden" name="id" value="<?= e($cultivar['id']) ?>">
    <button type="submit" class="btn-outline btn-danger btn-sm">Retire this cultivar</button>
</form>
<?php endif; ?>
