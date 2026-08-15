<?php

namespace Tests\Feature;

use App\Services\ReleaseVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReleaseVersionTest extends TestCase
{
    use RefreshDatabase;

    private string $manifestPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manifestPath = sys_get_temp_dir().'/pomobo-release-'.bin2hex(random_bytes(8)).'.json';
        config(['pomobo.release_manifest_path' => $this->manifestPath]);
    }

    protected function tearDown(): void
    {
        @unlink($this->manifestPath);
        parent::tearDown();
    }

    public function test_explicit_release_manifest_is_the_runtime_source(): void
    {
        file_put_contents($this->manifestPath, json_encode([
            'application' => 'pomobo', 'manifest_format' => 1, 'version' => '1.2.3-rc1',
            'package_type' => 'shared-root', 'commit' => str_repeat('a', 40),
        ], JSON_THROW_ON_ERROR));
        $this->assertSame('1.2.3-rc1', app(ReleaseVersion::class)->version());
    }

    public function test_development_checkout_has_commit_based_version_not_ci(): void
    {
        $version = app(ReleaseVersion::class)->version();
        $this->assertMatchesRegularExpression('/^dev-(?:[0-9a-f]{7}|unknown)$/', $version);
        $this->assertNotSame('ci', $version);
    }

    public function test_about_page_displays_configured_exact_version(): void
    {
        config(['pomobo.version' => '1.2.3-rc1']);
        $this->get(route('about'))->assertOk()->assertSee('1.2.3-rc1')->assertSee('data-testid="pomobo-version"', false);
    }
}
