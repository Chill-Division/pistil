<?php

/**
 * Run at start-up (etc/cont-init.d/10-pistil.sh): creates the database, or
 * brings it up to date after an update, before any page is served.
 *
 * It never stops the app starting. If something's wrong, it says so in the
 * app's log and the pages show the same message, which is easier to find
 * than an app that won't start.
 */

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Pistil\Config;
use Pistil\Db;
use Pistil\Log;
use Pistil\Schema;

Log::context('start-up');
Log::catchPhpWarnings();
try {
    $pdo = Db::open(Config::dbPath());
    Log::info('PISTIL ' . Pistil\VERSION . ' started', [
        'php' => PHP_VERSION,
        'sqlite' => (string) $pdo->query('SELECT sqlite_version()')->fetchColumn(),
        'database_step' => Schema::version($pdo),
        'machine' => php_uname('m'),
    ]);
} catch (Throwable $e) {
    Log::exception($e, 'The database needs attention');
}
exit(0);
