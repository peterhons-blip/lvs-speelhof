<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('student_access_letters', function (Blueprint $table) {
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('student_id');
            $table->string('status', 24)->default('review');
            $table->string('scope', 16)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedTinyInteger('confirmed_slots')->default(0);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->primary(['school_id', 'student_id']);
            $table->index(['school_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_access_letters');
    }
};
