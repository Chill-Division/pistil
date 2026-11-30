<?php

/**
 * Loads PISTIL's code. Every entry point starts with this file: the pages
 * (public/index.php), the background loop and start-up script (bin/), and the
 * tests.
 *
 * Classes live in src/ under the Pistil namespace, one class per file, so
 * Pistil\Schedule is src/Schedule.php and Pistil\Web\App is src/Web/App.php.
 */

declare(strict_types=1);

namespace Pistil;

/**
 * PISTIL's version. Keep it the same as version: in pistil/config.yaml and
 * the top entry of pistil/CHANGELOG.md (tests/php/test_static_checks.php checks).
 */
const VERSION = '0.2.0';

spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'Pistil\\', 7) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 7)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

date_default_timezone_set(Config::timezone());
