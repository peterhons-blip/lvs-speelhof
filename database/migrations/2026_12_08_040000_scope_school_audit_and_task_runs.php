<?php

use App\Support\LegacyDatabaseSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['portal_sent_items','scheduled_task_runs','birthday_18_privacy_audit'] as $table) {
            if (!Schema::hasTable($table)) throw new \RuntimeException('Ontbrekende audittabel '.$table);
        }
        foreach (['portal_sent_items','scheduled_task_runs','birthday_18_privacy_audit'] as $table) {
            // Unclassified historical logs remain NULL. No guessed backfill.
            if (!LegacyDatabaseSchema::hasColumn($table,'school_id')) {
                Schema::table($table,fn(Blueprint $t)=>$t->unsignedBigInteger('school_id')->nullable()->index('tenant_'.$table));
            }
        }
    }

    public function down(): void
    {
        throw new \RuntimeException('Auditgegevens niet samenvoegen. Herstel een gecontroleerde back-up.');
    }
};
