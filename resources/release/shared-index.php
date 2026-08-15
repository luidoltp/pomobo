<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$applicationRoot = __DIR__.'/_pomobo';
$inspectRequirements = require $applicationRoot.'/bootstrap/installer-preflight.php';
$https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';
$locale = str_starts_with(strtolower((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'de')), 'en') ? 'en' : 'de';
$preflight = $inspectRequirements($applicationRoot, $https, $locale);

if ($preflight['has_errors']) {
    http_response_code(503);
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');

    $translations = $preflight['translations'];
    echo '<!doctype html><html lang="'.$locale.'"><meta charset="utf-8"><title>Pomobo · '
        .htmlspecialchars($translations['page_title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</title>';
    echo '<main><h1>'.htmlspecialchars($translations['page_heading'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</h1><p>'
        .htmlspecialchars($translations['page_text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</p><ul>';
    foreach ($preflight['checks'] as $check) {
        echo '<li><strong>'
            .htmlspecialchars(strtoupper($check['status']).' · '.$check['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            .'</strong><br>'
            .htmlspecialchars($check['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            .'</li>';
    }
    echo '</ul></main></html>';
    exit;
}

if (file_exists($maintenance = $applicationRoot.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $applicationRoot.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $applicationRoot.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
