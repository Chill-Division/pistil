<?php
/**
 * PISTIL's log, newest first: what it did and what went wrong, for whoever
 * looks into a problem. Download it to send to support.
 */
use Pistil\Dates;

$level = static fn (string $l): string => ['error' => 'Error', 'warning' => 'Warning'][$l] ?? 'Note';
?>
<header class="page-header page-header-row">
    <div>
        <span class="eyebrow"><a href="<?= e(url('settings')) ?>">Settings</a></span>
        <h1>Log</h1>
        <p>What PISTIL did and what went wrong, newest first. Errors have a reference, which the page that went wrong showed too.</p>
    </div>
    <div class="header-actions">
        <a role="button" class="btn-outline" href="<?= e(url('logs-download')) ?>"><?= icon('download') ?>Download the log</a>
    </div>
</header>

<p class="log-filter">
    <a href="<?= e(url('logs')) ?>"<?= !$problemsOnly ? ' class="active" aria-current="page"' : '' ?>>Everything</a>
    <a href="<?= e(url('logs', ['show' => 'problems'])) ?>"<?= $problemsOnly ? ' class="active" aria-current="page"' : '' ?>>Warnings and errors</a>
</p>

<?php if ($entries === []): ?>
<p class="quiet"><?= icon('circle-check') ?><?= $problemsOnly ? 'No warnings or errors.' : 'Nothing logged yet.' ?></p>
<?php else: ?>
<ol class="log-list">
    <?php foreach ($entries as $entry):
        $at = $entry['t'] !== '' ? new DateTimeImmutable($entry['t']) : null; ?>
    <li class="log-entry log-<?= e($entry['level']) ?>">
        <div class="log-head">
            <span class="log-level"><?= $entry['level'] === 'error' ? icon('alert') : '' ?><?= e($level($entry['level'])) ?></span>
            <span class="log-when"><?= $at ? e(Dates::short($at->format('Y-m-d')) . ', ' . $at->format('g:i:s a')) : '' ?></span>
            <?php if ($entry['ref'] !== ''): ?><span class="log-ref">Reference <?= e($entry['ref']) ?></span><?php endif; ?>
        </div>
        <p class="log-msg"><?= e($entry['msg']) ?></p>
        <p class="log-meta quiet"><?= e(implode(' · ', array_filter([$entry['where'], $entry['user'], $entry['v'] !== '' ? 'version ' . $entry['v'] : '']))) ?></p>
        <?php if (!empty($entry['data'])): ?>
        <details class="log-data">
            <summary>Details</summary>
            <pre><?php foreach ((array) $entry['data'] as $key => $value): ?><?= e($key) ?> = <?= e(is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)) ?>

<?php endforeach; ?></pre>
        </details>
        <?php endif; ?>
    </li>
    <?php endforeach; ?>
</ol>
<?php endif; ?>
