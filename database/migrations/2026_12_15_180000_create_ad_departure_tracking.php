<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('nightly_report_settings',function(Blueprint $t){
            $t->boolean('ad_departure_disable')->default(false);
            $t->unsignedSmallInteger('ad_departure_days')->default(7);
        });
        Schema::create('ad_departure_tracking',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('school_id');$t->unsignedBigInteger('student_id');
            $t->string('domain',253);$t->string('object_guid',36);$t->string('username',100);
            $t->date('first_seen');$t->date('last_seen');$t->unsignedInteger('observations')->default(1);
            $t->string('status',32)->default('pending');$t->timestamps();
            $t->unique(['school_id','student_id']);$t->index(['school_id','status']);
        });
    }
    public function down(): void {
        Schema::dropIfExists('ad_departure_tracking');
        Schema::table('nightly_report_settings',fn(Blueprint $t)=>$t->dropColumn(['ad_departure_disable','ad_departure_days']));
    }
};
