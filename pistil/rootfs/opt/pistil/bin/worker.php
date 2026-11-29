<?php

/**
 * One pass of PISTIL's background loop. etc/services.d/worker runs it once
 * a minute, each time as a fresh PHP process. See src/Worker.php for what it
 * does.
 */

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use Pistil\Clock;
use Pistil\Config;
use Pistil\Db;
use Pistil\HomeAssistant;
use Pistil\Log;
use Pistil\Worker;

Log::context('worker');
Log::catchPhpWarnings();

// One pass at a time, even if a slow one runs over the minute
$lock = fopen(Config::dataDir() . '/worker.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

try {
    $pdo = Db::open(Config::dbPath());
    Worker::run($pdo, HomeAssistant::fromConfig(), Clock::now()->getTimestamp());
} catch (Throwable $e) {
    // Worker::run catches each job's errors, so this is the database itself
    Log::exception($e, 'The background loop stopped');
}
exit(0);
