<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SharedHostingUpdateService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class SharedHostingUpdateTest extends TestCase
{
    use DatabaseMigrations;

    private string $directory;

    private string $versionManifest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/pomobo-update-test-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700, true);
        $this->versionManifest = $this->directory.'/installed-release.json';
        file_put_contents($this->versionManifest, json_encode($this->manifest('1.0.0-rc4'), JSON_THROW_ON_ERROR));
        config([
            'update.directory' => $this->directory.'/updates',
            'update.force_available_for_tests' => true,
            'pomobo.release_manifest_path' => $this->versionManifest,
            'pomobo.version' => '1.0.0-rc4',
        ]);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->directory);
        parent::tearDown();
    }

    public function test_only_admin_can_open_updater(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $this->get(route('admin.update.show'))->assertRedirect('/login');
        $this->actingAs($user)->get(route('admin.update.show'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.update.show'))->assertOk()->assertSee('1.0.0-rc4');
    }

    public function test_valid_package_is_staged_and_backed_up_before_deployment(): void
    {
        $package = $this->package('1.0.0-rc5');
        $result = app(SharedHostingUpdateService::class)->prepare($package);
        $this->assertSame('1.0.0-rc5', $result['version']);
        $statePath = $this->directory.'/updates/state.json';
        $this->assertFileExists($statePath);
        $state = json_decode((string) file_get_contents($statePath), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('staged', $state['phase']);
        $this->assertSame(hash('sha256', $result['token']), $state['token_hash']);
        $this->assertStringNotContainsString($result['token'], (string) file_get_contents($statePath));
        $this->assertFileExists($this->directory.'/updates/backups/'.$result['backup']);
        $this->assertDirectoryExists($state['stage']);
        $this->assertFileExists($state['stage'].'/_pomobo/artisan');
    }

    public function test_public_update_repairs_server_readable_asset_permissions(): void
    {
        $source = $this->directory.'/source';
        $destination = $this->directory.'/public';
        mkdir($source.'/icons', 0700, true);
        mkdir($destination.'/icons', 0700, true);
        file_put_contents($source.'/icons/icon.png', 'updated');
        file_put_contents($destination.'/icons/icon.png', 'old');
        chmod($destination.'/icons/icon.png', 0600);

        $method = new \ReflectionMethod(SharedHostingUpdateService::class, 'copyTree');
        $method->invoke(app(SharedHostingUpdateService::class), $source, $destination, [], true);
        clearstatcache(true, $destination.'/icons');
        clearstatcache(true, $destination.'/icons/icon.png');

        $this->assertSame(0755, fileperms($destination.'/icons') & 0777);
        $this->assertSame(0644, fileperms($destination.'/icons/icon.png') & 0777);
        $this->assertSame('updated', file_get_contents($destination.'/icons/icon.png'));
    }

    public function test_staged_update_blocks_normal_application_but_not_admin_update_flow(): void
    {
        $admin = User::factory()->admin()->create();
        $result = app(SharedHostingUpdateService::class)->prepare($this->package('1.0.0-rc5'));
        $this->withSession(['pomobo.update_token' => $result['token']])->actingAs($admin)
            ->get('/dashboard')->assertStatus(503)->assertSee(__('ui.update.maintenance_title'));
        $this->get(route('admin.update.show'))->assertOk()->assertSee('1.0.0-rc5');
    }

    public function test_traversal_and_downgrades_are_rejected_before_backup(): void
    {
        $this->expectException(RuntimeException::class);
        app(SharedHostingUpdateService::class)->prepare($this->package('1.0.0-rc5', ['../outside.php' => 'unsafe']));
    }

    public function test_unsafe_paths_downgrades_and_invalid_semver_are_rejected(): void
    {
        foreach ([
            $this->package('1.0.0-rc5', ['/absolute.php' => 'unsafe']),
            $this->package('1.0.0-rc5', ['folder\\file.php' => 'unsafe']),
            $this->package('1.0.0-rc3'),
            $this->package('01.0.0'),
        ] as $package) {
            $this->assertPackageRejected($package);
        }
        $this->assertDirectoryDoesNotExist($this->directory.'/updates/backups');
    }

    public function test_updater_format_and_prerelease_order_are_validated(): void
    {
        $this->assertPackageRejected($this->package(
            '1.0.0-rc5',
            manifest: ['minimum_updater_format' => 2],
        ));
        $this->assertPackageRejected($this->package(
            '1.0.0-rc5',
            manifest: ['minimum_updater_format' => null],
        ));

        file_put_contents(
            $this->versionManifest,
            json_encode($this->manifest('1.0.0-rc9'), JSON_THROW_ON_ERROR),
        );
        $result = app(SharedHostingUpdateService::class)->prepare($this->package('1.0.0-rc10'));
        $this->assertSame('1.0.0-rc10', $result['version']);
    }

    public function test_same_version_is_rejected(): void
    {
        try {
            app(SharedHostingUpdateService::class)->prepare($this->package('1.0.0-rc4'));
            $this->fail('Same-version package was accepted.');
        } catch (RuntimeException $exception) {
            $this->assertSame(__('ui.update.not_newer', ['version' => '1.0.0-rc4']), $exception->getMessage());
        }
        $this->assertDirectoryDoesNotExist($this->directory.'/updates/backups');
    }

    public function test_manual_ftp_finalize_creates_backup_runs_migrations_and_audits(): void
    {
        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->post(route('admin.update.manual-finalize'));
        $response->assertRedirect(route('admin.update.show'))->assertSessionHas('status');
        $this->assertDatabaseHas('audit_logs', [
            'actor_user_id' => $admin->id,
            'event' => 'application.manual_update_finalized',
        ]);
        $backup = session('pomobo.update_backup');
        $this->assertIsString($backup);
        $this->assertFileExists($this->directory.'/updates/backups/'.$backup);
        $this->assertFileDoesNotExist($this->directory.'/updates/state.json');
    }

    /**
     * @param  array<string, string>  $extra
     * @param  array<string, mixed>  $manifest
     */
    private function package(string $version, array $extra = [], array $manifest = []): UploadedFile
    {
        $path = $this->directory.'/package-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $manifest = json_encode(array_replace($this->manifest($version), $manifest), JSON_THROW_ON_ERROR);
        $zip->addFromString('pomobo-release.json', $manifest);
        $zip->addFromString('_pomobo/pomobo-release.json', $manifest);
        $zip->addFromString('_pomobo/artisan', '#!/usr/bin/env php');
        $zip->addFromString('index.php', '<?php');
        foreach ($extra as $name => $value) {
            $zip->addFromString($name, $value);
        }
        $zip->close();

        return new UploadedFile($path, basename($path), 'application/zip', null, true);
    }

    private function assertPackageRejected(UploadedFile $package): void
    {
        try {
            app(SharedHostingUpdateService::class)->prepare($package);
            $this->fail('Invalid update package was accepted.');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        }
    }

    /** @return array<string, mixed> */
    private function manifest(string $version): array
    {
        return [
            'application' => 'pomobo', 'manifest_format' => 1, 'version' => $version,
            'package_type' => 'shared-root', 'commit' => str_repeat('a', 40),
            'minimum_updater_format' => 1,
        ];
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }
        foreach (scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $directory.DIRECTORY_SEPARATOR.$name;
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }
        @rmdir($directory);
    }
}
