<?php
/**
 * Every photo of a grow, newest day first, each day with its grow day
 * ("Flower day 23"). Tap one to see it big. Earlier grows of the same
 * cultivars are linked at the bottom, to look back on.
 */
use Pistil\Dates;
use Pistil\Stage;

$open = $grow['cancelled_at'] === null;
$count = array_sum(array_map('count', $byDay));
?>
<header class="page-header page-header-row">
    <div>
        <span class="eyebrow"><a href="<?= e(url('grow', ['id' => $grow['id']])) ?>"><?= e($grow['code']) ?></a> · Photos</span>
        <h1>Photos</h1>
        <p><?= e(plural($count, 'photo', 'photos')) ?> of <?= e($grow['code']) ?> in <?= e($grow['room_name']) ?>.</p>
    </div>
    <?php if ($open): ?>
    <div class="header-actions">
        <?= partial('photo_button', ['growId' => $grow['id']]) ?>
        <?php if (count($cultivars) > 1): ?>
        <?php foreach ($cultivars as $gc): ?>
        <?= partial('photo_button', ['growId' => $grow['id'], 'cultivarId' => $gc['id'], 'label' => 'Photo of ' . $gc['name'], 'class' => 'btn-outline']) ?>
        <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</header>

<?php if ($byDay === []): ?>
<p class="quiet" data-photo-empty>No photos of this grow yet.</p>
<?php endif; ?>
<div data-photo-grid="<?= e($grow['id']) ?>" data-photo-days>
    <?php foreach ($byDay as $date => $photos):
        $dayLabel = Stage::dayOf($checkpoints, $date); ?>
    <section class="photo-day">
        <h2><?= e($dayLabel ?? Dates::short($date)) ?> <small><?= e(Dates::shortWithYear($date, $today)) ?></small></h2>
        <div class="photo-grid">
            <?php foreach ($photos as $photo):
                $taken = new DateTimeImmutable($photo['taken_at']); ?>
            <figure class="photo-card">
                <a href="<?= e(url('photo', ['id' => $photo['id']])) ?>" data-lightbox data-caption="<?= e(trim(($dayLabel ? $dayLabel . ' · ' : '') . Dates::short($date) . ', ' . $taken->format('g:i a') . ($photo['caption'] !== '' ? ' · ' . $photo['caption'] : ''))) ?>">
                    <img src="<?= e(url('photo', ['id' => $photo['id'], 's' => 't'])) ?>" alt="<?= e($photo['caption'] !== '' ? $photo['caption'] : 'Photo from ' . Dates::short($date)) ?>" loading="lazy" width="240" height="180">
                </a>
                <figcaption>
                    <?php if ($photo['cultivar_name']): ?><span class="chip"><?= e($photo['cultivar_name']) ?></span><?php endif; ?>
                    <?= $photo['caption'] !== '' ? e($photo['caption']) : '' ?>
                    <small class="quiet"><?= e($taken->format('g:i a')) ?><?= $photo['uploaded_by'] !== '' ? ' · ' . e($photo['uploaded_by']) : '' ?></small>
                    <details class="photo-edit">
                        <summary>Edit</summary>
                        <form method="post" action="<?= e(url('photo-caption')) ?>" class="inline-form">
                            <?= token_field() ?>
                            <input type="hidden" name="id" value="<?= e($photo['id']) ?>">
                            <input type="hidden" name="back" value="<?= e(url('photos', ['grow' => $grow['id']])) ?>">
                            <input type="text" name="caption" value="<?= e($photo['caption']) ?>" maxlength="200" placeholder="Caption" aria-label="Caption">
                            <button type="submit" class="btn-sm">Save</button>
                        </form>
                        <form method="post" action="<?= e(url('photo-delete')) ?>" data-confirm="Delete this photo? It can't be brought back." data-confirm-button="Delete photo">
                            <?= token_field() ?>
                            <input type="hidden" name="id" value="<?= e($photo['id']) ?>">
                            <button type="submit" class="btn-outline btn-danger btn-sm"><?= icon('trash') ?>Delete</button>
                        </form>
                    </details>
                </figcaption>
            </figure>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endforeach; ?>
</div>

<?php if ($others !== []): ?>
<section class="section">
    <h2>Look back</h2>
    <p class="quiet">Earlier grows with the same cultivars.</p>
    <ul class="plain-list look-back">
        <?php foreach ($others as $other): ?>
        <li><a href="<?= e(url('photos', ['grow' => $other['id']])) ?>"><?= e($other['code']) ?></a> <span class="quiet">in <?= e($other['room_name']) ?>, <?= e(plural((int) $other['photos'], 'photo', 'photos')) ?></span></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
