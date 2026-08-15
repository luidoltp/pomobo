<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\InstallationManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    private string $installerDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installerDirectory = sys_get_temp_dir().'/pomobo-installer-'.bin2hex(random_bytes(8));
        mkdir($this->installerDirectory, 0700, true);
        mkdir($this->installerDirectory.'/sessions', 0700, true);
        $configuration = [
            'installed' => false, 'app_name' => 'Pomobo',
            'app_key' => 'base64:'.base64_encode(random_bytes(32)),
            'database' => ['driver' => 'sqlite', 'database' => $this->installerDirectory.'/pomobo.sqlite'],
        ];
        file_put_contents($this->installerDirectory.'/installation.php', "<?php\nreturn ".var_export($configuration, true).";\n");
        config([
            'installation.installed' => false, 'installation.directory' => $this->installerDirectory,
            'installation.requirement_overrides' => [], 'cache.default' => 'array',
            'session.driver' => 'file', 'session.files' => $this->installerDirectory.'/sessions',
        ]);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->installerDirectory);
        parent::tearDown();
    }

    public function test_language_is_the_first_installer_step(): void
    {
        $this->withHeader('Accept-Language', 'de')->get('/install')->assertOk()->assertSee('Choose language')->assertSee('Step 1 of 6')->assertSee('<option value="en" selected>', false);
    }

    public function test_uninstalled_application_redirects_to_language_step(): void
    {
        $this->get('/')->assertRedirect(route('install.language'));
    }

    public function test_successful_german_sqlite_installation_preserves_key_and_locale(): void
    {
        $password = 'SicheresPasswort123';
        $bootstrapKey = app(InstallationManager::class)->applicationKey();
        $this->completeInstaller($password, 'de')->assertRedirect(route('install.complete'));
        $this->assertFileExists($this->installerDirectory.'/installed.php');
        $this->assertFileExists($this->installerDirectory.'/pomobo.sqlite');
        $installed = require $this->installerDirectory.'/installed.php';
        $this->assertTrue($installed['installed']);
        $this->assertSame($bootstrapKey, $installed['app_key']);
        $this->assertSame('de', $installed['locale']);
        $this->assertMatchesRegularExpression('/^base64:[A-Za-z0-9+\\/]{43}=$/', $installed['app_key']);
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $this->assertTrue($admin->is_admin);
        $this->assertTrue($admin->is_active);
        $this->assertSame('de', $admin->locale);
        $this->assertTrue(Hash::check($password, $admin->password));
        $this->assertSame('Familienkasse', Setting::query()->findOrFail('application_name')->value);
        $this->assertSame('de', Setting::query()->findOrFail('language')->value);
        $this->assertTrue(Schema::hasTable('transactions'));
        $this->assertAuthenticatedAs($admin);
        $this->get('/install/complete')->assertOk()->assertSee('Pomobo ist installiert')->assertSee('artisan schedule:run');
        $this->get('/install')->assertNotFound();
    }

    public function test_complete_installer_runs_in_english(): void
    {
        $this->completeInstaller('SecurePassword123', 'en')->assertRedirect(route('install.complete'));
        $admin = User::query()->where('username', 'admin')->firstOrFail();
        $this->assertSame('en', $admin->locale);
        $this->assertSame('en', Setting::query()->findOrFail('language')->value);
        $this->get('/install/complete')->assertOk()->assertSee('Pomobo is installed')->assertSee('Configure the cron job once');
        Auth::logout();
        $this->get('/login')->assertOk()->assertSee('Sign in')->assertDontSee('Anmelden');
    }

    public function test_existing_sqlite_database_is_not_overwritten(): void
    {
        $path = $this->installerDirectory.'/pomobo.sqlite';
        file_put_contents($path, 'do-not-overwrite');
        $before = hash_file('sha256', $path);
        $this->advanceToDatabase();
        $this->post(route('install.database.store'), ['driver' => 'sqlite'])->assertSessionHasErrors('database_connection');
        $this->assertSame($before, hash_file('sha256', $path));
        $this->assertFileDoesNotExist($this->installerDirectory.'/installed.php');
    }

    public function test_invalid_system_requirement_blocks_progress(): void
    {
        config(['installation.requirement_overrides' => ['ext-pdo_sqlite' => 'error']]);
        $this->chooseLanguage();
        $this->post(route('install.system.accept'))->assertSessionHasErrors('system');
        $this->get(route('install.configuration'))->assertRedirect(route('install.system'));
    }

    public function test_non_writable_storage_is_reported_as_error(): void
    {
        config(['installation.requirement_overrides' => ['storage' => 'error']]);
        $this->chooseLanguage();
        $this->get(route('install.system'))->assertOk()->assertSee('Fehler', false)->assertSee('Testvorgabe: error');
    }

    public function test_invalid_mariadb_credentials_do_not_expose_password(): void
    {
        $this->advanceToDatabase();
        $secret = 'database-secret-never-render';
        $response = $this->post(route('install.database.store'), [
            'driver' => 'mariadb', 'host' => '127.0.0.1', 'port' => 1,
            'database' => 'pomobo', 'username' => 'pomobo', 'password' => $secret,
        ]);
        $response->assertSessionHasErrors('database_connection')->assertDontSee($secret, false);
        $this->assertFileDoesNotExist($this->installerDirectory.'/installed.php');
    }

    public function test_parallel_installation_attempt_is_rejected_without_marking_complete(): void
    {
        $this->advanceToAdministrator();
        $manager = app(InstallationManager::class);
        $lock = $manager->acquireLock();
        try {
            $this->post(route('install.install'), $this->administratorPayload())->assertStatus(409)->assertSessionHasErrors('installation');
        } finally {
            $manager->releaseLock($lock);
        }
        $this->assertFileDoesNotExist($this->installerDirectory.'/installed.php');
        $this->assertFileDoesNotExist($this->installerDirectory.'/pomobo.sqlite');
    }

    /** @return TestResponse<Response> */
    private function completeInstaller(string $password, string $locale): TestResponse
    {
        $this->advanceToAdministrator($locale);

        return $this->post(route('install.install'), $this->administratorPayload($password));
    }

    private function chooseLanguage(string $locale = 'de'): void
    {
        $this->post(route('install.language.store'), ['locale' => $locale])->assertRedirect(route('install.system'));
    }

    private function advanceToDatabase(string $locale = 'de'): void
    {
        $this->chooseLanguage($locale);
        $this->post(route('install.system.accept'))->assertRedirect(route('install.configuration'));
        $this->post(route('install.configuration.store'), [
            'app_name' => 'Familienkasse', 'timezone' => 'Europe/Vienna', 'currency' => 'EUR',
        ])->assertRedirect(route('install.database'));
    }

    private function advanceToAdministrator(string $locale = 'de'): void
    {
        $this->advanceToDatabase($locale);
        $this->post(route('install.database.store'), ['driver' => 'sqlite'])->assertRedirect(route('install.administrator'));
    }

    /** @return array<string, string> */
    private function administratorPayload(string $password = 'SicheresPasswort123'): array
    {
        return [
            'username' => 'admin', 'display_name' => 'Administrator', 'email' => 'admin@example.test',
            'password' => $password, 'password_confirmation' => $password,
        ];
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }
        $items = scandir($directory);
        if (! is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $directory.DIRECTORY_SEPARATOR.$item;
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }
        @rmdir($directory);
    }
}
