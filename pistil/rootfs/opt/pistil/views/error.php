<?php
/** When something can't be done or found. $title and $message say what. */
?>
<section class="panel error-panel">
    <div class="icon-tile icon-tile-danger"><?= icon('alert') ?></div>
    <h1><?= e($title ?? "That didn't work") ?></h1>
    <p><?= e($message ?? '') ?></p>
    <?php if (($ref ?? '') !== ''): ?>
    <p class="quiet">If it happens again, the reference is <strong><?= e($ref) ?></strong>. It's in the log on the Settings page, with the details for whoever looks into it.</p>
    <?php endif; ?>
    <p class="actions">
        <a role="button" class="btn-outline" href="<?= e(url('today')) ?>" data-back>Go back</a>
    </p>
</section>
