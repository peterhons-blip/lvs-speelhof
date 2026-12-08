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
        LegacyDatabaseSchema::assertExistingColumns('users', ['id', 'name', 'email', 'email_verified_at', 'password', 'remember_token', 'created_at', 'updated_at']);
        LegacyDatabaseSchema::assertExistingColumns('password_reset_tokens', ['email', 'token', 'created_at']);
        LegacyDatabaseSchema::assertExistingColumns('sessions', ['id', 'user_id', 'ip_address', 'user_agent', 'payload', 'last_activity']);

        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table) {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }

        if (!Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table) {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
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
