<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

$applicationRoot = is_dir(__DIR__.'/_pomobo') ? __DIR__.'/_pomobo' : dirname(__DIR__);
$installed = is_file($applicationRoot.'/.env')
    || is_file($applicationRoot.'/storage/app/pomobo/installed.php');

if (! $installed) {
    http_response_code(404);
    exit;
}

$inspectRequirements = require $applicationRoot.'/bootstrap/installer-preflight.php';
$https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';

if ($inspectRequirements($applicationRoot, $https)['has_errors']) {
    http_response_code(404);
    exit;
}

if (is_file($applicationRoot.'/storage/framework/maintenance.php')) {
    http_response_code(404);
    exit;
}

define('LARAVEL_START', microtime(true));
define('POMOBO_WEB_CRON_ENTRY', true);

$query = (string) ($_SERVER['QUERY_STRING'] ?? '');
$_SERVER['REQUEST_URI'] = '/internal/web-cron'.($query === '' ? '' : '?'.$query);
$_SERVER['HTTP_ACCEPT'] = 'application/json';

require $applicationRoot.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $applicationRoot.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
