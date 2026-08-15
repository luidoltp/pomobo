<?php

namespace App\Services;

class ReleaseVersion
{
    /** @return array<string, mixed>|null */
    public function manifest(): ?array
    {
        $path = (string) config('pomobo.release_manifest_path', base_path('pomobo-release.json'));
        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (
            ! is_array($decoded)
            || ($decoded['application'] ?? null) !== 'pomobo'
            || ! is_string($decoded['version'] ?? null)
            || ! is_string($decoded['package_type'] ?? null)
        ) {
            return null;
        }

        return $decoded;
    }

    public function version(): string
    {
        $manifest = $this->manifest();
        if ($manifest !== null) {
            return $this->normalize((string) $manifest['version']);
        }

        $versionPath = base_path('VERSION');
        if (is_file($versionPath)) {
            $version = trim((string) file_get_contents($versionPath));
            if ($version !== '' && $version !== 'ci') {
                return $this->normalize($version);
            }
        }

        return 'dev-'.$this->developmentCommit();
    }

    private function normalize(string $version): string
    {
        return str_starts_with($version, 'v') ? substr($version, 1) : $version;
    }

    private function developmentCommit(): string
    {
        $gitPath = base_path('.git');
        $headPath = $gitPath.DIRECTORY_SEPARATOR.'HEAD';
        if (! is_file($headPath)) {
            return 'unknown';
        }

        $head = trim((string) file_get_contents($headPath));
        if (preg_match('/^[0-9a-f]{40}$/', $head) === 1) {
            return substr($head, 0, 7);
        }

        if (! str_starts_with($head, 'ref: ')) {
            return 'unknown';
        }

        $reference = substr($head, 5);
        if (str_contains($reference, '..') || str_starts_with($reference, '/')) {
            return 'unknown';
        }
        $referencePath = $gitPath.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $reference);
        $commit = is_file($referencePath) ? trim((string) file_get_contents($referencePath)) : '';

        return preg_match('/^[0-9a-f]{40}$/', $commit) === 1 ? substr($commit, 0, 7) : 'unknown';
    }
}
