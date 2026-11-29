<?php

/**
 * Runs PISTIL's PHP tests: every tests/php/test_*.php, each in its own PHP
 * process, so nothing one file leaves behind can affect another.
 *
 *   php tests/run.php            every test file
 *   php tests/run.php schedule   only files with "schedule" in their name
 *   php tests/run.php -v         print every check, not just the failures
 *
 * Exits 1 if any file failed, so CI goes red.
 */

declare(strict_types=1);

$verbose = in_array('-v', $argv, true);
$filters = array_values(array_filter(array_slice($argv, 1), static fn (string $a): bool => $a !== '-v'));

$files = glob(__DIR__ . '/php/test_*.php') ?: [];
sort($files);
if ($filters !== []) {
    $files = array_values(array_filter($files, static function (string $file) use ($filters): bool {
        foreach ($filters as $filter) {
            if (strpos(basename($file), $filter) !== false) {
                return true;
            }
        }
        return false;
    }));
}
if ($files === []) {
    fwrite(STDERR, "No test files matched.\n");
    exit(1);
}

$failed = [];
$totalChecks = 0;
$started = microtime(true);
foreach ($files as $file) {
    $name = basename($file, '.php');
    $output = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $output, $code);
    $text = implode("\n", $output);
    preg_match('/^(\d+) checks, /m', $text, $m);
    $checks = (int) ($m[1] ?? 0);
    $totalChecks += $checks;

    if ($code === 0 && $checks > 0) {
        printf("PASS  %-36s %4d checks\n", $name, $checks);
        if ($verbose) {
            echo $text, "\n\n";
        }
        continue;
    }
    $failed[] = $name;
    printf("FAIL  %-36s %s\n", $name, $checks > 0 ? "$checks checks" : 'did not finish');
    // The failing checks, or everything when the file crashed part way
    $lines = $checks > 0 && !$verbose ? preg_grep('/^\[FAIL\]|^       /', $output) : $output;
    echo '      ', implode("\n      ", $lines), "\n";
}

printf("\n%d files, %d checks, %.1f s\n", count($files), $totalChecks, microtime(true) - $started);
if ($failed !== []) {
    echo 'FAILED: ', implode(', ', $failed), "\n";
    exit(1);
}
echo "ALL PASSED\n";
