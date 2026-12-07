<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('school_task_settings')) Schema::create('school_task_settings',function(Blueprint $table){
            $table->unsignedBigInteger('school_id');
            $table->string('task_key',64);
            $table->boolean('enabled')->default(false);
            $table->string('run_at',5)->nullable();
            $table->timestamps();
            $table->primary(['school_id','task_key']);
        });
    }
    public function down(): void { throw new RuntimeException('Schooltaakinstellingen mogen niet automatisch verwijderd worden.'); }
};
