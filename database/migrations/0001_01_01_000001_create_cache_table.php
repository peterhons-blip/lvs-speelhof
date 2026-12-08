<?php

use App\Support\LegacyDatabaseSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Validate existing legacy tables before creating any missing tables.
        LegacyDatabaseSchema::assertExistingColumns('cache', ['key', 'value', 'expiration']);
        LegacyDatabaseSchema::assertExistingColumns('cache_locks', ['key', 'owner', 'expiration']);

        if (!Schema::hasTable('cache')) {
            Schema::create('cache', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->mediumText('value');
                $table->integer('expiration');
            });
        }

        if (!Schema::hasTable('cache_locks')) {
            Schema::create('cache_locks', function (Blueprint $table) {
                $table->string('key')->primary();
                $table->string('owner');
                $table->integer('expiration');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Existing tables may have been adopted rather than created by this migration.
        throw new \RuntimeException('Basistabellen niet automatisch verwijderen. Gebruik een gecontroleerde back-up voor herstel.');
    }
};
