<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('nightly_report_settings',function(Blueprint $t){
            $t->unsignedBigInteger('school_id')->primary();
            $t->boolean('ad_enabled')->default(false);
            $t->string('ad_time',5)->default('06:00');
            $t->boolean('mail_enabled')->default(false);
            $t->string('mail_time',5)->default('08:30');
            $t->text('recipients')->nullable();
            $t->boolean('mail_each_sync')->default(false);
            $t->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('nightly_report_settings'); }
};