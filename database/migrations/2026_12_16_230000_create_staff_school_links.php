<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('staff_school_links',function(Blueprint $table){
            $table->id();
            $table->uuid('person_uuid');
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('user_id')->unique();
            $table->char('fingerprint',64);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('created_at');
            $table->unique(['person_uuid','school_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_school_links');
    }
};
