<?php

namespace Tests\Feature;

use App\Http\Controllers\ManifestController;
use Illuminate\Http\Request;
use Tests\TestCase;

class PwaManifestTest extends TestCase
{
    public function test_manifest_is_public_and_declares_separate_any_and_maskable_icons(): void
    {
        $response = $this->get('/manifest.webmanifest');

        $response
            ->assertOk()
            ->assertHeader('content-type', 'application/manifest+json; charset=UTF-8')
            ->assertJsonPath('id', '/')
            ->assertJsonPath('start_url', '/')
            ->assertJsonPath('scope', '/')
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('icons.0', [
                'src' => '/pomobo-assets/icons/icon-192.png',
                'sizes' => '192x192',
                'type' => 'image/png',
                'purpose' => 'any',
            ])
            ->assertJsonPath('icons.1', [
                'src' => '/pomobo-assets/icons/icon-512.png',
                'sizes' => '512x512',
                'type' => 'image/png',
                'purpose' => 'any',
            ])
            ->assertJsonPath('icons.2', [
                'src' => '/pomobo-assets/icons/maskable-192.png',
                'sizes' => '192x192',
                'type' => 'image/png',
                'purpose' => 'maskable',
            ])
            ->assertJsonPath('icons.3', [
                'src' => '/pomobo-assets/icons/maskable-512.png',
                'sizes' => '512x512',
                'type' => 'image/png',
                'purpose' => 'maskable',
            ]);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('cache-control'));
    }

    public function test_manifest_and_offline_shell_remain_public_before_installation(): void
    {
        config(['installation.installed' => false]);

        $this->get('/manifest.webmanifest')->assertOk();
        $this->get('/offline')->assertOk();
        $this->get('/dashboard')->assertRedirect(route('install.language'));
    }

    public function test_manifest_respects_a_shared_hosting_base_path(): void
    {
        $request = Request::create('/pomobo/manifest.webmanifest');
        $request->server->set('SCRIPT_NAME', '/pomobo/index.php');
        $request->server->set('SCRIPT_FILENAME', '/var/www/pomobo/index.php');

        $manifest = app(ManifestController::class)($request)->getData(true);

        $this->assertSame('/pomobo/', $manifest['id']);
        $this->assertSame('/pomobo/', $manifest['start_url']);
        $this->assertSame('/pomobo/', $manifest['scope']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertStringStartsWith('/pomobo/pomobo-assets/icons/', $icon['src']);
            $this->assertStringNotContainsString('?', $icon['src']);
        }
    }

    public function test_installation_icon_files_have_the_declared_png_dimensions(): void
    {
        foreach ([
            'pomobo-assets/icons/favicon-48.png' => [48, 48],
            'apple-touch-icon.png' => [180, 180],
            'pomobo-assets/icons/icon-192.png' => [192, 192],
            'pomobo-assets/icons/icon-512.png' => [512, 512],
            'pomobo-assets/icons/maskable-192.png' => [192, 192],
            'pomobo-assets/icons/maskable-512.png' => [512, 512],
        ] as $relative => $expected) {
            $path = public_path($relative);
            $this->assertFileExists($path);
            $this->assertSame(hex2bin('89504e470d0a1a0a'), file_get_contents($path, false, null, 0, 8));
            $dimensions = getimagesize($path);
            $this->assertIsArray($dimensions);
            $this->assertSame($expected, [$dimensions[0], $dimensions[1]]);
            $this->assertSame('image/png', $dimensions['mime']);
        }

        $worker = file_get_contents(public_path('service-worker.js'));
        $this->assertIsString($worker);
        $this->assertStringContainsString('pomobo-shell-v9', $worker);
        $this->assertStringContainsString('pomobo-assets/icons/maskable-192.png', $worker);
        $this->assertStringNotContainsString("scoped('icons/", $worker);
        $this->assertStringContainsString('self.skipWaiting()', $worker);
    }
}
