<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class InstallerBootstrapTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_first_web_bootstrap_generates_persistent_random_application_key(): void
    {
        $directory = sys_get_temp_dir().'/pomobo-bootstrap-'.bin2hex(random_bytes(8));
        mkdir($directory, 0700, true);

        putenv('POMOBO_INSTALLATION_CONFIG_DIR='.$directory);
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $loader = require base_path('bootstrap/installer.php');
        $loader($directory);

        $path = $directory.'/installation.php';
        $this->assertFileExists($path);

        /** @var array<string, mixed> $configuration */
        $configuration = require $path;
        $this->assertFalse($configuration['installed']);
        $this->assertMatchesRegularExpression('/^base64:[A-Za-z0-9+\\/]{43}=$/', $configuration['app_key']);
        $this->assertSame($configuration['app_key'], getenv('APP_KEY'));

        @unlink($directory.'/installation.php');
        @unlink($directory.'/bootstrap.lock');
        @rmdir($directory);
    }
}
