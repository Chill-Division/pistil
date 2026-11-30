<?php
/**
 * Around every page: <head>, the app bar and menu (the GRACe layout), the
 * message from the last form, and the scripts. $content is the page.
 *
 * Every address is relative. Home Assistant shows PISTIL under a deep
 * ingress path, so anything starting with / would leave it.
 */
$title = $title ?? 'PISTIL';
$nav = $nav ?? '';
$message = $message ?? '';
$v = rawurlencode((string) $version);
$menu = [
    'today' => 'Today',
    'rooms' => 'Rooms',
    'cultivars' => 'Cultivars',
    'settings' => 'Settings',
];
?><!doctype html>
<html lang="en-NZ" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <meta name="pistil-token" content="<?= e($token) ?>">
    <title><?= e($title) ?> · PISTIL</title>
    <link rel="icon" href="icons/pistil-mark.svg?v=<?= $v ?>" type="image/svg+xml">
    <!-- Sets the saved theme before the page draws, so it never flashes the wrong one -->
    <script src="js/theme.js?v=<?= $v ?>"></script>
    <link rel="preload" href="fonts/inter/inter-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="css/vendor/pico.min.css?v=<?= $v ?>">
    <link rel="stylesheet" href="css/pistil.css?v=<?= $v ?>">
</head>
<body>
    <header class="app-header">
        <nav class="app-nav">
            <a class="nav-brand" href="<?= e(url('today')) ?>">
                <span class="nav-brand-mark" aria-hidden="true"><?= icon('flower') ?></span>
                <span class="nav-brand-text">
                    <strong>PISTIL</strong>
                    <small class="nav-brand-sub">v<?= e($version) ?></small>
                </span>
                <span class="nav-brand-maker">
                    <span class="nav-brand-by">by</span>
                    <img class="nav-maker-logo logo-for-light" src="icons/chill-division-logo-black.svg?v=<?= $v ?>" alt="Chill Division" width="68" height="34">
                    <img class="nav-maker-logo logo-for-dark" src="icons/chill-division-logo-white.svg?v=<?= $v ?>" alt="Chill Division" width="68" height="34">
                </span>
            </a>
            <input type="checkbox" id="nav-toggle" class="nav-toggle">
            <label for="nav-toggle" class="nav-toggle-label" aria-label="Menu"><span class="hamburger"></span></label>
            <ul class="nav-menu">
                <?php foreach ($menu as $page => $label): ?>
                <li><a href="<?= e(url($page)) ?>"<?= $nav === $page ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?></a></li>
                <?php endforeach; ?>
                <li><button type="button" class="theme-toggle" id="theme-toggle" aria-label="Switch between light and dark"><?= icon('moon', 'icon-moon') ?><?= icon('sun', 'icon-sun') ?></button></li>
            </ul>
        </nav>
    </header>
    <main class="container">
        <?php if ($message !== ''): ?>
        <p class="status-message success" role="status"><?= icon('circle-check') ?><span><?= e($message) ?></span></p>
        <?php endif; ?>
        <?= $content ?>
    </main>
    <?php if (!empty($whatsNew)): ?>
    <!-- After an update: what changed, once for everyone here (src/WhatsNew.php, js/pistil.js) -->
    <dialog class="p-modal whats-new" data-whats-new data-version="<?= e($whatsNew['version']) ?>" aria-labelledby="whats-new-title">
        <article>
            <h3 id="whats-new-title">What's new in PISTIL <?= e($whatsNew['version']) ?></h3>
            <p class="quiet">PISTIL has been updated. Here's what changed.</p>
            <div class="whats-new-notes prose" data-whats-new-notes><?= $whatsNew['html'] ?></div>
            <footer>
                <button type="button" class="btn-outline" data-whats-new-more hidden>Show more</button>
                <button type="button" data-whats-new-close>Got it</button>
            </footer>
        </article>
    </dialog>
    <?php endif; ?>
    <script src="js/pistil.js?v=<?= $v ?>"></script>
    <script src="js/photos.js?v=<?= $v ?>"></script>
</body>
</html>
