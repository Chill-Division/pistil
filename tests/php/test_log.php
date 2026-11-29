<?php

/**
 * The log (src/Log.php): entries and references, newest first, rotating so
 * it stays small, the plain-text download, never breaking PISTIL when it
 * can't be written, PHP warnings caught, the background loop logging each
 * problem once, and the error page and log page in a real server.
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

use Pistil\Db;
use Pistil\HomeAssistant;
use Pistil\Log;
use Pistil\Settings;
use Pistil\Worker;

at('2026-11-30 09:00');
Log::context('test', 'Sam');

// --- Entries ------------------------------------------------------------------------------
Log::info('PISTIL started', ['php' => PHP_VERSION]);
Log::warning('Home Assistant was slow');
$ref = Log::error('Climate failed: no history', ['room' => 'GR2']);
check('Errors get a six-character reference', (bool) preg_match('/^[0-9A-F]{6}$/', $ref), true);
$recent = Log::recent();
check('Newest first', array_column($recent, 'msg'), ['Climate failed: no history', 'Home Assistant was slow', 'PISTIL started']);
check('Each says when, where, who and which version', [$recent[0]['t'], $recent[0]['where'], $recent[0]['user'], $recent[0]['v']], ['2026-11-30T09:00:00+13:00', 'test', 'Sam', Pistil\VERSION]);
check('and keeps its details', $recent[0]['data'], ['room' => 'GR2']);
check('and its reference', $recent[0]['ref'], $ref);
check('Only errors and warnings, when asked', array_column(Log::recent(10, 'warning'), 'level'), ['error', 'warning']);
check('Only errors', count(Log::recent(10, 'error')), 1);
check('A limit', count(Log::recent(2)), 2);
Log::info("Two lines\nand a macron: Māori, and a quote \" and <tag>");
check('Line breaks, macrons and quotes come back as they were', Log::recent(1)[0]['msg'], "Two lines\nand a macron: Māori, and a quote \" and <tag>");

// --- Exceptions -----------------------------------------------------------------------------
try {
    throw new RuntimeException('The flux capacitor is out of range');
} catch (RuntimeException $e) {
    $exRef = Log::exception($e, 'Saving a grow failed');
}
$entry = Log::recent(1)[0];
check('An exception is logged with its message', $entry['msg'], 'Saving a grow failed: The flux capacitor is out of range');
check('and what it was', $entry['data']['exception'], 'RuntimeException');
checkTrue('and where it happened, without the folders above the app', (bool) preg_match('#^php/test_log\.php:\d+$|test_log\.php:\d+$#', $entry['data']['at']), $entry['data']['at']);
checkTrue('and the calls that led there', strpos($entry['data']['trace'], '#0') !== false);
check('with a reference', $entry['ref'], $exRef);

// --- Staying small ----------------------------------------------------------------------------
Log::setMaxBytes(2000);
for ($i = 1; $i <= 120; $i++) {
    Log::info("Filler entry number $i, long enough to fill the file up quickly");
}
$files = glob(Log::dir() . '/pistil.log*');
sort($files);
check('It rotates, keeping three old files and no more', array_map('basename', $files), ['pistil.log', 'pistil.log.1', 'pistil.log.2', 'pistil.log.3']);
checkTrue('Each file stays near its limit', max(array_map('filesize', $files)) < 2000 + 400);
check('The newest entry is still first', Log::recent(1)[0]['msg'], 'Filler entry number 120, long enough to fill the file up quickly');
$inNewest = count(file(Log::path(), FILE_SKIP_EMPTY_LINES));
checkTrue('Reading reaches into the old files too', count(Log::recent(500)) > $inNewest, count(Log::recent(500)) . " entries read, $inNewest in the newest file");
Log::setMaxBytes(512 * 1024);

$text = Log::export();
checkTrue('The download is plain text, starting with the version', strpos($text, 'PISTIL log, exported 2026-11-30T09:00:00+13:00 from version ' . Pistil\VERSION) === 0);
checkTrue('oldest first', strpos($text, 'number 120') > strpos($text, 'number 119'));
checkTrue('with each entry on a line: time, level, where, who and message', strpos($text, '2026-11-30 09:00:00 INFO test Sam Filler entry number 120') !== false);

// --- Logging never breaks PISTIL ----------------------------------------------------------------------
removeTree(Log::dir());
file_put_contents(Log::dir(), 'a file where the log folder should be');
$broken = Log::error('This has nowhere to go');
check("When the log can't be written, PISTIL carries on and still has a reference", (bool) preg_match('/^[0-9A-F]{6}$/', $broken), true);
check("and reading the log gives nothing rather than failing", Log::recent(), []);
unlink(Log::dir());

// --- PHP's own warnings --------------------------------------------------------------------------------
Log::catchPhpWarnings();
ob_start();
$value = [][0] ?? null;
echo intdiv(10, 5) . $undefinedOnPurpose;
$output = ob_get_clean();
restore_error_handler();
check('A PHP warning goes to the log, not the page', [$output, strpos(Log::recent(1)[0]['msg'], 'PHP: Undefined variable $undefinedOnPurpose') === 0], ['2', true]);

// --- The background loop logs each problem once ---------------------------------------------------------
$dir = startStandin();
$pdo = freshDb();
makeRoom($pdo, ['light_entity' => 'switch.gr2_lights'], ['temperature' => ['sensor.gr2_temp']]);
touch("$dir/down");
$now = Pistil\Clock::now()->getTimestamp();
$before = count(Log::recent(500, 'error'));
Worker::run($pdo, HomeAssistant::fromConfig(), $now);
Worker::markStale($pdo);
Worker::run($pdo, HomeAssistant::fromConfig(), $now + 60);
Worker::run($pdo, HomeAssistant::fromConfig(), $now + 700);
$errors = array_slice(Log::recent(500, 'error'), 0, count(Log::recent(500, 'error')) - $before);
check('Home Assistant down for 12 minutes: each job logs its error once', count($errors), 2);
checkTrue('saying which job failed', in_array('Sending the dashboard entities to Home Assistant failed. Home Assistant said 502: Bad gateway', array_column($errors, 'msg'), true));
unlink("$dir/down");
Worker::markStale($pdo);
Worker::run($pdo, HomeAssistant::fromConfig(), $now + 800);
check('and says when it works again', Log::recent(1)[0]['msg'], 'Sending the dashboard entities to Home Assistant is working again');

// --- In the real server ---------------------------------------------------------------------------------
// A database PISTIL can't open (a folder where the file should be)
mkdir($GLOBALS['TEST_DATA_DIR'] . '/pistil.db');
$base = startApp();
$page = request($base . '?p=today');
check('A database that will not open shows an error page', $page['status'], 500);
preg_match('/the reference is <strong>([0-9A-F]{6})<\/strong>/', $page['body'], $m);
checkTrue('with a reference', isset($m[1]), substr(strip_tags($page['body']), 0, 300));
$logged = array_values(array_filter(Log::recent(20, 'error'), static fn (array $e): bool => $e['ref'] === ($m[1] ?? 'none')));
check('and the same reference is in the log, saying what happened', strpos($logged[0]['msg'] ?? '', "The database wouldn't open") === 0, true);
checkTrue('naming the page', ($logged[0]['where'] ?? '') === 'page today');
rmdir($GLOBALS['TEST_DATA_DIR'] . '/pistil.db');

$logPage = request($base . '?p=logs&show=problems');
check('The log page lists the errors', [$logPage['status'], strpos($logPage['body'], 'Reference ' . ($m[1] ?? 'none')) !== false], [200, true]);
$download = request($base . '?p=logs-download');
check('The log downloads as a text file', [$download['status'], strpos($download['headers']['content-type'] ?? '', 'text/plain') === 0, strpos($download['headers']['content-disposition'] ?? '', 'attachment; filename="pistil-log-') === 0], [200, true, true]);
checkTrue('with the reference in it', strpos($download['body'], '[' . ($m[1] ?? 'none') . ']') !== false);
$refused = request($base . '?p=checkpoint-done', ['_token' => 'wrong', 'id' => '1']);
check('A refused form is logged as a warning', [$refused['status'], strpos(Log::recent(1)[0]['msg'], 'A form was refused') === 0], [403, true]);
$settings = request($base . '?p=settings');
checkTrue('Settings shows the latest warnings and errors', strpos($settings['body'], 'A form was refused') !== false);

finish();
