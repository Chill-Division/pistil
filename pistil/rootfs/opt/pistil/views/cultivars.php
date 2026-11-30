<?php
/** The cultivar library: each strain's beats, and its extra checkpoints. */
use Pistil\Cultivars;
use Pistil\Input;

?>
<header class="page-header page-header-row">
    <div>
        <span class="eyebrow">Library</span>
        <h1>Cultivars</h1>
        <p>The beats each cultivar needs to hit. A grow takes a copy when it's planned, so changes here are for the next grows.</p>
    </div>
    <a role="button" href="<?= e(url('cultivar-edit')) ?>"><?= icon('plus') ?>Add a cultivar</a>
</header>

<?php if ($cultivars === []): ?>
<section class="panel empty-state">
    <div class="icon-tile"><?= icon('sprout') ?></div>
    <h2>No cultivars yet</h2>
    <p>Add each cultivar with its rooting, vege, flower and dry days, plants per m², Athena Fade and the days it likes defoliating.</p>
</section>
<?php else: ?>
<div class="cultivar-grid">
    <?php foreach ($cultivars as $c): ?>
    <article class="cultivar-card">
        <header>
            <h3><a href="<?= e(url('cultivar-edit', ['id' => $c['id']])) ?>"><?= e($c['name']) ?></a><?php if ($c['abbreviation'] !== ''): ?> <span class="abbr-chip" title="Its abbreviation, for batch IDs"><?= e($c['abbreviation']) ?></span><?php endif; ?></h3>
            <a class="btn-link" href="<?= e(url('cultivar-edit', ['id' => $c['id']])) ?>"><?= icon('pencil') ?>Edit</a>
        </header>
        <dl class="beats">
            <div><dt>Rooting</dt><dd><?= e(plural((int) $c['rooting_days'], 'day', 'days')) ?></dd></div>
            <div><dt>Vege</dt><dd><?= e(plural((int) $c['vege_days'], 'day', 'days')) ?></dd></div>
            <div><dt>Flower</dt><dd><?= e(Cultivars::daysAndWeeks((int) $c['flower_days'])) ?></dd></div>
            <div><dt>Dry</dt><dd><?= e(plural((int) $c['dry_days'], 'day', 'days')) ?></dd></div>
            <div><dt>Plants per m²</dt><dd><?= e(Input::formatNumber((float) $c['plants_per_m2'])) ?></dd></div>
            <div><dt>Extra clones</dt><dd><?= (int) $c['clone_extra_pct'] ?>%</dd></div>
            <div><dt><?= e($fadeLabel) ?></dt><dd><?= (int) $c['fade_days'] > 0 ? e(plural((int) $c['fade_days'], 'day', 'days')) : 'None' ?></dd></div>
        </dl>
        <?php if ($extras[$c['id']] !== []): ?>
        <ul class="extras">
            <?php foreach ($extras[$c['id']] as $x): ?>
            <li><?= e($x['name']) ?>, <?= e(Cultivars::describeExtra($x)) ?></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <?php if ($c['notes'] !== ''): ?><p class="quiet"><?= nl2br(e($c['notes'])) ?></p><?php endif; ?>
    </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($retired !== []): ?>
<details class="retired">
    <summary>Retired cultivars (<?= count($retired) ?>)</summary>
    <ul class="plain-list">
        <?php foreach ($retired as $c): ?>
        <li>
            <?= e($c['name']) ?>
            <form method="post" action="<?= e(url('cultivar-restore')) ?>" class="inline">
                <?= token_field() ?><input type="hidden" name="id" value="<?= e($c['id']) ?>">
                <button type="submit" class="btn-outline btn-sm">Bring it back</button>
            </form>
        </li>
        <?php endforeach; ?>
    </ul>
</details>
<?php endif; ?>
