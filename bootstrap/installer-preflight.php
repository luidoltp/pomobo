<?php

declare(strict_types=1);

/**
 * @return Closure(string, bool, string=): array{checks: list<array{id: string, label: string, status: string, message: string}>, has_errors: bool, translations: array<string, string>}
 */
return static function (string $basePath, bool $https, string $locale = 'de'): array {
    $locale = in_array($locale, ['de', 'en'], true) ? $locale : 'de';
    $languagePath = $basePath.'/lang/'.$locale.'/preflight.php';
    if (! is_file($languagePath)) {
        $languagePath = $basePath.'/lang/en/preflight.php';
    }

    /** @var array<string, string> $translations */
    $translations = require $languagePath;
    $translate = static function (string $key, array $replace = []) use ($translations): string {
        $value = $translations[$key] ?? $key;

        foreach ($replace as $name => $replacement) {
            $value = str_replace(':'.$name, (string) $replacement, $value);
        }

        return $value;
    };
    $checks = [];

    $add = static function (string $id, string $label, bool $ok, string $failure, ?string $success = null) use (&$checks, $translate): void {
        $checks[] = [
            'id' => $id,
            'label' => $label,
            'status' => $ok ? 'ok' : 'error',
            'message' => $ok ? ($success ?? $translate('available')) : $failure,
        ];
    };

    $add('php', 'PHP >= 8.5', version_compare(PHP_VERSION, '8.5.0', '>='), $translate('php_required'), PHP_VERSION);

    $extensions = [
        'bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'iconv',
        'intl', 'json', 'libxml', 'mbstring', 'openssl', 'pcre', 'PDO',
        'pdo_sqlite', 'session', 'tokenizer', 'xml', 'zip',
    ];

    foreach ($extensions as $extension) {
        $add(
            'ext-'.$extension,
            $translate('extension', ['extension' => $extension]),
            extension_loaded($extension),
            $translate('extension_missing', ['extension' => $extension]),
        );
    }

    $checks[] = [
        'id' => 'ext-pdo_mysql',
        'label' => $translate('mysql_extension'),
        'status' => extension_loaded('pdo_mysql') ? 'ok' : 'warning',
        'message' => extension_loaded('pdo_mysql')
            ? $translate('available')
            : $translate('mysql_missing'),
    ];

    $directories = [
        'storage' => $basePath.'/storage',
        'storage-app' => $basePath.'/storage/app',
        'storage-framework' => $basePath.'/storage/framework',
        'storage-cache' => $basePath.'/storage/framework/cache',
        'storage-sessions' => $basePath.'/storage/framework/sessions',
        'storage-views' => $basePath.'/storage/framework/views',
        'storage-logs' => $basePath.'/storage/logs',
        'bootstrap-cache' => $basePath.'/bootstrap/cache',
    ];

    foreach ($directories as $id => $directory) {
        $relative = str_replace($basePath.'/', '', $directory);
        $exists = is_dir($directory);
        $writable = $exists && is_writable($directory);
        $add(
            $id,
            $translate('writable', ['path' => $relative]),
            $writable,
            $translate($exists ? 'directory_not_writable' : 'directory_missing'),
            $translate('writable_ok'),
        );
    }

    $sqliteDirectory = $basePath.'/storage/app/pomobo';
    $sqliteReady = is_dir($sqliteDirectory)
        ? is_writable($sqliteDirectory)
        : is_writable(dirname($sqliteDirectory));

    $add(
        'sqlite-directory',
        $translate('sqlite_directory'),
        $sqliteReady,
        $translate('sqlite_directory_failure'),
        str_replace($basePath.'/', '', $sqliteDirectory),
    );

    $checks[] = [
        'id' => 'https',
        'label' => $translate('https'),
        'status' => $https ? 'ok' : 'warning',
        'message' => $translate($https ? 'https_ok' : 'https_warning'),
    ];

    return [
        'checks' => $checks,
        'has_errors' => in_array('error', array_column($checks, 'status'), true),
        'translations' => $translations,
    ];
};
