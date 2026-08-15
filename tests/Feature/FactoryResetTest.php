<?php

namespace Tests\Feature;

use App\Services\InstallationResetService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FactoryResetTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/pomobo-factory-reset-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700, true);
        mkdir($this->directory.'/sessions', 0700, true);
        file_put_contents($this->directory.'/installed.php', "<?php\nreturn ['installed' => true];\n");
        file_put_contents($this->directory.'/installation.php', "<?php\nreturn ['installed' => false];\n");
        file_put_contents($this->directory.'/pomobo.sqlite', '');
        file_put_contents($this->directory.'/sessions/active-session', 'session-state');

        config([
            'installation.installed' => true,
            'installation.browser_managed' => true,
            'installation.directory' => $this->directory,
            'database.default' => 'factory_reset',
            'database.connections.factory_reset' => [
                'driver' => 'sqlite',
                'database' => $this->directory.'/pomobo.sqlite',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'session.driver' => 'file',
            'session.files' => $this->directory.'/sessions',
        ]);
        DB::purge();
    }

    protected function tearDown(): void
    {
        DB::purge('factory_reset');

        foreach ([
            'sessions/active-session',
            'pomobo.sqlite',
            'pomobo.sqlite-wal',
            'pomobo.sqlite-shm',
            'installation.php',
            'installed.php',
            'install.lock',
        ] as $file) {
            @unlink($this->directory.'/'.$file);
        }
        @rmdir($this->directory.'/sessions');
        @rmdir($this->directory);

        parent::tearDown();
    }

    public function test_factory_reset_removes_database_installation_state_and_sessions(): void
    {
        app(InstallationResetService::class)->factoryReset();

        $this->assertFileDoesNotExist($this->directory.'/pomobo.sqlite');
        $this->assertFileDoesNotExist($this->directory.'/installed.php');
        $this->assertFileDoesNotExist($this->directory.'/installation.php');
        $this->assertFileDoesNotExist($this->directory.'/sessions/active-session');
        $this->assertFalse(config('installation.installed'));

        $this->get('/')->assertRedirect(route('install.language'));
        $this->get('/install')->assertOk()->assertSee('name="locale"', false);
    }
}
