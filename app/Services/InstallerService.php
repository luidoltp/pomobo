<?php

namespace App\Services;

use App\Exceptions\InstallationException;
use App\Models\Setting;
use App\Models\User;
use App\Support\InstallationManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

class InstallerService
{
    public function __construct(
        private readonly InstallationManager $installation,
        private readonly WebCronKeyService $cronKeys,
    ) {}

    /**
     * @param  array<string, mixed>  $database
     * @return array<string, mixed>
     */
    public function testDatabase(array $database): array
    {
        $driver = (string) ($database['driver'] ?? 'sqlite');

        if ($driver === 'sqlite') {
            $path = $this->installation->sqlitePath();
            $directory = dirname($path);

            if (file_exists($path)) {
                throw new InstallationException(__('installer.errors.sqlite_exists'));
            }

            if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
                throw new InstallationException(__('installer.errors.secure_directory'));
            }

            if (! is_writable($directory)) {
                throw new InstallationException(__('installer.errors.secure_directory_writable'));
            }

            try {
                new PDO('sqlite::memory:');
            } catch (Throwable) {
                throw new InstallationException(__('installer.errors.sqlite_open'));
            }

            return [
                'driver' => 'sqlite',
                'database' => $path,
            ];
        }

        if (! in_array($driver, ['mariadb', 'mysql'], true)) {
            throw new InstallationException(__('installer.errors.database_driver'));
        }

        $normalized = [
            'driver' => $driver,
            'host' => (string) $database['host'],
            'port' => (int) $database['port'],
            'database' => (string) $database['database'],
            'username' => (string) $database['username'],
            'password' => (string) $database['password'],
        ];

        $pdo = $this->connectMariaDb($normalized);
        $this->assertMariaDbEmpty($pdo);

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $database
     * @param  array<string, mixed>  $administrator
     */
    public function install(array $settings, array $database, array $administrator): User
    {
        $lock = $this->installation->acquireLock();
        $createdSqlite = null;
        $configuredDriver = null;
        $migrationsStarted = false;

        try {
            if ($this->installation->isInstalled()) {
                throw new InstallationException(__('installer.errors.already_installed'));
            }

            $database = $this->testDatabase($database);
            $configuredDriver = (string) $database['driver'];

            if ($configuredDriver === 'sqlite') {
                $createdSqlite = (string) $database['database'];
                $handle = @fopen($createdSqlite, 'x+b');

                if (! is_resource($handle)) {
                    throw new InstallationException(__('installer.errors.database_create'));
                }

                fclose($handle);
                @chmod($createdSqlite, 0600);
            }

            $this->configureDatabase($database);
            config([
                'cache.default' => 'file',
                'session.driver' => 'file',
                'session.secure' => (bool) $settings['secure_cookies'],
            ]);

            Artisan::call('optimize:clear');
            $migrationsStarted = true;

            if (Artisan::call('migrate', ['--force' => true]) !== 0) {
                throw new InstallationException(__('installer.errors.migrations'));
            }

            /** @var User $user */
            $user = DB::transaction(function () use ($settings, $administrator): User {
                $values = [
                    'application_name' => (string) $settings['app_name'],
                    'default_currency' => (string) $settings['currency'],
                    'timezone' => (string) $settings['timezone'],
                    'persistent_login_days' => '180',
                    'transactions_per_page' => '25',
                    'language' => (string) $settings['locale'],
                ];

                foreach ($values as $key => $value) {
                    Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
                }

                return User::query()->create([
                    'username' => mb_strtolower((string) $administrator['username']),
                    'display_name' => (string) $administrator['display_name'],
                    'email' => $administrator['email'] ?: null,
                    'password' => (string) $administrator['password'],
                    'is_admin' => true,
                    'is_active' => true,
                    'locale' => (string) $settings['locale'],
                ]);
            });

            $this->cronKeys->current();

            if (Artisan::call('view:cache') !== 0) {
                throw new InstallationException(__('installer.errors.views'));
            }

            $this->installation->complete([
                ...$settings,
                'database' => $database,
            ]);

            config([
                'app.name' => $settings['app_name'],
                'app.url' => $settings['app_url'],
                'app.locale' => $settings['locale'],
                'app.timezone' => $settings['timezone'],
                'pomobo.application_name' => $settings['app_name'],
                'pomobo.default_currency' => $settings['currency'],
                'pomobo.timezone' => $settings['timezone'],
                'pomobo.language' => $settings['locale'],
            ]);

            return $user;
        } catch (InstallationException $exception) {
            $this->cleanupFailedInstallation($configuredDriver, $createdSqlite, $migrationsStarted);

            throw $exception;
        } catch (Throwable) {
            $this->cleanupFailedInstallation($configuredDriver, $createdSqlite, $migrationsStarted);

            throw new InstallationException(__('installer.errors.failed_safe'));
        } finally {
            $this->installation->releaseLock($lock);
        }
    }

    /**
     * @param  array<string, mixed>  $database
     */
    private function configureDatabase(array $database): void
    {
        $driver = (string) $database['driver'];

        if ($driver === 'sqlite') {
            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => $database['database'],
                'database.connections.sqlite.foreign_key_constraints' => true,
            ]);
        } else {
            config([
                'database.default' => $driver,
                'database.connections.'.$driver.'.host' => $database['host'],
                'database.connections.'.$driver.'.port' => (string) $database['port'],
                'database.connections.'.$driver.'.database' => $database['database'],
                'database.connections.'.$driver.'.username' => $database['username'],
                'database.connections.'.$driver.'.password' => $database['password'],
            ]);
        }

        DB::purge();
        DB::setDefaultConnection($driver);
    }

    /**
     * @param  array<string, mixed>  $database
     */
    private function connectMariaDb(array $database): PDO
    {
        try {
            return new PDO(
                sprintf(
                    'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                    $database['host'],
                    $database['port'],
                    $database['database'],
                ),
                (string) $database['username'],
                (string) $database['password'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ],
            );
        } catch (Throwable) {
            throw new InstallationException(__('installer.errors.database_connection'));
        }
    }

    private function assertMariaDbEmpty(PDO $pdo): void
    {
        try {
            $statement = $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()');
            $tableCount = $statement === false ? 1 : (int) $statement->fetchColumn();
        } catch (Throwable) {
            throw new InstallationException(__('installer.errors.database_schema'));
        }

        if ($tableCount !== 0) {
            throw new InstallationException(__('installer.errors.database_not_empty'));
        }
    }

    private function cleanupFailedInstallation(?string $driver, ?string $sqlitePath, bool $migrationsStarted): void
    {
        if ($this->installation->isInstalled()) {
            return;
        }

        if ($driver !== null && $migrationsStarted && $driver !== 'sqlite') {
            try {
                Artisan::call('migrate:reset', ['--force' => true]);
            } catch (Throwable) {
                // A retry remains blocked if the hosting database cannot be restored safely.
            }
        }

        try {
            DB::disconnect();
            DB::purge();
        } catch (Throwable) {
            // Cleanup must never expose database details.
        }

        if ($sqlitePath !== null && is_file($sqlitePath)) {
            @unlink($sqlitePath);
            @unlink($sqlitePath.'-wal');
            @unlink($sqlitePath.'-shm');
        }
    }
}
