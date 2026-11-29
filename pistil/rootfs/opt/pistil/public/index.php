<?php

/**
 * PISTIL's only page script. nginx sends every page request here
 * (etc/nginx/nginx.conf) and src/Web/App.php decides what to show or do.
 * Everything else under public/ is a plain file: CSS, JS, fonts and icons.
 */

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

Pistil\Web\App::run();
