<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('school_sync_settings')) Schema::create('school_sync_settings',function(Blueprint $t){
            $t->unsignedBigInteger('school_id')->primary();
            $t->string('teacher_group',200);
            $t->string('administration_group',200);
            $t->unsignedInteger('min_teachers');
            $t->unsignedInteger('min_administration');
            $t->unsignedInteger('min_total');
            $t->text('student_class_codes');
            $t->string('student_email_domain',253)->nullable();
            $t->text('service_accounts');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        throw new \RuntimeException('Schoolconfiguratie niet automatisch wissen.');
    }
};
