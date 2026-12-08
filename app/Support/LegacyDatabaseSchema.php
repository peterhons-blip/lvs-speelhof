<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Column checks compatible with the legacy MariaDB version used by LVS.
 * Laravel 12 Schema::hasColumn() queries information_schema.generation_expression,
 * which is unavailable on this server.
 */
final class LegacyDatabaseSchema
{
    /** Existing tables are preserved; an incompatible table is not silently baselined. */
    public static function assertExistingColumns(string $table, array $required): void
    {
        if (!Schema::hasTable($table)) return;

        $missing = array_values(array_filter($required, fn ($column) => !self::hasColumn($table, $column)));
        if ($missing) {
            throw new \RuntimeException('Bestaande tabel '.$table.' mist vereiste kolommen: '.implode(', ', $missing).'. Geen automatische aanpassing.');
        }
    }

    public static function hasColumn(string $table, string $column): bool
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return DB::connection()->getSchemaBuilder()->hasColumn($table, $column);
        }
        return DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('COLUMN_NAME', $column)
            ->exists();
    }
}
