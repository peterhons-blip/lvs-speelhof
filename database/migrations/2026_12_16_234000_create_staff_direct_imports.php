<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('staff_direct_imports',function(Blueprint $table){
            $table->unsignedBigInteger('user_id')->primary();
            $table->unsignedBigInteger('school_id')->index();
            $table->string('username',50);
            $table->string('host',253);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamps();
            $table->unique(['school_id','username']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_direct_imports');
    }
};
