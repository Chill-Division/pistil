<?php
/**
 * The Add photo button. On a phone it offers the camera or the photo
 * library. js/photos.js shrinks each photo and sends it, without leaving
 * the page.
 *
 * Needs $growId. Optional: $cultivarId, $label, $class.
 */
?>
<label class="photo-button<?= isset($class) ? ' ' . e($class) : '' ?>" role="button" tabindex="0">
    <?= icon('camera') ?><span><?= e($label ?? 'Add photo') ?></span>
    <input type="file" accept="image/*" multiple class="visually-hidden" data-photo-upload data-grow="<?= e($growId) ?>"<?= !empty($cultivarId) ? ' data-cultivar="' . e($cultivarId) . '"' : '' ?>>
</label>
