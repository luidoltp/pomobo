<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;
use ZipArchive;

class SharedHostingUpdateService
{
    public function __construct(
        private readonly DatabaseBackupService $backups,
        private readonly ReleaseVersion $versions,
    ) {}

    public function isAvailable(): bool
    {
        return (app()->environment('testing') && (bool) config('update.force_available_for_tests'))
            || ((bool) config('installation.browser_managed', false)
            && basename(base_path()) === '_pomobo'
            && realpath(dirname(base_path())) === realpath(public_path()));
    }

    /** @return array{token: string, version: string, backup: string} */
    public function prepare(?UploadedFile $package): array
    {
        if (! $this->isAvailable() || ! $package instanceof UploadedFile || ! $package->isValid()) {
            throw new RuntimeException(__('ui.update.invalid'));
        }
        $size = $package->getSize();
        if (! is_int($size) || $size < 1 || $size > (int) config('update.max_archive_bytes')) {
            throw new RuntimeException(__('ui.update.archive_too_large'));
        }

        return $this->withLock(function () use ($package): array {
            $this->discardExpiredState();
            if (is_file($this->statePath())) {
                throw new RuntimeException(__('ui.update.locked'));
            }

            $stage = $this->workspace().DIRECTORY_SEPARATOR.'stage-'.bin2hex(random_bytes(12));
            try {
                $manifest = $this->validateAndExtract($package->getRealPath(), $stage);
                $this->assertRuntimeRequirements($stage);
                $backup = $this->storeBackup();
                $token = bin2hex(random_bytes(32));
                $this->writeState([
                    'format' => 1,
                    'token_hash' => hash('sha256', $token),
                    'phase' => 'staged',
                    'version' => $manifest['version'],
                    'commit' => $manifest['commit'],
                    'stage' => $stage,
                    'backup' => $backup,
                    'expires_at' => time() + 1800,
                ]);

                return ['token' => $token, 'version' => $manifest['version'], 'backup' => basename($backup)];
            } catch (Throwable $exception) {
                $this->removeTree($stage);
                throw $exception;
            }
        });
    }

    public function deployAndExit(string $token): never
    {
        $this->withLock(function () use ($token): void {
            $state = $this->stateFor($token, 'staged');
            $state['phase'] = 'deploying';
            $this->writeState($state);
            try {
                set_time_limit(0);
                $this->deploy((string) $state['stage']);
                $state['phase'] = 'deployed';
                $state['expires_at'] = time() + 1800;
                $this->writeState($state);
            } catch (Throwable $exception) {
                $state['phase'] = 'failed';
                $this->writeState($state);
                throw $exception;
            }
        });

        header('Location: '.route('admin.update.show'), true, 303);
        exit;
    }

    /** @return array{version: string, backup: string} */
    public function finalize(string $token): array
    {
        return $this->withLock(function () use ($token): array {
            $state = $this->stateFor($token, 'deployed');
            try {
                set_time_limit(0);
                $this->normalizeDeployedPublicPermissions((string) $state['stage']);
                Artisan::call('migrate', ['--force' => true]);
                Artisan::call('optimize:clear');
                DB::select('select 1');
                clearstatcache(true, base_path('pomobo-release.json'));
                $activeVersion = $this->versions->version();
                if ($activeVersion !== $state['version']) {
                    throw new RuntimeException(__('ui.update.health_failed'));
                }
                $result = ['version' => (string) $state['version'], 'backup' => basename((string) $state['backup'])];
                $this->removeTree((string) $state['stage']);
                @unlink($this->statePath());

                return $result;
            } catch (Throwable $exception) {
                $state['phase'] = 'failed';
                $this->writeState($state);
                report($exception);
                throw new RuntimeException(__('ui.update.failed'));
            }
        });
    }

    /** @return array{version: string, backup: string} */
    public function finalizeManualUpload(): array
    {
        if (! $this->isAvailable()) {
            throw new RuntimeException(__('ui.update.invalid'));
        }

        return $this->withLock(function (): array {
            $this->discardExpiredState();
            if (is_file($this->statePath())) {
                throw new RuntimeException(__('ui.update.locked'));
            }
            $backup = $this->storeBackup();
            $this->writeState([
                'format' => 1,
                'token_hash' => hash('sha256', random_bytes(32)),
                'phase' => 'deploying',
                'version' => $this->versions->version(),
                'commit' => '',
                'stage' => '',
                'backup' => $backup,
                'expires_at' => time() + 600,
            ]);
            try {
                Artisan::call('migrate', ['--force' => true]);
                Artisan::call('optimize:clear');
                DB::select('select 1');
                @unlink($this->statePath());

                return ['version' => $this->versions->version(), 'backup' => basename($backup)];
            } catch (Throwable $exception) {
                @unlink($this->statePath());
                report($exception);
                throw new RuntimeException(__('ui.update.failed'));
            }
        });
    }

    /** @return array{phase: string, version: string, backup: string}|null */
    public function describe(string $token): ?array
    {
        try {
            $state = $this->stateFor($token);
        } catch (RuntimeException) {
            return null;
        }

        return [
            'phase' => (string) $state['phase'],
            'version' => (string) $state['version'],
            'backup' => basename((string) $state['backup']),
        ];
    }

    public function backupPath(string $token): string
    {
        $state = $this->stateFor($token);
        $path = (string) $state['backup'];
        if (! is_file($path) || dirname($path) !== $this->workspace().DIRECTORY_SEPARATOR.'backups') {
            throw new RuntimeException(__('ui.update.backup_failed'));
        }

        return $path;
    }

    public function namedBackupPath(string $name): string
    {
        if (basename($name) !== $name || preg_match('/^pomobo-backup-[0-9-]+\.zip$/', $name) !== 1) {
            throw new RuntimeException(__('ui.update.backup_failed'));
        }
        $path = $this->workspace().DIRECTORY_SEPARATOR.'backups'.DIRECTORY_SEPARATOR.$name;
        if (! is_file($path)) {
            throw new RuntimeException(__('ui.update.backup_failed'));
        }

        return $path;
    }

    public function blocksApplication(): bool
    {
        $state = $this->readState();

        return is_array($state)
            && (int) ($state['expires_at'] ?? 0) >= time()
            && in_array($state['phase'] ?? null, ['staged', 'deploying', 'deployed', 'failed'], true);
    }

    /** @return array{version: string, commit: string} */
    private function validateAndExtract(string $archive, string $stage): array
    {
        $zip = new ZipArchive;
        if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException(__('ui.update.invalid_zip'));
        }
        try {
            if ($zip->numFiles < 1 || $zip->numFiles > (int) config('update.max_entries')) {
                throw new RuntimeException(__('ui.update.entry_limit'));
            }
            $total = 0;
            $names = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                if (! is_array($stat) || ! isset($stat['name'], $stat['size'])) {
                    throw new RuntimeException(__('ui.update.invalid_zip'));
                }
                $name = (string) $stat['name'];
                $this->assertSafeEntry($zip, $index, $name);
                if (isset($names[$name])) {
                    throw new RuntimeException(__('ui.update.duplicate_entry'));
                }
                $names[$name] = true;
                $total += (int) $stat['size'];
                if ($total > (int) config('update.max_uncompressed_bytes')) {
                    throw new RuntimeException(__('ui.update.expanded_too_large'));
                }
            }
            foreach (['pomobo-release.json', '_pomobo/pomobo-release.json', '_pomobo/artisan', 'index.php'] as $required) {
                if (! isset($names[$required])) {
                    throw new RuntimeException(__('ui.update.missing_file', ['file' => $required]));
                }
            }

            $manifest = $this->readManifest($zip, 'pomobo-release.json');
            if ($manifest !== $this->readManifest($zip, '_pomobo/pomobo-release.json')) {
                throw new RuntimeException(__('ui.update.manifest_mismatch'));
            }
            $this->validateManifest($manifest);
            $this->ensureDirectory($stage);

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                if (! is_array($stat) || ! isset($stat['name'], $stat['size'])) {
                    throw new RuntimeException(__('ui.update.invalid_zip'));
                }
                $name = (string) $stat['name'];
                $destination = $stage.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, rtrim($name, '/'));
                if (str_ends_with($name, '/')) {
                    $this->ensureDirectory($destination);

                    continue;
                }
                $this->ensureDirectory(dirname($destination));
                $source = $zip->getStream($name);
                $target = @fopen($destination, 'x+b');
                if (! is_resource($source) || ! is_resource($target)) {
                    if (is_resource($source)) {
                        fclose($source);
                    }
                    if (is_resource($target)) {
                        fclose($target);
                    }
                    throw new RuntimeException(__('ui.update.extract_failed'));
                }
                if (stream_copy_to_stream($source, $target) !== (int) $stat['size']) {
                    fclose($source);
                    fclose($target);
                    throw new RuntimeException(__('ui.update.extract_failed'));
                }
                fclose($source);
                fclose($target);
            }

            return ['version' => (string) $manifest['version'], 'commit' => (string) $manifest['commit']];
        } finally {
            $zip->close();
        }
    }

    private function assertSafeEntry(ZipArchive $zip, int $index, string $name): void
    {
        if ($name === '' || str_contains($name, "\0") || str_contains($name, '\\')
            || str_starts_with($name, '/') || preg_match('/^[A-Za-z]:/', $name)
            || preg_match('#(^|/)\.\.(/|$)#', $name) || str_contains($name, '//')) {
            throw new RuntimeException(__('ui.update.unsafe_path'));
        }
        $operations = 0;
        $attributes = 0;
        if ($zip->getExternalAttributesIndex($index, $operations, $attributes)
            && (($attributes >> 16) & 0170000) === 0120000) {
            throw new RuntimeException(__('ui.update.symlink'));
        }
    }

    /** @return array<string, mixed> */
    private function readManifest(ZipArchive $zip, string $name): array
    {
        $json = $zip->getFromName($name);
        $manifest = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($manifest)) {
            throw new RuntimeException(__('ui.update.invalid_manifest'));
        }

        return $manifest;
    }

    /** @param array<string, mixed> $manifest */
    private function validateManifest(array $manifest): void
    {
        if (($manifest['application'] ?? null) !== 'pomobo'
            || ($manifest['package_type'] ?? null) !== 'shared-root'
            || ($manifest['manifest_format'] ?? null) !== (int) config('update.manifest_format')
            || ! is_int($manifest['minimum_updater_format'] ?? null)
            || (int) $manifest['minimum_updater_format'] < 1
            || (int) $manifest['minimum_updater_format'] > (int) config('update.manifest_format')
            || ! is_string($manifest['commit'] ?? null)
            || ! preg_match('/^[0-9a-f]{40}$/', (string) $manifest['commit'])
            || ! is_string($manifest['version'] ?? null)
            || ! $this->isSemanticVersion((string) $manifest['version'])) {
            throw new RuntimeException(__('ui.update.invalid_manifest'));
        }
        $current = $this->versions->version();
        if (! $this->isSemanticVersion($current)) {
            throw new RuntimeException(__('ui.update.invalid_current_version'));
        }
        if (version_compare((string) $manifest['version'], $current, '<=')) {
            throw new RuntimeException(__('ui.update.not_newer', ['version' => $current]));
        }
    }

    private function isSemanticVersion(string $version): bool
    {
        return preg_match('/^(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)(?:-(?:0|[1-9]\d*|[A-Za-z-][0-9A-Za-z-]*)(?:\.(?:0|[1-9]\d*|[A-Za-z-][0-9A-Za-z-]*))*)?$/', $version) === 1;
    }

    private function assertRuntimeRequirements(string $stage): void
    {
        if (version_compare(PHP_VERSION, '8.5.0', '<') || ! extension_loaded('zip') || ! extension_loaded('pdo')) {
            throw new RuntimeException(__('ui.update.runtime'));
        }
        $free = @disk_free_space(base_path());
        if ($free !== false && $free < (int) config('update.minimum_free_bytes')) {
            throw new RuntimeException(__('ui.update.disk_space'));
        }
        foreach ([base_path(), public_path(), storage_path(), $stage] as $path) {
            if (! is_writable($path)) {
                throw new RuntimeException(__('ui.update.not_writable', ['path' => $path]));
            }
        }
    }

    private function storeBackup(): string
    {
        $directory = $this->workspace().DIRECTORY_SEPARATOR.'backups';
        $this->ensureDirectory($directory);
        $backup = $this->backups->create();
        $destination = $directory.DIRECTORY_SEPARATOR.$backup['name'];
        if (! @rename($backup['path'], $destination)) {
            @unlink($backup['path']);
            throw new RuntimeException(__('ui.update.backup_failed'));
        }
        @chmod($destination, 0600);

        return $destination;
    }

    private function deploy(string $stage): void
    {
        $this->copyTree($stage, public_path(), ['_pomobo'], public: true);
        $this->copyTree($stage.DIRECTORY_SEPARATOR.'_pomobo', base_path(), ['storage', '.env']);
    }

    /** @param list<string> $preserve */
    private function copyTree(string $source, string $destination, array $preserve, bool $public = false): void
    {
        foreach (scandir($source) ?: [] as $name) {
            if ($name === '.' || $name === '..' || in_array($name, $preserve, true)) {
                continue;
            }
            $from = $source.DIRECTORY_SEPARATOR.$name;
            $to = $destination.DIRECTORY_SEPARATOR.$name;
            if (is_dir($from)) {
                $this->ensureDirectory($to, $public ? 0755 : 0700);
                if ($public && ! @chmod($to, 0755)) {
                    throw new RuntimeException(__('ui.update.deploy_failed', ['file' => $name]));
                }
                $this->copyTree($from, $to, [], $public);

                continue;
            }
            $this->ensureDirectory(dirname($to));
            $temporary = $to.'.pomobo-update-'.bin2hex(random_bytes(6));
            if (! @copy($from, $temporary)
                || ($public && ! @chmod($temporary, 0644))
                || ! @rename($temporary, $to)) {
                @unlink($temporary);
                throw new RuntimeException(__('ui.update.deploy_failed', ['file' => $name]));
            }
        }
    }

    private function normalizeDeployedPublicPermissions(string $stage): void
    {
        foreach (scandir($stage) ?: [] as $name) {
            if ($name === '.' || $name === '..' || $name === '_pomobo') {
                continue;
            }
            $this->normalizeDeployedPublicEntry(
                $stage.DIRECTORY_SEPARATOR.$name,
                public_path($name),
            );
        }
    }

    private function normalizeDeployedPublicEntry(string $source, string $destination): void
    {
        if (is_dir($source)) {
            if (! is_dir($destination) || ! @chmod($destination, 0755)) {
                throw new RuntimeException(__('ui.update.deploy_failed', ['file' => basename($destination)]));
            }
            foreach (scandir($source) ?: [] as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $this->normalizeDeployedPublicEntry(
                    $source.DIRECTORY_SEPARATOR.$name,
                    $destination.DIRECTORY_SEPARATOR.$name,
                );
            }

            return;
        }
        if (! is_file($destination) || ! @chmod($destination, 0644)) {
            throw new RuntimeException(__('ui.update.deploy_failed', ['file' => basename($destination)]));
        }
    }

    /** @return array<string, mixed> */
    private function stateFor(string $token, ?string $phase = null): array
    {
        $state = $this->readState();
        if (! is_array($state)
            || ! hash_equals((string) ($state['token_hash'] ?? ''), hash('sha256', $token))
            || (int) ($state['expires_at'] ?? 0) < time()
            || ($phase !== null && ($state['phase'] ?? null) !== $phase)) {
            throw new RuntimeException(__('ui.update.invalid_state'));
        }

        return $state;
    }

    /** @return array<string, mixed>|null */
    private function readState(): ?array
    {
        if (! is_file($this->statePath())) {
            return null;
        }
        $state = json_decode((string) file_get_contents($this->statePath()), true);

        return is_array($state) ? $state : null;
    }

    /** @param array<string, mixed> $state */
    private function writeState(array $state): void
    {
        $temporary = $this->statePath().'.'.bin2hex(random_bytes(6)).'.tmp';
        $json = json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        if (file_put_contents($temporary, $json, LOCK_EX) !== strlen($json) || ! @rename($temporary, $this->statePath())) {
            @unlink($temporary);
            throw new RuntimeException(__('ui.update.state_failed'));
        }
        @chmod($this->statePath(), 0600);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withLock(callable $callback): mixed
    {
        $this->ensureDirectory($this->workspace());
        $handle = @fopen($this->workspace().DIRECTORY_SEPARATOR.'update.lock', 'c+b');
        if (! is_resource($handle) || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            throw new RuntimeException(__('ui.update.locked'));
        }
        try {
            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function discardExpiredState(): void
    {
        $state = $this->readState();
        if (is_array($state) && (int) ($state['expires_at'] ?? 0) < time()) {
            $stage = (string) ($state['stage'] ?? '');
            if (str_starts_with($stage, $this->workspace().DIRECTORY_SEPARATOR.'stage-')) {
                $this->removeTree($stage);
            }
            @unlink($this->statePath());
        }
    }

    private function workspace(): string
    {
        return (string) config('update.directory', storage_path('app/pomobo/updates'));
    }

    private function statePath(): string
    {
        return $this->workspace().DIRECTORY_SEPARATOR.'state.json';
    }

    private function ensureDirectory(string $directory, int $mode = 0700): void
    {
        if (! is_dir($directory) && ! @mkdir($directory, $mode, true) && ! is_dir($directory)) {
            throw new RuntimeException(__('ui.update.directory_failed'));
        }
    }

    private function removeTree(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }
        foreach (scandir($directory) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $directory.DIRECTORY_SEPARATOR.$name;
            is_dir($path) ? $this->removeTree($path) : @unlink($path);
        }
        @rmdir($directory);
    }
}
