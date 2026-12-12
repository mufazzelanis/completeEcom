<?php

namespace App\Services\Backup;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Writes the whole MySQL database to a gzipped .sql file in plain PHP — shared hosting often has no
 * mysqldump binary or blocks exec(). The file restores with phpMyAdmin → Import or
 * `gunzip < file.sql.gz | mysql dbname`.
 *
 * Rows are streamed (unbuffered query) and written in batches, so a large table never sits in memory.
 */
class DatabaseDumper
{
    /** Throwaway data: the structure is kept (so a restore boots), the rows are not. */
    public const STRUCTURE_ONLY = ['cache', 'cache_locks', 'sessions', 'jobs', 'live_visitors'];

    private const BATCH = 200;

    /** @return int number of tables written */
    public static function dump(string $path): int
    {
        $pdo = DB::connection()->getPdo();
        $gz = gzopen($path, 'wb6');
        if ($gz === false) {
            throw new RuntimeException("Cannot write the backup file ({$path}).");
        }

        try {
            gzwrite($gz, "-- " . setting('site_name', config('app.name')) . " database backup\n"
                . '-- Created ' . now('Asia/Dhaka')->format('Y-m-d H:i') . " (Asia/Dhaka)\n"
                . '-- Database: ' . DB::getDatabaseName() . "\n\n"
                . "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\nSET time_zone = '+00:00';\n\n");

            $tables = array_map(fn ($row) => array_values((array) $row)[0], DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));
            foreach ($tables as $table) {
                self::table($pdo, $gz, $table);
            }

            gzwrite($gz, "SET FOREIGN_KEY_CHECKS = 1;\n");
        } finally {
            gzclose($gz);
        }

        return count($tables);
    }

    private static function table(PDO $pdo, $gz, string $table): void
    {
        $q = '`' . str_replace('`', '``', $table) . '`';
        $create = array_values((array) DB::selectOne("SHOW CREATE TABLE {$q}"))[1];
        gzwrite($gz, "-- ----------------------------\n-- {$table}\n-- ----------------------------\nDROP TABLE IF EXISTS {$q};\n{$create};\n\n");

        if (in_array($table, self::STRUCTURE_ONLY, true)) {
            return;
        }

        // generated columns can't be inserted into — list the real ones explicitly
        $columns = collect(DB::select("SHOW COLUMNS FROM {$q}"))
            ->reject(fn ($c) => str_contains(strtoupper((string) $c->Extra), 'GENERATED'))
            ->pluck('Field')->all();
        $colSql = implode(', ', array_map(fn ($c) => '`' . str_replace('`', '``', $c) . '`', $columns));

        $buffered = $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        try {
            $stmt = $pdo->query("SELECT {$colSql} FROM {$q}");
            $batch = [];
            while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
                $batch[] = '(' . implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)) . ')';
                if (count($batch) >= self::BATCH) {
                    gzwrite($gz, "INSERT INTO {$q} ({$colSql}) VALUES\n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            if ($batch) {
                gzwrite($gz, "INSERT INTO {$q} ({$colSql}) VALUES\n" . implode(",\n", $batch) . ";\n");
            }
            $stmt->closeCursor();
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
        }
        gzwrite($gz, "\n");
    }
}
