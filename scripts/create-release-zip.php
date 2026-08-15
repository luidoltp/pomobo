<?php

declare(strict_types=1);

if ($argc !== 4) {
    fwrite(STDERR, "Usage: php create-release-zip.php SOURCE OUTPUT EPOCH\n");
    exit(2);
}

$source = realpath($argv[1]);
$output = $argv[2];
$epoch = filter_var($argv[3], FILTER_VALIDATE_INT);

if ($source === false || ! is_dir($source) || $epoch === false || $epoch < 315532800) {
    fwrite(STDERR, "Invalid release source or timestamp.\n");
    exit(2);
}

$zip = new ZipArchive;

if ($zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Release archive could not be created.\n");
    exit(1);
}

$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST,
);

$entries = [];

foreach ($iterator as $item) {
    if ($item->isLink()) {
        $zip->close();
        @unlink($output);
        fwrite(STDERR, "Release trees must not contain symbolic links.\n");
        exit(1);
    }

    $path = $item->getPathname();
    $relative = str_replace('\\', '/', substr($path, strlen($source) + 1));
    $entries[$relative] = $item->isDir();
}

ksort($entries, SORT_STRING);

foreach ($entries as $relative => $directory) {
    $path = $source.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    $entryName = $directory ? $relative.'/' : $relative;

    if ($directory) {
        if (! $zip->addEmptyDir($entryName)) {
            $zip->close();
            @unlink($output);
            fwrite(STDERR, "Could not add release directory.\n");
            exit(1);
        }

        $mode = 0755;
    } else {
        if (! $zip->addFile($path, $relative)) {
            $zip->close();
            @unlink($output);
            fwrite(STDERR, "Could not add release file.\n");
            exit(1);
        }

        $mode = is_executable($path) ? 0755 : 0644;
        $zip->setCompressionName($entryName, ZipArchive::CM_DEFLATE, 9);
    }

    if (
        ! $zip->setMtimeName($entryName, $epoch)
        || ! $zip->setExternalAttributesName($entryName, ZipArchive::OPSYS_UNIX, ($mode | ($directory ? 0040000 : 0100000)) << 16)
    ) {
        $zip->close();
        @unlink($output);
        fwrite(STDERR, "Could not normalize release metadata.\n");
        exit(1);
    }
}

if (! $zip->close()) {
    @unlink($output);
    fwrite(STDERR, "Release archive could not be finalized.\n");
    exit(1);
}
