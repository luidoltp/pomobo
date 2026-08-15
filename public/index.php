<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$inspectRequirements = require __DIR__.'/../bootstrap/installer-preflight.php';
$https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off';
$locale = str_starts_with(strtolower((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'de')), 'en') ? 'en' : 'de';
$preflight = $inspectRequirements(dirname(__DIR__), $https, $locale);

if ($preflight['has_errors']) {
    http_response_code(503);
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');

    $items = '';
    foreach ($preflight['checks'] as $check) {
        $status = htmlspecialchars(strtoupper($check['status']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $label = htmlspecialchars($check['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $message = htmlspecialchars($check['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $items .= '<li><strong>'.$status.' · '.$label.'</strong><br>'.$message.'</li>';
    }
    $translations = $preflight['translations'];

    echo '<!doctype html><html lang="'.$locale.'"><head><meta charset="utf-8">'
        .'<meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<title>Pomobo · '.htmlspecialchars($translations['page_title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</title>'
        .'<style>body{font-family:system-ui,sans-serif;max-width:52rem;margin:3rem auto;padding:0 1rem;line-height:1.5}'
        .'li{margin:.75rem 0;padding:.75rem;border:1px solid #bbb;border-radius:.5rem}</style>'
        .'</head><body><main><h1>'.htmlspecialchars($translations['page_heading'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</h1>'
        .'<p>'.htmlspecialchars($translations['page_text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</p>'
        .'<ul>'.$items.'</ul></main></body></html>';
    exit;
}

if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/../vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
