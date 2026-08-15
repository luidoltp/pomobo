<?php

namespace Tests\Feature;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

class ReservedPublicAssetPathTest extends TestCase
{
    public function test_product_sources_do_not_reference_the_reserved_icons_namespace(): void
    {
        $files = [
            ...$this->sourceFiles(base_path('app')),
            ...$this->sourceFiles(base_path('resources/views')),
            ...$this->sourceFiles(base_path('routes')),
            ...$this->sourceFiles(base_path('scripts')),
            ...$this->sourceFiles(base_path('.github/workflows')),
            public_path('service-worker.js'),
        ];
        $violations = [];

        foreach (array_unique($files) as $file) {
            foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $lineNumber => $line) {
                if (str_contains($line, 'reserved-path-regression')) {
                    continue;
                }
                if (preg_match('~(?<!pomobo-assets)/icons/|[\x27"]icons/|(?:^|\s)icons/~', $line) === 1) {
                    $violations[] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file).':'.($lineNumber + 1);
                }
            }
        }

        $this->assertSame([], $violations, 'Reserved public /icons/ references: '.implode(', ', $violations));
    }

    /** @return list<string> */
    private function sourceFiles(string $root): array
    {
        if (is_file($root)) {
            return [$root];
        }

        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
        foreach ($iterator as $entry) {
            if (! $entry instanceof SplFileInfo || ! $entry->isFile()) {
                continue;
            }
            if (preg_match('~\.(?:php|blade\.php|js|mjs|sh|ya?ml)$~', $entry->getFilename()) === 1) {
                $files[] = $entry->getPathname();
            }
        }

        return $files;
    }
}
