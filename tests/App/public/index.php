<?php

use FreezyBee\DataGridBundle\Tests\App\Kernel;
use Symfony\Component\HttpFoundation\Request;

// php -S 127.0.0.1:8000 -t tests/App/public tests/App/public/index.php
// bundle assets are served from the "bundles" symlink (the same layout as after assets:install)
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && is_string($path) && is_file(__DIR__ . $path)) {
    return false;
}

require __DIR__ . '/../../../vendor/autoload.php';

$kernel = new Kernel('test', true);
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
