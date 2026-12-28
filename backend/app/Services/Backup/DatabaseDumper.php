<?php

declare(strict_types=1);

namespace App\Services\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;

/**
 * Writes a complete, restorable SQL dump of the MySQL database to a stream:
 * DROP + CREATE for every table, then its rows as batched INSERTs.
 *
 * Done in PHP rather than with mysqldump so the image needs no MySQL client
 * (and no client/server auth-plugin mismatch). Fine for this database's
 * size; rows are streamed, so memory stays flat as it grows.
 */
class DatabaseDumper
{
    private const ROWS_PER_INSERT = 200;

    private const BINARY_TYPES = ['binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'bit'];

    public function __construct(private ?Connection $db = null)
    {
        $this->db ??= DB::connection();
    }

    /**
     * @param  resource  $out  writable stream
     * @return array{tables: int, rows: int}
     */
    public function dump($out): array
    {
        $database = $this->db->getDatabaseName();
        $tables = collect($this->db->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))
            ->map(fn ($row) => array_values((array) $row)[0])
            ->sort()
            ->values();

        fwrite($out, "-- OrderRest database backup\n-- Database: {$database}\n-- Created: ".now()->toIso8601String()."\n\n");
        fwrite($out, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n\n");

        // TIMESTAMP values are read in the session's time zone: write them in
        // UTC and say so, or a restore on a server elsewhere shifts them.
        $timeZone = $this->db->scalar('SELECT @@session.time_zone');
        $this->db->statement("SET time_zone = '+00:00'");
        fwrite($out, "SET time_zone = '+00:00';\n\n");

        $rows = 0;
        try {
            foreach ($tables as $table) {
                $rows += $this->dumpTable($out, $database, $table);
            }
        } finally {
            $this->db->statement('SET time_zone = ?', [$timeZone]);
        }

        fwrite($out, "SET UNIQUE_CHECKS = 1;\nSET FOREIGN_KEY_CHECKS = 1;\n-- End of backup\n");

        return ['tables' => $tables->count(), 'rows' => $rows];
    }

    /**
     * @param  resource  $out
     */
    private function dumpTable($out, string $database, string $table): int
    {
        $quoted = $this->ident($table);
        $create = array_values((array) $this->db->selectOne("SHOW CREATE TABLE {$quoted}"))[1];

        fwrite($out, "-- Table {$table}\nDROP TABLE IF EXISTS {$quoted};\n{$create};\n\n");

        // Generated columns are recomputed by MySQL and can't be inserted.
        $columns = collect($this->db->select(
            'SELECT COLUMN_NAME AS name, DATA_TYPE AS type, EXTRA AS extra FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$database, $table],
        ))->reject(fn ($c) => str_contains(strtoupper((string) $c->extra), 'GENERATED'))->values();

        $names = $columns->pluck('name')->all();
        $binary = $columns->filter(fn ($c) => in_array(strtolower($c->type), self::BINARY_TYPES, true))->pluck('name')->flip();
        $columnList = implode(', ', array_map(fn ($n) => $this->ident($n), $names));
        $select = 'SELECT '.$columnList." FROM {$quoted}";

        $count = 0;
        $batch = [];
        foreach ($this->db->cursor($select) as $row) {
            $values = [];
            foreach ($names as $name) {
                $values[] = $this->literal($row->{$name}, isset($binary[$name]));
            }
            $batch[] = '('.implode(', ', $values).')';
            $count++;

            if (count($batch) === self::ROWS_PER_INSERT) {
                fwrite($out, "INSERT INTO {$quoted} ({$columnList}) VALUES\n".implode(",\n", $batch).";\n");
                $batch = [];
            }
        }
        if ($batch) {
            fwrite($out, "INSERT INTO {$quoted} ({$columnList}) VALUES\n".implode(",\n", $batch).";\n");
        }
        fwrite($out, "\n");

        return $count;
    }

    private function literal(mixed $value, bool $binary): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if ($binary) {
            return $value === '' ? "''" : '0x'.bin2hex((string) $value);
        }

        return $this->db->getPdo()->quote((string) $value);
    }

    private function ident(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }
}
