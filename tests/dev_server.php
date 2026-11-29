<?php

/**
 * Router for PHP's built-in server, to run PISTIL on a dev PC without nginx
 * (see DEVELOPMENT.md). Plain files (CSS, JS, fonts, icons) are served as
 * they are, and everything else goes to index.php, like nginx does.
 *
 *   PISTIL_DATA_DIR=/tmp/pistil-dev php -S 127.0.0.1:8421 \
 *       -t pistil/rootfs/opt/pistil/public tests/dev_server.php
 */

$public = __DIR__ . '/../pistil/rootfs/opt/pistil/public';
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && strpos($path, '..') === false && is_file($public . $path) && substr($path, -4) !== '.php') {
    return false;
}
// Like nginx: index.php is the only PHP that runs
if (substr($path, -4) === '.php' && $path !== '/index.php') {
    http_response_code(404);
    echo 'Not found';
    return true;
}
if (getenv('PISTIL_DATA_DIR') === false || getenv('PISTIL_DATA_DIR') === '') {
    http_response_code(500);
    echo 'Set PISTIL_DATA_DIR to a scratch folder first (see DEVELOPMENT.md).';
    return true;
}
require $public . '/index.php';
