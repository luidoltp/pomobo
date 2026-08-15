<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class InstallerPreflightTest extends TestCase
{
    public function test_non_writable_storage_is_a_mandatory_error(): void
    {
        $root = sys_get_temp_dir().'/pomobo-preflight-'.bin2hex(random_bytes(8));
        $directories = [
            '/storage/app',
            '/storage/framework/cache',
            '/storage/framework/sessions',
            '/storage/framework/views',
            '/storage/logs',
            '/bootstrap/cache',
        ];

        foreach ($directories as $directory) {
            mkdir($root.$directory, 0700, true);
        }

        mkdir($root.'/lang/de', 0700, true);
        copy(dirname(__DIR__, 2).'/lang/de/preflight.php', $root.'/lang/de/preflight.php');

        chmod($root.'/storage', 0500);

        try {
            $inspect = require dirname(__DIR__, 2).'/bootstrap/installer-preflight.php';
            $result = $inspect($root, true);
            $storage = array_values(array_filter(
                $result['checks'],
                fn (array $check): bool => $check['id'] === 'storage',
            ));

            $this->assertTrue($result['has_errors']);
            $this->assertCount(1, $storage);
            $this->assertSame('error', $storage[0]['status']);
        } finally {
            chmod($root.'/storage', 0700);
            $this->removeDirectory($root);
        }
    }

    private function removeDirectory(string $directory): void
    {
        $items = is_dir($directory) ? scandir($directory) : false;

        if (! is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory.DIRECTORY_SEPARATOR.$item;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }

        rmdir($directory);
    }
}
