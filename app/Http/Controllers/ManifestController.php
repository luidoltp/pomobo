<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ManifestController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $name = (string) config('pomobo.application_name', 'Pomobo');
        $base = rtrim($request->getBaseUrl(), '/');
        $path = static fn (string $relative): string => ($base === '' ? '' : $base).'/'.ltrim($relative, '/');

        return response()->json([
            'name' => $name,
            'short_name' => mb_substr($name, 0, 24),
            'description' => __('ui.manifest.description'),
            'lang' => app()->getLocale(),
            'id' => $path('/'),
            'start_url' => $path('/'),
            'scope' => $path('/'),
            'display' => 'standalone',
            'background_color' => '#f2f8f7',
            'theme_color' => '#006f73',
            'icons' => [
                ['src' => $path('pomobo-assets/icons/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $path('pomobo-assets/icons/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $path('pomobo-assets/icons/maskable-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'maskable'],
                ['src' => $path('pomobo-assets/icons/maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
        ], 200, [
            'Content-Type' => 'application/manifest+json; charset=UTF-8',
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
