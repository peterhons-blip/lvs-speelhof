<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('school_staff_sync_sources')) Schema::create('school_staff_sync_sources',function(Blueprint $t){
            $t->unsignedBigInteger('school_id')->primary();
            $t->text('active_groups')->nullable();
            $t->text('pending_groups')->nullable();
            $t->string('preview_hash',64)->nullable();
            $t->text('preview_result')->nullable();
            $t->timestamps();
        });
    }
    public function down(): void
    {
        throw new \RuntimeException('Personeelsbronnen niet automatisch wissen.');
    }
};
