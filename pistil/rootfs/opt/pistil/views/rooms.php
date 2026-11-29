<?php
/** Every room at a glance, the button to add one, and any retired rooms. */
?>
<header class="page-header page-header-row">
    <div>
        <span class="eyebrow">Rooms</span>
        <h1>Your rooms</h1>
    </div>
    <a role="button" href="<?= e(url('room-edit')) ?>"><?= icon('plus') ?>Add a room</a>
</header>

<?php if ($rooms === []): ?>
<section class="panel empty-state">
    <div class="icon-tile"><?= icon('home') ?></div>
    <h2>No rooms yet</h2>
    <p>Add each cultivation room with its canopy in square metres and how many days it takes to clean and reset.</p>
</section>
<?php else: ?>
<div class="room-grid">
    <?php foreach ($rooms as $view): ?>
    <?= partial('room_card', ['view' => $view]) ?>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($retired !== []): ?>
<details class="retired">
    <summary>Retired rooms (<?= count($retired) ?>)</summary>
    <ul class="plain-list">
        <?php foreach ($retired as $room): ?>
        <li><a href="<?= e(url('room', ['id' => $room['id']])) ?>"><?= e($room['name']) ?></a></li>
        <?php endforeach; ?>
    </ul>
</details>
<?php endif; ?>
