<?php

/**
 * Checks on the code itself rather than what it does:
 *
 * - every PHP file parses
 * - only PHP functions the app image has (PHP's core, PDO and SQLite)
 * - nothing loads from the internet (a Home Assistant box may be offline)
 * - on-screen text and the docs follow the writing rules: no semicolons or
 *   dashes (em or en), and NZ spelling for a few words that slip
 * - the version is the same everywhere
 * - the app's config.yaml, Dockerfile, nginx and start-up files keep the
 *   rules in AGENTS.md
 */

declare(strict_types=1);

require __DIR__ . '/../lib/harness.php';

$appRoot = REPO_DIR . '/pistil';
$files = static function (string $dir, string $pattern): array {
    $found = [];
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($items as $item) {
        if ($item->isFile() && preg_match($pattern, $item->getFilename())) {
            $found[] = $item->getPathname();
        }
    }
    sort($found);
    return $found;
};
$short = static fn (string $path): string => substr($path, strlen(REPO_DIR) + 1);
$appPhp = $files(APP_DIR, '/\.php$/');

// --- Every PHP file parses ---------------------------------------------------------------
$broken = [];
foreach (array_merge($appPhp, $files(REPO_DIR . '/tests', '/\.php$/')) as $file) {
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $out, $code);
    if ($code !== 0) {
        $broken[] = $short($file);
    }
}
check('Every PHP file parses', $broken, []);

// --- Only what the app image has ------------------------------------------------------------
// The Dockerfile installs PHP with PDO and SQLite and nothing else, so these
// work on a dev PC and crash in the app
$forbidden = '/\b(mb_[a-z_]+|ctype_[a-z]+|iconv[a-z_]*|curl_[a-z_]+|exif_[a-z_]+|finfo_[a-z_]+|mime_content_type|image(create|jpeg|png|webp|copy|scale|rotate|destroy)[a-z_]*|gd_info|session_start|simplexml_[a-z_]+|bc[a-z]+|gmp_[a-z_]+)\s*\(|\bnew\s+\\\\?(Intl[A-Za-z]*|NumberFormatter|Collator|DOMDocument|SimpleXMLElement|finfo)\b/';
$found = [];
foreach ($appPhp as $file) {
    foreach (file($file) as $n => $line) {
        if (preg_match('/^\s*(\*|\/\/|#)/', $line)) {
            continue; // comments may name them
        }
        if (preg_match($forbidden, $line, $m)) {
            $found[] = $short($file) . ':' . ($n + 1) . ' ' . trim($m[0]);
        }
    }
}
check('Only PHP functions the app image has (no mbstring, ctype, curl, GD, intl...)', $found, []);
$directLogging = [];
foreach ($appPhp as $file) {
    if (basename($file) !== 'Log.php' && preg_match('/^\s*[^*\/\s].*\berror_log\s*\(/m', (string) file_get_contents($file))) {
        $directLogging[] = $short($file);
    }
}
check('Only src/Log.php calls error_log(), so every problem lands in the log people can see', $directLogging, []);
$docker = (string) file_get_contents($appRoot . '/Dockerfile');
preg_match_all('/apk add --no-cache ([^;\x5c\x0a]+)/', $docker, $m);
$packages = [];
foreach ($m[1] as $list) {
    foreach (preg_split('/\s+/', trim(str_replace(['"', ')', 'then'], ' ', $list))) as $package) {
        if ($package !== '') {
            $packages[] = $package;
        }
    }
}
sort($packages);
check('The image installs only nginx, PHP, PHP-FPM, PDO and SQLite', $packages, ['nginx', 'php$v', 'php$v-fpm', 'php$v-pdo', 'php$v-pdo_sqlite']);
check('It takes PHP 8.4, then 8.3, then 8.5, so a newer base image still builds', (bool) preg_match('/for v in 84 83 85; do/', $docker), true);
// ln can't make a folder, and Home Assistant's base images have no
// /usr/local/sbin (Alpine's own has only /usr/local/bin, lib and share). So
// every folder the image links into is made before the link, apart from PHP's
// conf.d, which the PHP packages make. Returns the folders that aren't.
$unmadeFolders = static function (string $dockerfile): array {
    $made = ['/etc/$php/conf.d'];
    $unmade = [];
    // Take the comment lines out and join each RUN step's lines, as Docker does
    $script = (string) preg_replace(['/^[ \t]*#.*$/m', '/\x5c\x0a/'], ['', ' '], $dockerfile);
    preg_match_all('/\b(mkdir|ln)((?:[ \t]+-[a-z]+)*)[ \t]+([^;&|\x0a]+)/', $script, $commands, PREG_SET_ORDER);
    foreach ($commands as [, $command, , $args]) {
        $paths = preg_split('/[ \t]+/', trim(str_replace('"', '', $args))) ?: [];
        if ($command === 'mkdir') {
            $made = array_merge($made, $paths);
            continue;
        }
        $folder = dirname((string) end($paths));
        if (!in_array($folder, $made, true)) {
            $unmade[] = $folder;
        }
    }
    return array_values(array_unique($unmade));
};
check("It makes every folder it links into before linking, such as /usr/local/sbin for PHP-FPM, which Home Assistant's base images don't have", [(bool) preg_match('#ln -sf \S+ /usr/local/sbin/php-fpm#', $docker), $unmadeFolders($docker)], [true, []]);

// The check itself catches what it should, and only that
check('The function check catches mbstring, ctype, intl and GD', array_map(static fn (string $code): int => preg_match($forbidden, $code), [
    '$name = mb_strtolower($name);', 'if (ctype_digit($v)) {', '$f = new \\IntlDateFormatter();', 'imagecreatefromjpeg($path);', 'Dates::short($date);', '$photo->imageSize;',
]), [1, 1, 1, 1, 0, 0]);
check('The folder check catches a folder made after the link or not at all', [
    $unmadeFolders("RUN mkdir -p /usr/local/bin; \\\n    ln -sf /usr/sbin/php-fpm84 /usr/local/sbin/php-fpm"),
    $unmadeFolders("RUN ln -sf /usr/sbin/php-fpm84 /usr/local/sbin/php-fpm; \\\n    mkdir -p /usr/local/sbin"),
    $unmadeFolders("# mkdir -p /usr/local/sbin\nRUN ln -sf /usr/sbin/php-fpm84 /usr/local/sbin/php-fpm"),
    $unmadeFolders("RUN mkdir -p /usr/local/sbin && \\\n    ln -sf \"/usr/sbin/php-fpm84\" /usr/local/sbin/php-fpm && \\\n    ln -sf /etc/pistil/php.ini \"/etc/\$php/conf.d/50-pistil.ini\""),
], [['/usr/local/sbin'], ['/usr/local/sbin'], ['/usr/local/sbin'], []]);

// --- Nothing from the internet ----------------------------------------------------------------
$external = [];
foreach (array_merge($files(APP_DIR . '/views', '/\.php$/'), $files(APP_DIR . '/public', '/\.(css|js|php|svg)$/')) as $file) {
    if (strpos($file, '/vendor/') !== false) {
        continue;
    }
    $text = (string) file_get_contents($file);
    if (preg_match_all('#(?:src|href|action)\s*=\s*["\']https?://|url\(\s*["\']?https?://|@import|fetch\(\s*["\']https?://#i', $text, $m)) {
        $external[] = $short($file);
    }
}
check('Nothing loads from the internet (CDNs, Google Fonts)', $external, []);
check('Inter ships with the app', [is_file(APP_DIR . '/public/fonts/inter/inter-latin-wght-normal.woff2'), is_file(APP_DIR . '/public/fonts/inter/inter-latin-ext-wght-normal.woff2')], [true, true]);
check("and its licence (OFL) ships with it", is_file(APP_DIR . '/public/fonts/inter/OFL.txt'), true);
$css = (string) file_get_contents(APP_DIR . '/public/css/pistil.css');
check("The sensor rows on the room form run full width, despite Pico's fit-content tick box labels", (bool) preg_match('/^label\.entity-option \{\s*width: 100%;/m', $css), true);
check("Theme colours use :root[data-theme=...], which beats Pico's own", [strpos($css, ':root[data-theme="light"] {') !== false, strpos($css, ':root[data-theme="dark"] {') !== false, preg_match('/^\[data-theme/m', $css)], [true, true, 0]);
check("Rose is PISTIL's colour", [strpos($css, '--p-accent: #be185d;') !== false, strpos($css, '--p-accent-hover: #9d174d;') !== false, strpos($css, '--p-accent: #f472b6;') !== false], [true, true, true]);

// --- Writing rules ------------------------------------------------------------------------------
/** The words a person sees in a template: PHP and tags taken out, entities decoded. */
$visible = static function (string $html): string {
    $html = (string) preg_replace('/<\?(php|=).*?\?>/s', ' ', $html);
    $html = (string) preg_replace('/<(script|style)\b.*?<\/\1>/s', ' ', $html);
    $html = (string) preg_replace('/<[^>]+>/', ' ', $html);
    return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
};
$rules = static function (string $text): array {
    $problems = [];
    if (strpos($text, ';') !== false) {
        $problems[] = 'semicolon';
    }
    if (preg_match('/\x{2014}|\x{2013}/u', $text)) {
        $problems[] = 'dash';
    }
    if (preg_match('/\b(color|colors|organize|organizer|center|license(?! ?\.txt))\b/i', $text, $m)) {
        $problems[] = 'US spelling: ' . $m[0];
    }
    return $problems;
};
$wording = [];
foreach ($files(APP_DIR . '/views', '/\.php$/') as $file) {
    foreach ($rules($visible((string) file_get_contents($file))) as $problem) {
        $wording[] = $short($file) . ': ' . $problem;
    }
}
// Messages people see from the PHP: UserError text, the page messages, and labels
foreach ($files(APP_DIR . '/src', '/\.php$/') as $file) {
    foreach (file($file) as $n => $line) {
        if (preg_match('/^\s*(\*|\/\/)/', $line)) {
            continue;
        }
        if (preg_match('/UserError\(|=> \'[A-Z][^\']*\.\',$|errors\[\] = |return \'[A-Z]/', $line) && preg_match_all('/([\'"])((?:(?!\1).)*[a-z](?:(?!\1).)*)\1/', $line, $m)) {
            foreach ($m[2] as $string) {
                foreach ($rules($string) as $problem) {
                    $wording[] = $short($file) . ':' . ($n + 1) . ' ' . $problem;
                }
            }
        }
    }
}
// The docs people read. Code (in backticks or fenced) may have semicolons.
foreach ([REPO_DIR . '/README.md', REPO_DIR . '/INSTALL.md', REPO_DIR . '/WALKTHROUGH.md', REPO_DIR . '/AGENTS.md', REPO_DIR . '/DEVELOPMENT.md', REPO_DIR . '/docs/spec.md', $appRoot . '/DOCS.md', $appRoot . '/CHANGELOG.md'] as $doc) {
    if (!is_file($doc)) {
        $wording[] = $short($doc) . ' is missing';
        continue;
    }
    $text = (string) file_get_contents($doc);
    $text = (string) preg_replace('/```.*?```/s', ' ', $text);
    $text = (string) preg_replace('/`[^`]*`/', ' ', $text);
    $text = (string) preg_replace('/https?:\/\/\S+/', ' ', $text);
    // Where links go, and the LICENSE file's name, are names rather than spellings
    $text = (string) preg_replace(['/\]\([^)]*\)/', '/\bLICENSE\b/'], [']', ' '], $text);
    foreach ($rules($text) as $problem) {
        $wording[] = $short($doc) . ': ' . $problem;
    }
}
check('On-screen text and docs have no semicolons or dashes, and NZ spelling', $wording, []);
check('The wording check catches each rule', [$rules('Tick it off; then go'), $rules("Flip day \u{2014} or not"), $rules('Pick a color'), $rules('Plain words, done.')], [['semicolon'], ['dash'], ['US spelling: color'], []]);

// --- The version is the same everywhere ---------------------------------------------------------------
preg_match('/^version:\s*"([^"]+)"/m', (string) file_get_contents($appRoot . '/config.yaml'), $m);
$configVersion = $m[1] ?? '';
preg_match('/^## (\S+)/m', (string) file_get_contents($appRoot . '/CHANGELOG.md'), $m);
check('config.yaml, the code and the changelog agree on the version', [$configVersion, Pistil\VERSION, $m[1] ?? ''], [Pistil\VERSION, Pistil\VERSION, Pistil\VERSION]);

// --- The app's own rules (AGENTS.md) -------------------------------------------------------------------
$config = (string) file_get_contents($appRoot . '/config.yaml');
check('The slug is pistil, and must stay so', (bool) preg_match('/^slug:\s*"pistil"$/m', $config), true);
check('Home Assistant shows it through ingress', (bool) preg_match('/^ingress:\s*true$/m', $config), true);
check('It may use Home Assistant\'s API', (bool) preg_match('/^homeassistant_api:\s*true$/m', $config), true);
check('Backups stop it first, so the database is copied whole', (bool) preg_match('/^backup:\s*cold$/m', $config), true);
check('No options the Supervisor now warns about (codenotary, 32-bit, addon_config)', preg_match('/codenotary|armhf|armv7|i386|addon_config/', $config), 0);
check('No ports open to the network', preg_match('/^ports:/m', $config), 0);
$nginx = (string) file_get_contents($appRoot . '/rootfs/etc/nginx/nginx.conf');
check('nginx only lets the Supervisor (ingress) in', [strpos($nginx, 'allow 172.30.32.2;') !== false, strpos($nginx, 'deny all;') !== false], [true, true]);
check('nginx runs index.php and refuses every other PHP file', [substr_count($nginx, 'fastcgi_pass'), (bool) preg_match('/location ~ \\\\\.php\$ \{\s*return 404;/', $nginx)], [1, true]);
check('The paths in /data never change', [strpos((string) file_get_contents(APP_DIR . '/src/Config.php'), "'/pistil.db'") !== false, strpos((string) file_get_contents(APP_DIR . '/src/Config.php'), "'/photos'") !== false], [true, true]);
$scripts = array_merge(glob($appRoot . '/rootfs/etc/services.d/*/run') ?: [], glob($appRoot . '/rootfs/etc/services.d/*/finish') ?: [], glob($appRoot . '/rootfs/etc/cont-init.d/*') ?: []);
$bad = [];
foreach ($scripts as $script) {
    if (!is_executable($script) || strncmp((string) file_get_contents($script), '#!', 2) !== 0 || strpos((string) file_get_contents($script), "\r") !== false) {
        $bad[] = $short($script);
    }
}
check('Start-up and service scripts are executable, with a #! line and Unix line ends', $bad, []);
check('There are services for nginx, PHP-FPM and the background loop', array_map('basename', glob($appRoot . '/rootfs/etc/services.d/*', GLOB_ONLYDIR) ?: []), ['nginx', 'php-fpm', 'worker']);
check('The app has its icon and logo for the app store', [is_file($appRoot . '/icon.png'), is_file($appRoot . '/logo.png')], [true, true]);
$png = (string) file_get_contents($appRoot . '/icon.png', false, null, 0, 24);
$size = strncmp($png, "\x89PNG", 4) === 0 ? array_values(unpack('N2', substr($png, 16, 8))) : [0, 0];
check('The icon is a square PNG of at least 128 pixels (256, like our other apps)', [$size[0] === $size[1], $size[0] >= 128], [true, true]);

finish();
