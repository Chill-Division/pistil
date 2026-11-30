<?php

/**
 * What's new after an update (src/WhatsNew.php): a new install never sees
 * it, an install that's in use sees what it hasn't, once for everyone, and
 * the pop-up on the pages comes and goes with it.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Db;
use Pistil\Settings;
use Pistil\WhatsNew;

$changelog = <<<'MD'
    ## 0.3.0

    - **Three.** The newest.

    ## 0.2.0

    - **Two.** The one before.

    ## 0.1.0

    The first.
    MD;

// --- Reading the changelog ------------------------------------------------------------------
check('Each version is a section, newest first', array_column(WhatsNew::sections($changelog), 'version'), ['0.3.0', '0.2.0', '0.1.0']);
check('with its own lines, blank ones trimmed', WhatsNew::sections($changelog)[1]['lines'], ['- **Two.** The one before.']);
check("PISTIL's own changelog starts with the version it is", WhatsNew::sections(WhatsNew::changelog())[0]['version'], Pistil\VERSION);

// --- A new install ---------------------------------------------------------------------------
$pdo = freshDb();
check('A new install has nothing to show', WhatsNew::toShow($pdo, $changelog, '0.3.0'), null);
check('and counts the version it started on as seen', Settings::meta($pdo, 'whats_new_seen'), '0.3.0');
check('The next update shows just that update', array_column(WhatsNew::sections($changelog), 'version')[0], '0.3.0');
$next = WhatsNew::toShow($pdo, "## 0.4.0\n\n- Four.\n\n" . $changelog, '0.4.0');
check('so 0.4.0 shows its own notes, not a label for each', [$next['version'], $next['several'], strpos($next['html'], 'Four.') !== false, strpos($next['html'], 'The newest') === false], ['0.4.0', false, true, true]);

// --- An install from before What's new --------------------------------------------------------
$pdo = freshDb();
makeRoom($pdo);
$shown = WhatsNew::toShow($pdo, $changelog, '0.3.0');
check('An install in use from before this sees only the newest notes', [$shown['version'], $shown['several'], strpos($shown['html'], 'The newest') !== false, strpos($shown['html'], 'The one before') === false], ['0.3.0', false, true, true]);
check('Closing it for an older version counts for nothing', WhatsNew::markSeen($pdo, '0.2.0', '0.3.0'), false);
check('Closing it for this one counts', WhatsNew::markSeen($pdo, '0.3.0', '0.3.0'), true);
check('and then there is nothing to show, for anyone', WhatsNew::toShow($pdo, $changelog, '0.3.0'), null);

// --- Skipping versions --------------------------------------------------------------------------
Settings::setMeta($pdo, 'whats_new_seen', '0.1.0');
$both = WhatsNew::toShow($pdo, $changelog, '0.3.0');
check('Jumping from 0.1.0 to 0.3.0 shows both newer versions, each labelled', [$both['several'], substr_count($both['html'], 'whats-new-label'), strpos($both['html'], 'PISTIL 0.3.0') < strpos($both['html'], 'PISTIL 0.2.0')], [true, 2, true]);
check('Going back to an older version shows nothing', WhatsNew::toShow($pdo, $changelog, '0.0.9'), null);
Settings::setMeta($pdo, 'whats_new_seen', '0.3.0');
check('Nor does a version older than the one seen', WhatsNew::toShow($pdo, $changelog, '0.2.0'), null);

// --- On the pages --------------------------------------------------------------------------------
// The app's own database, in use (a room) and from before What's new
$pdo = Db::open(Pistil\Config::dbPath());
makeRoom($pdo);
$base = startApp();
$page = request($base . '?p=today');
check('After an update, a page carries the pop-up for this version', [strpos($page['body'], 'data-whats-new') !== false, strpos($page['body'], "What's new in PISTIL " . Pistil\VERSION) !== false], [true, true]);
preg_match('/name="pistil-token" content="([^"]+)"/', $page['body'], $m);
$seen = request($base . '?p=whats-new-seen', ['_token' => $m[1] ?? '', 'version' => Pistil\VERSION], ['X-Pistil-Fetch' => '1']);
check('Closing it is recorded', [$seen['status'], json_decode($seen['body'], true)['ok'] ?? null], [200, true]);
check('and the next page has no pop-up', strpos(request($base . '?p=today')['body'], 'data-whats-new') === false, true);
check("The What's new page still shows the changelog", strpos(request($base . '?p=whats-new')['body'], '<h2>') !== false || strpos(request($base . '?p=whats-new')['body'], '<li>') !== false, true);

finish();
