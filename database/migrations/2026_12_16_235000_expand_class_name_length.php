<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('klassen')) return;
        // SQLite does not enforce VARCHAR lengths. Avoid rebuilding its legacy table.
        if (DB::connection()->getDriverName()==='sqlite') return;

        // The legacy MariaDB server cannot use Laravel's column introspection.
        $column=DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA',DB::getDatabaseName())
            ->where('TABLE_NAME','klassen')
            ->where('COLUMN_NAME','klasnaam')
            ->first(['DATA_TYPE','CHARACTER_MAXIMUM_LENGTH','IS_NULLABLE']);
        if (!$column || $column->DATA_TYPE!=='varchar' || $column->IS_NULLABLE!=='NO') {
            throw new \RuntimeException('Onverwachte structuur voor klassen.klasnaam; controleer de databank.');
        }
        if ((int)$column->CHARACTER_MAXIMUM_LENGTH>=255) return;

        // Widen only; existing IDs, rows, school-scoped indexes and table charset are retained.
        DB::statement('ALTER TABLE klassen MODIFY COLUMN klasnaam VARCHAR(255) NOT NULL');
    }

    public function down(): void
    {
        // Intentionally do not shrink: longer names may already be in use.
    }
};
