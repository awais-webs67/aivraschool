<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Plain SQL dump written by PHP (no mysqldump needed on shared hosting), gzip-compressed.
 * Import it in phpMyAdmin to restore. Sessions and cache are left out.
 */
class DatabaseBackup
{
    protected const SKIP = ['sessions', 'cache', 'cache_locks'];

    protected const ROWS_PER_INSERT = 200;

    public const END = '-- End of AivraSol backup';

    /**
     * Writes the dump to $path (.sql.gz). On MySQL/MariaDB all tables are read from one consistent
     * snapshot, so a backup taken while schools are working is still a single moment in time.
     *
     * @return array<string, int> rows per table
     */
    public static function write(string $path): array
    {
        $db = DB::connection();
        $pdo = $db->getPdo();
        $mysql = $db->getDriverName() !== 'sqlite';
        $gz = gzopen($path, 'w6');
        $rows = [];
        if ($mysql) {
            DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            DB::statement('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        }

        try {
            self::dump($gz, $pdo, $mysql, $rows);
        } catch (\Throwable $e) {
            if ($mysql) {
                DB::statement('ROLLBACK');
            }
            gzclose($gz);
            throw $e;
        }

        return $rows;
    }

    /** @param  array<string, int>  $rows */
    protected static function dump($gz, \PDO $pdo, bool $mysql, array &$rows): void
    {

        $put = fn (string $sql) => gzwrite($gz, $sql);
        $put('-- AivraSol database backup '.now()->toDateTimeString()."\n-- Import into an empty database (phpMyAdmin → Import).\n\n");
        if ($mysql) {
            $put("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
        }

        foreach (self::tables() as $table) {
            if (in_array($table, self::SKIP, true)) {
                continue;
            }

            $q = $mysql ? "`{$table}`" : "\"{$table}\"";
            $create = $mysql
                ? (array) DB::selectOne("SHOW CREATE TABLE {$q}")
                : ['sql' => DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table])->sql];
            $put("DROP TABLE IF EXISTS {$q};\n".end($create).";\n\n");

            $buffer = [];
            $rows[$table] = 0;
            foreach (DB::table($table)->cursor() as $row) {
                $rows[$table]++;
                $values = array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $pdo->quote((string) $v)), (array) $row);
                $buffer[] = '('.implode(',', $values).')';

                if (count($buffer) === self::ROWS_PER_INSERT) {
                    $put("INSERT INTO {$q} VALUES\n".implode(",\n", $buffer).";\n");
                    $buffer = [];
                }
            }
            if ($buffer) {
                $put("INSERT INTO {$q} VALUES\n".implode(",\n", $buffer).";\n");
            }
            $put("\n");
        }

        if ($mysql) {
            $put("SET FOREIGN_KEY_CHECKS=1;\n");
            DB::statement('COMMIT');
        }
        $put(self::END."\n");
        gzclose($gz);
    }

    /** Reads the whole file back: it must unzip cleanly and end with the end line. */
    public static function verify(string $path): bool
    {
        $gz = @gzopen($path, 'rb');
        if (! $gz) {
            return false;
        }
        $tail = '';
        while (! gzeof($gz)) {
            $piece = gzread($gz, 1 << 20);
            if ($piece === false) {
                gzclose($gz);

                return false;
            }
            $tail = substr($tail.$piece, -200);
        }
        gzclose($gz);

        return str_contains($tail, self::END);
    }

    /** @return list<string> */
    protected static function tables(): array
    {
        return collect(DB::connection()->getSchemaBuilder()->getTables())
            ->pluck('name')
            ->reject(fn ($name) => str_starts_with($name, 'sqlite_'))
            ->values()->all();
    }
}
