<?php

namespace App\Support;

use App\Exceptions\InstallationException;
use App\Exceptions\InstallationLockedException;

class InstallationManager
{
    public function isInstalled(): bool
    {
        return (bool) config('installation.installed', false);
    }

    public function directory(): string
    {
        return (string) config('installation.directory', storage_path('app/pomobo'));
    }

    public function sqlitePath(): string
    {
        return $this->directory().DIRECTORY_SEPARATOR.'pomobo.sqlite';
    }

    public function applicationKey(): string
    {
        $configuration = $this->readConfiguration();

        if (! isset($configuration['app_key']) || ! is_string($configuration['app_key'])) {
            throw new InstallationException(__('installer.errors.application_key'));
        }

        return $configuration['app_key'];
    }

    /**
     * @return resource
     */
    public function acquireLock()
    {
        $this->ensureDirectory();
        $handle = @fopen($this->directory().DIRECTORY_SEPARATOR.'install.lock', 'c+b');

        if (! is_resource($handle) || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) {
                fclose($handle);
            }

            throw new InstallationLockedException(__('installer.errors.locked'));
        }

        return $handle;
    }

    /**
     * @param  resource  $handle
     */
    public function releaseLock($handle): void
    {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function complete(array $values): void
    {
        $this->ensureDirectory();
        $completedPath = $this->completedPath();

        if (is_file($completedPath)) {
            throw new InstallationException(__('installer.errors.already_installed'));
        }

        $configuration = [
            'installed' => true,
            'app_name' => (string) $values['app_name'],
            'app_key' => $this->applicationKey(),
            'app_url' => (string) $values['app_url'],
            'locale' => (string) $values['locale'],
            'timezone' => (string) $values['timezone'],
            'currency' => (string) $values['currency'],
            'database' => $values['database'],
            'secure_cookies' => (bool) $values['secure_cookies'],
        ];

        $this->writeAtomically($completedPath, $configuration);
        config(['installation.installed' => true]);
    }

    public function resetConfiguration(): void
    {
        $completedPath = $this->completedPath();

        if (! is_file($completedPath)) {
            throw new InstallationException(__('installer.errors.completed_missing'));
        }

        $bootstrapPath = $this->bootstrapPath();
        if (is_file($bootstrapPath) && ! @unlink($bootstrapPath)) {
            throw new InstallationException(__('installer.errors.bootstrap_remove'));
        }

        if (! @unlink($completedPath)) {
            throw new InstallationException(__('installer.errors.reset'));
        }

        config(['installation.installed' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    private function readConfiguration(): array
    {
        $path = is_file($this->completedPath()) ? $this->completedPath() : $this->bootstrapPath();

        if (! is_file($path)) {
            throw new InstallationException(__('installer.errors.configuration_missing'));
        }

        $configuration = require $path;

        if (! is_array($configuration)) {
            throw new InstallationException(__('installer.errors.configuration_invalid'));
        }

        return $configuration;
    }

    private function ensureDirectory(): void
    {
        $directory = $this->directory();

        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new InstallationException(__('installer.errors.directory_create'));
        }

        if (! is_writable($directory)) {
            throw new InstallationException(__('installer.errors.directory_writable'));
        }
    }

    /**
     * @param  array<string, mixed>  $configuration
     */
    private function writeAtomically(string $destination, array $configuration): void
    {
        $temporary = $this->directory().DIRECTORY_SEPARATOR.'.installed.'.bin2hex(random_bytes(8)).'.tmp';
        $contents = "<?php\n\ndeclare(strict_types=1);\n\nreturn ".var_export($configuration, true).";\n";
        $handle = @fopen($temporary, 'x+b');

        if (! is_resource($handle)) {
            throw new InstallationException(__('installer.errors.configuration_create'));
        }

        try {
            @chmod($temporary, 0600);
            $written = fwrite($handle, $contents);

            if ($written !== strlen($contents)) {
                throw new InstallationException(__('installer.errors.configuration_write'));
            }

            fflush($handle);
            if (function_exists('fsync')) {
                fsync($handle);
            }
            fclose($handle);
            $handle = null;

            if (! @rename($temporary, $destination)) {
                throw new InstallationException(__('installer.errors.configuration_complete'));
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private function bootstrapPath(): string
    {
        return $this->directory().DIRECTORY_SEPARATOR.'installation.php';
    }

    private function completedPath(): string
    {
        return $this->directory().DIRECTORY_SEPARATOR.'installed.php';
    }
}
