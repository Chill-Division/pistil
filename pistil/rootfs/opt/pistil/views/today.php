<?php
/**
 * Today: what needs doing now (due today or overdue), what's coming up in
 * the next two weeks, and every room at a glance.
 */
use Pistil\Dates;

?>
<header class="page-header">
    <span class="eyebrow">Today</span>
    <h1><?= e(Dates::full($today)) ?></h1>
</header>

<?php if ($rooms === []): ?>
<section class="panel empty-state">
    <div class="icon-tile"><?= icon('home') ?></div>
    <h2>Start with your rooms</h2>
    <p>Add each cultivation room with its canopy and how long it takes to clean and reset. Then add your cultivars and plan the first grow.</p>
    <a role="button" href="<?= e(url('room-edit')) ?>"><?= icon('plus') ?>Add a room</a>
</section>
<?php else: ?>

<?php if (!$hasCultivars): ?>
<p class="callout">Next, add the cultivars you grow, with the beats each needs to hit. <a href="<?= e(url('cultivar-edit')) ?>">Add a cultivar</a></p>
<?php endif; ?>

<section class="section">
    <h2>Needs doing</h2>
    <?php if ($needsDoing === []): ?>
    <p class="quiet"><?= icon('circle-check') ?>Nothing due today.</p>
    <?php else: ?>
    <ul class="cp-list">
        <?php foreach ($needsDoing as $c): ?>
        <?= partial('checkpoint_row', ['c' => $c, 'withRoom' => true]) ?>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>

<section class="section">
    <h2>Coming up</h2>
    <?php if ($comingUp === []): ?>
    <p class="quiet">Nothing in the next two weeks.</p>
    <?php else: ?>
    <ul class="cp-list">
        <?php foreach ($comingUp as $c): ?>
        <?= partial('checkpoint_row', ['c' => $c, 'withRoom' => true]) ?>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</section>

<section class="section">
    <div class="section-head">
        <h2>Rooms</h2>
        <a class="btn-link" href="<?= e(url('plan')) ?>"><?= icon('plus') ?>Plan a grow</a>
    </div>
    <div class="room-grid">
        <?php foreach ($rooms as $view): ?>
        <?= partial('room_card', ['view' => $view]) ?>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
