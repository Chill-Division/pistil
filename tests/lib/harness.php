<?php

/**
 * What every test file shares: loading PISTIL with a scratch data folder,
 * made-up rooms and cultivars, and check() to compare what happened with
 * what should have.
 *
 * Each test file runs in its own PHP process (tests/run.php runs them all),
 * prints a [PASS] or [FAIL] line per check, and ends with finish(), which
 * exits 1 if anything failed. No test framework to install or keep updated.
 */

declare(strict_types=1);

use Pistil\Clock;
use Pistil\Cultivars;
use Pistil\Db;
use Pistil\Planner;
use Pistil\Rooms;

const APP_DIR = __DIR__ . '/../../pistil/rootfs/opt/pistil';
const REPO_DIR = __DIR__ . '/../..';

// A scratch data folder for this test file, removed when it ends. The real
// /data is never touched.
$GLOBALS['TEST_DATA_DIR'] = sys_get_temp_dir() . '/pistil-test-' . getmypid() . '-' . bin2hex(random_bytes(3));
mkdir($GLOBALS['TEST_DATA_DIR'], 0755, true);
putenv('PISTIL_DATA_DIR=' . $GLOBALS['TEST_DATA_DIR']);
putenv('PISTIL_TZ=Pacific/Auckland');
putenv('PISTIL_NOW');
putenv('SUPERVISOR_TOKEN');
putenv('PISTIL_SUPERVISOR_URL');
register_shutdown_function(static function (): void {
    removeTree($GLOBALS['TEST_DATA_DIR']);
});

require APP_DIR . '/src/bootstrap.php';

// Any PHP warning, notice or deprecation stops the test file. The app logs
// them instead (Log::catchPhpWarnings), but here they must be seen, so a
// newer PHP's deprecations show up in CI before they reach anyone.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false; // silenced with @ on purpose
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$GLOBALS['FAILURES'] = 0;
$GLOBALS['CHECKS'] = 0;

/** Pass when $actual is exactly $expected (same type and value). */
function check(string $label, $actual, $expected): void
{
    $GLOBALS['CHECKS']++;
    if ($actual === $expected) {
        echo "[PASS] $label\n";
        return;
    }
    $GLOBALS['FAILURES']++;
    echo "[FAIL] $label\n       expected " . exportValue($expected) . "\n       got      " . exportValue($actual) . "\n";
}

/** Pass when $condition is true. $detail is printed when it isn't. */
function checkTrue(string $label, bool $condition, string $detail = ''): void
{
    $GLOBALS['CHECKS']++;
    if ($condition) {
        echo "[PASS] $label\n";
        return;
    }
    $GLOBALS['FAILURES']++;
    echo "[FAIL] $label" . ($detail !== '' ? "\n       $detail" : '') . "\n";
}

/**
 * Pass when $fn throws a $class, and (if given) its message contains
 * $messagePart.
 */
function checkThrows(string $label, callable $fn, string $class = Throwable::class, ?string $messagePart = null): void
{
    $GLOBALS['CHECKS']++;
    try {
        $fn();
    } catch (Throwable $e) {
        if (!$e instanceof $class) {
            $GLOBALS['FAILURES']++;
            echo "[FAIL] $label\n       threw " . get_class($e) . ' (' . $e->getMessage() . "), expected $class\n";
            return;
        }
        if ($messagePart !== null && strpos($e->getMessage(), $messagePart) === false) {
            $GLOBALS['FAILURES']++;
            echo "[FAIL] $label\n       message was: " . $e->getMessage() . "\n       expected it to contain: $messagePart\n";
            return;
        }
        echo "[PASS] $label\n";
        return;
    }
    $GLOBALS['FAILURES']++;
    echo "[FAIL] $label\n       nothing was thrown\n";
}

/** Print the tally and exit 1 if anything failed. Call it last. */
function finish(): void
{
    $failures = $GLOBALS['FAILURES'];
    echo "\n" . $GLOBALS['CHECKS'] . ' checks, ' . ($failures === 0 ? 'all passed' : "$failures failed") . "\n";
    exit($failures === 0 ? 0 : 1);
}

function exportValue($value): string
{
    return str_replace("\n", "\n       ", var_export($value, true));
}

/** A new, empty database in the scratch folder, up to date. */
function freshDb(): PDO
{
    static $count = 0;
    $count++;
    return Db::open($GLOBALS['TEST_DATA_DIR'] . "/test-$count.db");
}

/** A room called GR2 with 10 m² of canopy and a 2-day reset, unless $over says otherwise. */
function makeRoom(PDO $pdo, array $over = [], array $sensors = []): int
{
    return Rooms::save($pdo, $over + [
        'name' => 'GR2', 'canopy_m2' => '10', 'reset_days' => '2',
        'light_entity' => '', 'lights_on' => '06:00', 'vege_hours' => '18', 'flower_hours' => '12',
    ], $sensors, null);
}

/**
 * Cultivar A: 14 days rooting, 10 vege, 63 flower (9 weeks), 10 dry, 9 plants
 * per m², 7 days of Athena Fade, and Defoliate on flower day 21, unless $over
 * and $extras say otherwise.
 */
function makeCultivar(PDO $pdo, array $over = [], ?array $extras = null): int
{
    return Cultivars::save($pdo, $over + [
        'name' => 'Cultivar A', 'rooting_days' => '14', 'vege_days' => '10', 'flower_days' => '63',
        'dry_days' => '10', 'plants_per_m2' => '9', 'fade_days' => '7', 'notes' => '',
    ], $extras ?? [['name' => 'Defoliate', 'when' => 'flower_day', 'days' => '21']], null);
}

/** Plan a grow and return its id. */
function planGrow(PDO $pdo, array $input, string $user = 'Test grower'): int
{
    return Planner::save($pdo, $input, $user);
}

/** A grow's checkpoints as "Label" => "Y-m-d", with " (done)" on ticked-off ones. */
function growDates(PDO $pdo, int $growId): array
{
    $dates = [];
    foreach (Pistil\Checkpoints::forGrow($pdo, $growId) as $c) {
        // Labelled without the clone count, which tests of dates don't care about
        $dates[Pistil\Labels::checkpoint(['clones' => 0] + $c)] = $c['planned_date'] . ($c['done_at'] !== null ? ' (done)' : '');
    }
    return $dates;
}

/** One of a grow's checkpoints, by kind and (for per-cultivar ones) cultivar name. */
function checkpointOf(PDO $pdo, int $growId, string $kind, ?string $cultivar = null): array
{
    foreach (Pistil\Checkpoints::forGrow($pdo, $growId) as $c) {
        if ($c['kind'] === $kind && ($cultivar === null || $c['cultivar_name'] === $cultivar)) {
            return $c;
        }
    }
    throw new RuntimeException("Grow $growId has no $kind checkpoint" . ($cultivar ? " for $cultivar" : ''));
}

/**
 * Start the Home Assistant stand-in (tests/ha_standin.php) on a free port
 * on this PC only, and point PISTIL at it. Returns its folder: put
 * states.json and history.json there, and read what was sent with
 * standinRequests().
 */
function startStandin(): string
{
    $dir = $GLOBALS['TEST_DATA_DIR'] . '/standin';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr((string) stream_socket_get_name($probe, false), strrpos((string) stream_socket_get_name($probe, false), ':') + 1);
    fclose($probe);
    $process = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:$port", REPO_DIR . '/tests/ha_standin.php'],
        [0 => ['pipe', 'r'], 1 => ['file', "$dir/server.out", 'a'], 2 => ['file', "$dir/server.err", 'a']],
        $pipes,
        null,
        ['STANDIN_DIR' => $dir] + getenv()
    );
    register_shutdown_function(static function () use ($process): void {
        proc_terminate($process);
    });
    for ($i = 0; $i < 60; $i++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
        if ($socket !== false) {
            fclose($socket);
            break;
        }
        usleep(50000);
    }
    putenv("PISTIL_SUPERVISOR_URL=http://127.0.0.1:$port");
    putenv('SUPERVISOR_TOKEN=test-token');
    return $dir;
}

/**
 * Start PISTIL itself with PHP's built-in server (tests/dev_server.php), on
 * this test's scratch data folder, and return its address. $env adds
 * environment variables, like PISTIL_NOW to fix the day.
 */
function startApp(array $env = []): string
{
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $name = (string) stream_socket_get_name($probe, false);
    $port = (int) substr($name, strrpos($name, ':') + 1);
    fclose($probe);
    $log = $GLOBALS['TEST_DATA_DIR'] . '/app-server.log';
    $process = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', APP_DIR . '/public', REPO_DIR . '/tests/dev_server.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes,
        null,
        $env + ['PISTIL_DATA_DIR' => $GLOBALS['TEST_DATA_DIR'], 'PISTIL_TZ' => 'Pacific/Auckland'] + getenv()
    );
    register_shutdown_function(static function () use ($process): void {
        proc_terminate($process);
    });
    for ($i = 0; $i < 60; $i++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
        if ($socket !== false) {
            fclose($socket);
            break;
        }
        usleep(50000);
    }
    return "http://127.0.0.1:$port/";
}

/**
 * One request to the app. Doesn't follow redirects, so a test can see them.
 *
 * @param array<string, string> $form POST fields (a GET when null)
 * @param array<string, string> $headers extra request headers
 * @return array{status: int, headers: array<string, string>, body: string}
 */
function request(string $url, ?array $form = null, array $headers = []): array
{
    $lines = [];
    foreach ($headers as $name => $value) {
        $lines[] = "$name: $value";
    }
    if ($form !== null) {
        $lines[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    $context = stream_context_create(['http' => [
        'method' => $form === null ? 'GET' : 'POST',
        'header' => implode("\r\n", $lines),
        'content' => $form === null ? '' : http_build_query($form),
        'follow_location' => 0,
        'ignore_errors' => true,
        'timeout' => 20,
    ]]);
    $body = (string) @file_get_contents($url, false, $context);
    $status = 0;
    $found = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
        } elseif (strpos($line, ':') !== false) {
            [$name, $value] = explode(':', $line, 2);
            $found[strtolower(trim($name))] = trim($value);
        }
    }
    return ['status' => $status, 'headers' => $found, 'body' => $body];
}

/** @return list<array{method: string, path: string, query: array, body: mixed}> what the stand-in was asked, oldest first */
function standinRequests(string $dir): array
{
    $lines = is_file("$dir/requests.log") ? file("$dir/requests.log", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    return array_map(static fn (string $line): array => json_decode($line, true), $lines);
}

/** A local NZ time as an ISO 8601 string with its offset, the way Home Assistant writes times. */
function nzTime(string $local): string
{
    return (new DateTimeImmutable($local, new DateTimeZone('Pacific/Auckland')))->format(DATE_ATOM);
}

/** Pin the clock to $when (NZ time) for the rest of the test, or until called again. */
function at(string $when): void
{
    Clock::freeze($when . (strlen($when) === 10 ? ' 09:00:00' : '') . ' Pacific/Auckland');
}

function removeTree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}
