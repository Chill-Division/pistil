<?php
/** The changelog, newest release first. */
?>
<header class="page-header">
    <span class="eyebrow"><a href="<?= e(url('settings')) ?>">Settings</a></span>
    <h1>What's new</h1>
</header>
<article class="panel prose">
    <?= $changelog !== '' ? $changelog : '<p class="quiet">No changelog in this build.</p>' ?>
</article>
