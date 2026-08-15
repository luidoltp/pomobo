<?php

declare(strict_types=1);

/**
 * Load the web-installer configuration before Laravel reads its configuration.
 *
 * @return Closure(string): void
 */
return static function (string $basePath): void {
    if (is_file($basePath.'/.env')) {
        return;
    }

    $configuredDirectory = getenv('POMOBO_INSTALLATION_CONFIG_DIR');
    $directory = is_string($configuredDirectory) && $configuredDirectory !== ''
        ? $configuredDirectory
        : $basePath.'/storage/app/pomobo';

    $completedPath = $directory.'/installed.php';
    $bootstrapPath = $directory.'/installation.php';
    $activePath = is_file($completedPath) ? $completedPath : $bootstrapPath;

    $webRequest = PHP_SAPI !== 'cli' || isset($_SERVER['REQUEST_METHOD']);

    if (! is_file($activePath) && $webRequest) {
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            return;
        }

        $lock = @fopen($directory.'/bootstrap.lock', 'c+b');

        if (is_resource($lock) && flock($lock, LOCK_EX)) {
            clearstatcache(true, $completedPath);
            clearstatcache(true, $bootstrapPath);
            $activePath = is_file($completedPath) ? $completedPath : $bootstrapPath;

            if (! is_file($activePath)) {
                $configuration = [
                    'installed' => false,
                    'app_name' => 'Pomobo',
                    'app_key' => 'base64:'.base64_encode(random_bytes(32)),
                    'app_url' => 'http://localhost',
                    'locale' => 'de',
                    'timezone' => 'Europe/Vienna',
                    'currency' => 'EUR',
                    'database' => [
                        'driver' => 'sqlite',
                        'database' => $directory.'/pomobo.sqlite',
                    ],
                    'secure_cookies' => false,
                ];

                $temporaryPath = $directory.'/.installation.'.bin2hex(random_bytes(8)).'.tmp';
                $contents = "<?php\n\ndeclare(strict_types=1);\n\nreturn ".var_export($configuration, true).";\n";
                $handle = @fopen($temporaryPath, 'x+b');

                if (is_resource($handle)) {
                    @chmod($temporaryPath, 0600);
                    $written = fwrite($handle, $contents);
                    fflush($handle);
                    if (function_exists('fsync')) {
                        fsync($handle);
                    }
                    fclose($handle);

                    if ($written === strlen($contents) && @rename($temporaryPath, $bootstrapPath)) {
                        $activePath = $bootstrapPath;
                    } else {
                        @unlink($temporaryPath);
                    }
                }
            }

            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    if (! is_file($activePath)) {
        return;
    }

    $configuration = require $activePath;

    if (
        ! is_array($configuration)
        || ! isset($configuration['app_key'])
        || ! is_string($configuration['app_key'])
        || ! preg_match('/^base64:[A-Za-z0-9+\\/]{43}=$/', $configuration['app_key'])
    ) {
        return;
    }

    $database = is_array($configuration['database'] ?? null) ? $configuration['database'] : [];
    $environment = [
        'APP_NAME' => (string) ($configuration['app_name'] ?? 'Pomobo'),
        'APP_ENV' => 'production',
        'APP_KEY' => $configuration['app_key'],
        'APP_DEBUG' => 'false',
        'APP_URL' => (string) ($configuration['app_url'] ?? 'http://localhost'),
        'APP_LOCALE' => (string) ($configuration['locale'] ?? 'de'),
        'APP_FALLBACK_LOCALE' => 'de',
        'APP_TIMEZONE' => (string) ($configuration['timezone'] ?? 'Europe/Vienna'),
        'POMOBO_DEFAULT_CURRENCY' => (string) ($configuration['currency'] ?? 'EUR'),
        'POMOBO_INSTALLED' => ($configuration['installed'] ?? false) === true ? 'true' : 'false',
        'CACHE_STORE' => 'file',
        'SESSION_DRIVER' => 'file',
        'SESSION_COOKIE' => 'pomobo-session',
        'SESSION_SECURE_COOKIE' => ($configuration['secure_cookies'] ?? false) === true ? 'true' : 'false',
        'SESSION_HTTP_ONLY' => 'true',
        'SESSION_SAME_SITE' => 'lax',
        'DB_CONNECTION' => (string) ($database['driver'] ?? 'sqlite'),
        'DB_DATABASE' => (string) ($database['database'] ?? $directory.'/pomobo.sqlite'),
        'DB_FOREIGN_KEYS' => 'true',
        'DB_BUSY_TIMEOUT' => '5000',
        'DB_JOURNAL_MODE' => 'WAL',
        'DB_SYNCHRONOUS' => 'NORMAL',
    ];

    foreach (['host' => 'DB_HOST', 'port' => 'DB_PORT', 'username' => 'DB_USERNAME', 'password' => 'DB_PASSWORD'] as $key => $name) {
        if (array_key_exists($key, $database)) {
            $environment[$name] = (string) $database[$key];
        }
    }

    foreach ($environment as $name => $value) {
        putenv($name.'='.$value);
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }
};
