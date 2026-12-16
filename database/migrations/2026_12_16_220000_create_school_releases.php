<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('school_releases', function(Blueprint $table) {
            $table->unsignedBigInteger('school_id')->primary();
            $table->string('mode',20);
            $table->string('smartschool_host',253)->unique();
            $table->boolean('sync_enabled')->default(false);
            $table->boolean('jobs_enabled')->default(false);
            $table->boolean('messages_enabled')->default(false);
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('school_releases')->exists()) throw new \RuntimeException('Sluit de extra campussen eerst.');
        Schema::dropIfExists('school_releases');
    }
};
