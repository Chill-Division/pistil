<?php

/**
 * Takes the screenshots in docs/screenshots that WALKTHROUGH.md shows. Every
 * page of PISTIL with the made-up demo data (tests/seed_demo_data.php), on a
 * desktop (1280 wide) and a phone (390 wide, at twice the pixels), and a few
 * in the dark theme.
 *
 *   php tests/capture_screenshots.php [--only=today,grow] [--out=DIR]
 *
 * It needs Chrome, Chromium or Edge (Windows Edge from WSL works), like
 * tests/run_js.sh. Everything runs on this PC only, in a scratch folder:
 * - a fresh demo database, with the clock fixed so the pictures only change
 *   when PISTIL does
 * - the Home Assistant stand-in (tests/ha_standin.php), with made-up lights
 *   and sensors, and the background loop run against it twice (once while
 *   it's "restarting", so the log has something to show)
 * - PISTIL on PHP's built-in server
 *
 * Each page is shown in a frame exactly as wide as the screen it's for, as
 * a headless browser won't make its own window narrower than about 500
 * pixels. The phone's frame is drawn at twice the size, the way a phone's
 * screen has two pixels for every one in the page. Pages that answer a form
 * (the planned dates, what moves) are saved and shown from the same server,
 * so they look the same as the real thing.
 *
 * Python with Pillow, where there is one, shrinks the pictures to 256
 * colours, which keeps the repository small.
 */

declare(strict_types=1);

$repo = dirname(__DIR__);

/** The day the pictures are taken on. Nothing in the demo lands on a public holiday. */
const CAPTURE_DAY = '2026-11-09';

/** Folder => [page width in CSS pixels, how many times bigger it's drawn]. */
const SIZES = ['desktop' => [1280, 1], 'mobile' => [390, 2]];

$options = getopt('', ['only:', 'out:']);
$only = isset($options['only']) ? array_values(array_filter(explode(',', (string) $options['only']))) : [];
$out = rtrim((string) ($options['out'] ?? "$repo/docs/screenshots"), '/');

[$browser, $windows] = findBrowser();

// --- A scratch folder, and the demo data in it --------------------------------------
$scratch = sys_get_temp_dir() . '/pistil-capture-' . getmypid();
$data = "$scratch/data";
$standin = "$scratch/standin";
$snapshots = "$scratch/snapshots";
foreach ([$data, $standin, $snapshots, "$scratch/profile"] as $dir) {
    mkdir($dir, 0755, true);
}
register_shutdown_function(static function () use ($scratch): void {
    removeTree($scratch);
});
$env = ['PISTIL_DATA_DIR' => $data, 'PISTIL_TZ' => 'Pacific/Auckland'];
$at = static fn (string $time): array => $env + ['PISTIL_NOW' => CAPTURE_DAY . " $time Pacific/Auckland"];

say('Seeding the demo data');
runOrFail([PHP_BINARY, "$repo/tests/seed_demo_data.php"], $at('09:05:00'));

// --- Home Assistant, as far as PISTIL can tell -------------------------------------------
file_put_contents("$standin/states.json", json_encode(demoStates(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
$haUrl = startServer([PHP_BINARY, '-S', '127.0.0.1:{port}', "$repo/tests/ha_standin.php"], ['STANDIN_DIR' => $standin], "$scratch/standin.log");
$haEnv = ['PISTIL_SUPERVISOR_URL' => rtrim($haUrl, '/'), 'SUPERVISOR_TOKEN' => 'test-token'];

// Start-up, then the background loop while Home Assistant restarts, and again once it's back
say('Running start-up and the background loop');
runOrFail([PHP_BINARY, "$repo/pistil/rootfs/opt/pistil/bin/migrate.php"], $at('09:08:00') + $haEnv);
touch("$standin/down");
runOrFail([PHP_BINARY, "$repo/pistil/rootfs/opt/pistil/bin/worker.php"], $at('09:10:00') + $haEnv);
unlink("$standin/down");
runOrFail([PHP_BINARY, "$repo/pistil/rootfs/opt/pistil/bin/worker.php"], $at('09:21:00') + $haEnv);

// --- PISTIL itself ---------------------------------------------------------------------
// The capture router is dev_server.php plus two things. It serves the frame
// each page is shown in (capture-frame.html), and the saved answers to forms
// (?snapshot=name).
$router = "$scratch/router.php";
file_put_contents($router, captureRouter("$repo/tests/dev_server.php", $snapshots));
$app = startServer(
    [PHP_BINARY, '-S', '127.0.0.1:{port}', '-t', "$repo/pistil/rootfs/opt/pistil/public", $router],
    $at('09:30:00') + $haEnv,
    "$scratch/app.log"
);

// The things the pages show, by their names in the demo data
putenv("PISTIL_DATA_DIR=$data");
putenv('PISTIL_TZ=Pacific/Auckland');
require "$repo/pistil/rootfs/opt/pistil/src/bootstrap.php";
$pdo = Pistil\Db::open(Pistil\Config::dbPath());
$id = static fn (string $sql, array $args = []): int => (int) Pistil\Db::value($pdo, $sql, $args);
$room = static fn (string $name): int => $id('SELECT id FROM rooms WHERE name = ?', [$name]);
$grow = static fn (string $code): int => $id('SELECT id FROM grows WHERE code = ?', [$code]);
$cultivar = static fn (string $name): int => $id('SELECT id FROM cultivars WHERE name = ?', [$name]);
$harvest = Pistil\Db::one($pdo,
    "SELECT c.id, c.planned_date FROM checkpoints c JOIN grow_cultivars gc ON gc.id = c.grow_cultivar_id WHERE c.grow_id = ? AND c.kind = 'harvest' AND gc.name = 'Cultivar A'",
    [$grow('GR1 #1')]) ?? fail('GR1 #1 has no harvest for Cultivar A.');
$lollipop = $id("SELECT id FROM checkpoints WHERE grow_id = ? AND name = 'Lollipop'", [$grow('GR2 #1')]);
// What's new counts as seen, except for its own picture (below)
$whatsNewSeen = static function (string $version) use ($data): void {
    Pistil\Settings::setMeta(Pistil\Db::open("$data/pistil.db"), 'whats_new_seen', $version);
};
$whatsNewSeen(Pistil\VERSION);
$pdo = null;

/**
 * The pages, in WALKTHROUGH.md's order: name => what to open. 'get' is an
 * address, 'post' a form sent to an action (its answer is the picture).
 * 'dark' takes a second picture in the dark theme. 'height' gives a fixed
 * height (CSS pixels) for each size, rather than the whole page, and
 * 'whats_new' shows the pop-up after an update.
 */
$pages = [
    'today' => ['get' => '?p=today', 'dark' => true],
    'rooms' => ['get' => '?p=rooms'],
    'room' => ['get' => '?p=room&id=' . $room('GR1')],
    'room-edit' => ['get' => '?p=room-edit&id=' . $room('GR1')],
    'grow' => ['get' => '?p=grow&id=' . $grow('GR1 #1'), 'dark' => true],
    'photos' => ['get' => '?p=photos&grow=' . $grow('GR1 #1')],
    'checkpoint' => ['get' => '?p=checkpoint&id=' . $lollipop],
    'shift' => ['post' => 'checkpoint-move', 'form' => ['id' => $harvest['id'], 'date' => Pistil\Dates::addDays($harvest['planned_date'], 3)]],
    'plan' => ['get' => '?p=plan&room=' . $room('GR1')],
    'plan-dates' => ['post' => 'plan-save', 'form' => [
        'room_id' => $room('GR4'), 'start' => 'date', 'start_date' => Pistil\Dates::addDays(CAPTURE_DAY, 16), 'vege_days' => '', 'go' => 'preview', 'notes' => '',
        'rows' => [
            ['cultivar_id' => $cultivar('Cultivar B'), 'canopy_m2' => '4', 'plants_per_m2' => '', 'batch_id' => ''],
            // No m², so it fills the rest of the room
            ['cultivar_id' => $cultivar('Cultivar D'), 'canopy_m2' => '', 'plants_per_m2' => '', 'batch_id' => ''],
        ],
    ]],
    'cultivars' => ['get' => '?p=cultivars'],
    'cultivar-edit' => ['get' => '?p=cultivar-edit&id=' . $cultivar('Cultivar C')],
    'settings' => ['get' => '?p=settings'],
    'logs' => ['get' => '?p=logs'],
    'whats-new' => ['get' => '?p=whats-new'],
    'whats-new-popup' => ['get' => '?p=today', 'whats_new' => true, 'height' => ['desktop' => 820, 'mobile' => 844]],
];
if ($only !== []) {
    $unknown = array_diff($only, array_keys($pages));
    if ($unknown !== []) {
        fail('No page called ' . implode(', ', $unknown) . '. They are ' . implode(', ', array_keys($pages)) . '.');
    }
    $pages = array_intersect_key($pages, array_flip($only));
}

// --- The pictures ---------------------------------------------------------------------
foreach (array_keys(SIZES) as $folder) {
    if (!is_dir("$out/$folder")) {
        mkdir("$out/$folder", 0755, true);
    }
    if ($only === []) {
        array_map('unlink', glob("$out/$folder/*.png") ?: []);
    }
}
$token = '';
$taken = [];
foreach ($pages as $name => $page) {
    $address = '/' . ($page['get'] ?? '');
    if (isset($page['post'])) {
        if ($token === '') {
            preg_match('/name="_token" value="([^"]+)"/', fetch($app . '?p=today')['body'], $m);
            $token = $m[1] ?? fail("Couldn't find the form token on the Today page.");
        }
        $answer = fetch($app . '?p=' . $page['post'], ['_token' => $token] + $page['form']);
        if ($answer['status'] !== 200) {
            fail("The $name form got a {$answer['status']} answer, not a page.");
        }
        file_put_contents("$snapshots/$name.html", $answer['body']);
        $address = '/?snapshot=' . $name;
    }
    if (!empty($page['whats_new'])) {
        $whatsNewSeen('0.1.0');
    }
    foreach (SIZES as $folder => [$width, $scale]) {
        foreach (empty($page['dark']) ? ['light'] : ['light', 'dark'] as $theme) {
            $file = "$out/$folder/$name" . ($theme === 'dark' ? '-dark' : '') . '.png';
            $frame = $app . 'capture-frame.html?' . http_build_query(['src' => $address, 'w' => $width, 'scale' => $scale]);
            $height = $page['height'][$folder] ?? measure($browser, $windows, "$scratch/profile", $frame, $theme);
            shoot($browser, $windows, "$scratch/profile", "$frame&h=$height", $width * $scale, $height * $scale, $theme, $file);
            $taken[] = $file;
            say(sprintf('  %s/%s, %d x %d', $folder, basename($file), $width, $height));
        }
    }
    if (!empty($page['whats_new'])) {
        $whatsNewSeen(Pistil\VERSION);
    }
}

shrink($taken);
$bytes = array_sum(array_map('filesize', $taken));
say(sprintf('%d screenshots in %s, %.1f MB in all', count($taken), $out, $bytes / 1048576));

// --- How it's done -------------------------------------------------------------------

function say(string $line): void
{
    fwrite(STDOUT, $line . "\n");
}

/** @return never */
function fail(string $why)
{
    fwrite(STDERR, $why . "\n");
    exit(1);
}

/** Chrome or Chromium on this PC, or Windows Edge from WSL (which needs Windows paths). */
function findBrowser(): array
{
    foreach (['google-chrome', 'google-chrome-stable', 'chromium', 'chromium-browser'] as $name) {
        $path = trim((string) shell_exec('command -v ' . escapeshellarg($name) . ' 2>/dev/null'));
        if ($path !== '') {
            return [$path, false];
        }
    }
    $edge = '/mnt/c/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
    if (is_file($edge) && trim((string) shell_exec('command -v wslpath 2>/dev/null')) !== '') {
        return [$edge, true];
    }
    fail('No Chrome, Chromium or Edge to take the screenshots with.');
}

/** A path the browser understands. */
function browserPath(string $path, bool $windows): string
{
    return $windows ? trim((string) shell_exec('wslpath -w ' . escapeshellarg($path))) : $path;
}

/** The browser's switches for a window of this size, in a theme. */
function browserArgs(string $profile, bool $windows, int $width, int $height, string $theme): array
{
    return [
        '--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--hide-scrollbars',
        '--user-data-dir=' . browserPath($profile, $windows),
        // New Zealand dates in the date boxes
        '--lang=en-NZ', '--accept-lang=en-NZ',
        '--blink-settings=preferredColorScheme=' . ($theme === 'dark' ? '0' : '1'),
        "--window-size=$width,$height", '--force-device-scale-factor=1',
        // Time for the fonts and the page's own scripts
        '--virtual-time-budget=5000',
    ];
}

/**
 * How tall the page in the frame is, in CSS pixels. The frame writes it into
 * its own page. A browser starting on a new profile now and then gives back
 * nothing at all, so it gets three goes.
 */
function measure(string $browser, bool $windows, string $profile, string $frame, string $theme): int
{
    for ($try = 1; $try <= 3; $try++) {
        [$code, $dom] = run(array_merge([$browser], browserArgs($profile, $windows, 1400, 1000, $theme), ['--dump-dom', $frame]));
        if (preg_match('/data-capture="(\d+)"/', $dom, $m)) {
            return max(300, min(7000, (int) $m[1]));
        }
        sleep(1);
    }
    fail("Couldn't measure $frame (the browser said $code). The page began: " . substr(trim($dom), 0, 300));
}

/** Screenshot the frame, at exactly its drawn size. */
function shoot(string $browser, bool $windows, string $profile, string $frame, int $width, int $height, string $theme, string $file): void
{
    @unlink($file);
    for ($try = 1; $try <= 3 && !is_file($file); $try++) {
        run(array_merge([$browser], browserArgs($profile, $windows, $width, $height, $theme), ['--screenshot=' . browserPath($file, $windows), $frame]));
    }
    if (!is_file($file)) {
        fail("No screenshot of $frame.");
    }
}

/** Run a program, wait up to two minutes, and return its exit code and output. */
function run(array $command, array $env = []): array
{
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, $env + getenv());
    if (!is_resource($process)) {
        fail('Could not start ' . $command[0]);
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    $output = '';
    $until = microtime(true) + 120;
    while (true) {
        $output .= (string) stream_get_contents($pipes[1]);
        $status = proc_get_status($process);
        if (!$status['running']) {
            $output .= (string) stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            proc_close($process);
            return [$status['exitcode'], $output];
        }
        if (microtime(true) > $until) {
            proc_terminate($process);
            fail('Gave up waiting for ' . basename($command[0]));
        }
        usleep(50000);
    }
}

function runOrFail(array $command, array $env): void
{
    [$code, $output] = run($command, $env);
    if ($code !== 0) {
        fail(basename($command[1] ?? $command[0]) . " stopped with $code: $output");
    }
}

/**
 * Start a PHP web server on a free port of this PC only ({port} in the
 * command), stopped when this script ends. Returns its address.
 */
function startServer(array $command, array $env, string $log): string
{
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $name = (string) stream_socket_get_name($probe, false);
    $port = (int) substr($name, strrpos($name, ':') + 1);
    fclose($probe);
    $command = array_map(static fn (string $part): string => str_replace('{port}', (string) $port, $part), $command);
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, null, $env + getenv());
    register_shutdown_function(static function () use ($process): void {
        proc_terminate($process);
    });
    for ($i = 0; $i < 100; $i++) {
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
        if ($socket !== false) {
            fclose($socket);
            return "http://127.0.0.1:$port/";
        }
        usleep(50000);
    }
    fail("The server for {$command[count($command) - 1]} didn't start.");
}

/** @return array{status: int, body: string} one request, a POST when there's a form */
function fetch(string $url, ?array $form = null): array
{
    $context = stream_context_create(['http' => [
        'method' => $form === null ? 'GET' : 'POST',
        'header' => $form === null ? '' : 'Content-Type: application/x-www-form-urlencoded',
        'content' => $form === null ? '' : http_build_query($form),
        'follow_location' => 0,
        'ignore_errors' => true,
        'timeout' => 30,
    ]]);
    $body = (string) @file_get_contents($url, false, $context);
    preg_match('#^HTTP/\S+\s+(\d{3})#', $http_response_header[0] ?? '', $m);
    return ['status' => (int) ($m[1] ?? 0), 'body' => $body];
}

/**
 * The capture router's code. The frame page shows ?src= in a frame ?w=
 * pixels wide, drawn ?scale= times bigger, and once the page and its fonts
 * have loaded, writes the page's height into data-capture for measure().
 * Given ?h=, the frame is that tall from the start, for the screenshot.
 */
function captureRouter(string $devServer, string $snapshots): string
{
    $frame = <<<'HTML'
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
html, body { margin: 0; padding: 0; }
#box { overflow: hidden; }
iframe { display: block; border: 0; transform-origin: 0 0; }
</style>
</head>
<body>
<!-- The box is the frame's drawn size. Without it, a frame drawn bigger
     only shows as far down as it's tall. -->
<div id="box"><iframe id="page" title="Page"></iframe></div>
<script>
(function () {
    var query = new URLSearchParams(location.search);
    var frame = document.getElementById('page');
    var box = document.getElementById('box');
    var scale = Number(query.get('scale')) || 1;
    var width = Number(query.get('w'));
    var height = Number(query.get('h')) || 100;
    frame.style.width = width + 'px';
    frame.style.height = height + 'px';
    frame.style.transform = 'scale(' + scale + ')';
    box.style.width = width * scale + 'px';
    box.style.height = height * scale + 'px';
    frame.addEventListener('load', function () {
        var page = frame.contentDocument;
        page.fonts.ready.then(function () {
            setTimeout(function () {
                var root = page.documentElement;
                var background = getComputedStyle(page.body).backgroundColor;
                document.body.style.background = background === 'rgba(0, 0, 0, 0)' ? getComputedStyle(root).backgroundColor : background;
                var height = Math.max(root.scrollHeight, page.body.scrollHeight);
                document.documentElement.setAttribute('data-capture', String(height));
            }, 300);
        });
    });
    frame.src = query.get('src');
})();
</script>
</body>
</html>
HTML;
    $devServer = var_export($devServer, true);
    $snapshots = var_export($snapshots, true);
    $frame = var_export($frame, true);
    return <<<PHP
<?php
// Made by tests/capture_screenshots.php, and deleted with its scratch folder
\$path = (string) parse_url(\$_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (\$path === '/capture-frame.html') {
    header('Content-Type: text/html; charset=utf-8');
    echo $frame;
    return true;
}
if (\$path === '/' && isset(\$_GET['snapshot'])) {
    header('Content-Type: text/html; charset=utf-8');
    readfile($snapshots . '/' . basename((string) \$_GET['snapshot']) . '.html');
    return true;
}
return require $devServer;
PHP;
}

/** Made-up lights and climate sensors for the rooms, as Home Assistant lists them. */
function demoStates(): array
{
    $states = [];
    $add = static function (string $id, string $state, string $name, array $more = []) use (&$states): void {
        $states[] = ['entity_id' => $id, 'state' => $state, 'attributes' => ['friendly_name' => $name] + $more, 'last_changed' => CAPTURE_DAY . 'T06:00:00+13:00'];
    };
    foreach (['GR1', 'GR2', 'GR3', 'GR4'] as $i => $room) {
        $slug = strtolower($room);
        $add("switch.{$slug}_lights", $i < 3 ? 'on' : 'off', "$room Lights");
        foreach ($i < 2 ? [1, 2] : [1] as $n) {
            $add("sensor.{$slug}_climate_{$n}_temperature", (string) (25.8 + $i * 0.4 + $n * 0.2), "$room Climate $n Temperature", ['unit_of_measurement' => '°C', 'device_class' => 'temperature']);
            $add("sensor.{$slug}_climate_{$n}_humidity", (string) (60 + $i * 2 - $n), "$room Climate $n Humidity", ['unit_of_measurement' => '%', 'device_class' => 'humidity']);
        }
        $add("sensor.{$slug}_climate_1_vpd", (string) (1.12 - $i * 0.05), "$room Climate 1 VPD", ['unit_of_measurement' => 'kPa']);
        $add("sensor.{$slug}_co2", (string) (900 + $i * 40), "$room CO2", ['unit_of_measurement' => 'ppm', 'device_class' => 'carbon_dioxide']);
    }
    $add('sensor.dry_room_temperature', '18.2', 'Dry room Temperature', ['unit_of_measurement' => '°C', 'device_class' => 'temperature']);
    $add('sensor.dry_room_humidity', '58', 'Dry room Humidity', ['unit_of_measurement' => '%', 'device_class' => 'humidity']);
    $add('switch.veg_room_lights', 'on', 'Veg room Lights');
    return $states;
}

/** Shrink the pictures to 256 colours, if there's a Python with Pillow to do it. */
function shrink(array $files): void
{
    $python = trim((string) shell_exec('command -v python3 2>/dev/null'));
    if ($files === [] || $python === '' || run([$python, '-c', 'import PIL'])[0] !== 0) {
        say('No Python with Pillow here, so the pictures keep every colour.');
        return;
    }
    $script = <<<'PY'
import sys
from PIL import Image
for path in sys.argv[1:]:
    image = Image.open(path).convert('RGB')
    image.quantize(colors=256, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE).save(path, optimize=True)
PY;
    [$code] = run(array_merge([$python, '-c', $script], $files));
    if ($code !== 0) {
        say("Pillow couldn't shrink them (it said $code), so they keep every colour.");
    }
}

function removeTree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}
