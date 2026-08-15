<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use Throwable;
use ZipArchive;

class DatabaseBackupService
{
    /** @return array{path: string, name: string} */
    public function create(): array
    {
        $stamp = now(config('pomobo.timezone'))->format('Y-m-d-His');
        $name = 'pomobo-backup-'.$stamp.'.zip';
        $workspace = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pomobo-backup-'.bin2hex(random_bytes(8));
        $zipPath = tempnam(sys_get_temp_dir(), 'pomobo-backup-');

        if ($zipPath === false || ! mkdir($workspace, 0700, true)) {
            throw new RuntimeException(__('errors.backup_directory'));
        }

        try {
            $driver = DB::connection()->getDriverName();
            $payloadName = $driver === 'sqlite' ? 'pomobo.sqlite' : 'pomobo.sql';
            $payloadPath = $workspace.DIRECTORY_SEPARATOR.$payloadName;

            if ($driver === 'sqlite') {
                $this->snapshotSqlite($payloadPath);
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                $this->exportMariaDb($payloadPath);
            } else {
                throw new RuntimeException(__('errors.backup_driver'));
            }

            $manifest = [
                'pomobo_version' => config('pomobo.version', 'development'),
                'created_at' => now()->toISOString(),
                'database_type' => $driver,
                'migrations' => DB::table('migrations')->orderBy('id')->pluck('migration')->all(),
                'application_name' => config('pomobo.application_name', 'Pomobo'),
            ];
            file_put_contents(
                $workspace.DIRECTORY_SEPARATOR.'manifest.json',
                json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            );

            $zip = new ZipArchive;
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException(__('errors.backup_zip_create'));
            }
            $zip->addFile($payloadPath, $payloadName);
            $zip->addFile($workspace.DIRECTORY_SEPARATOR.'manifest.json', 'manifest.json');
            if (! $zip->close()) {
                throw new RuntimeException(__('errors.backup_zip_close'));
            }

            return ['path' => $zipPath, 'name' => $name];
        } catch (Throwable $exception) {
            @unlink($zipPath);
            throw $exception;
        } finally {
            $this->removeWorkspace($workspace);
        }
    }

    private function snapshotSqlite(string $destination): void
    {
        $pdo = DB::connection()->getPdo();
        $quoted = $pdo->quote($destination);
        if ($quoted === false || $pdo->exec('VACUUM INTO '.$quoted) === false) {
            throw new RuntimeException(__('errors.sqlite_snapshot'));
        }
    }

    private function exportMariaDb(string $destination): void
    {
        $pdo = DB::connection()->getPdo();
        $output = fopen($destination, 'x+b');
        if (! is_resource($output)) {
            throw new RuntimeException(__('errors.sql_export_create'));
        }

        try {
            fwrite($output, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
            $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'");
            if ($tables === false) {
                throw new RuntimeException(__('errors.database_tables'));
            }

            while (($row = $tables->fetch(PDO::FETCH_NUM)) !== false) {
                $table = (string) $row[0];
                $identifier = '`'.str_replace('`', '``', $table).'`';
                $createStatement = $pdo->query('SHOW CREATE TABLE '.$identifier);
                if ($createStatement === false) {
                    throw new RuntimeException(__('errors.database_schema_export'));
                }
                $create = $createStatement->fetch(PDO::FETCH_NUM);
                if (! is_array($create) || ! isset($create[1])) {
                    throw new RuntimeException(__('errors.database_schema_export'));
                }
                fwrite($output, 'DROP TABLE IF EXISTS '.$identifier.";\n".$create[1].";\n");
                $rows = $pdo->query('SELECT * FROM '.$identifier);
                if ($rows === false) {
                    throw new RuntimeException(__('errors.database_data_export'));
                }
                while (($data = $rows->fetch(PDO::FETCH_ASSOC)) !== false) {
                    $columns = array_map(fn (int|string $column): string => '`'.str_replace('`', '``', (string) $column).'`', array_keys($data));
                    $values = array_map(fn (mixed $value): string => $value === null ? 'NULL' : $pdo->quote((string) $value), array_values($data));
                    fwrite($output, 'INSERT INTO '.$identifier.' ('.implode(', ', $columns).') VALUES ('.implode(', ', $values).');'."\n");
                }
                fwrite($output, "\n");
            }
            fwrite($output, "SET FOREIGN_KEY_CHECKS=1;\n");
        } finally {
            fclose($output);
        }
    }

    private function removeWorkspace(string $workspace): void
    {
        if (! is_dir($workspace)) {
            return;
        }
        foreach (scandir($workspace) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                @unlink($workspace.DIRECTORY_SEPARATOR.$item);
            }
        }
        @rmdir($workspace);
    }
}
