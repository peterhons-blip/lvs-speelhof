<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('nightly_report_settings',function(Blueprint $t){
            $t->boolean('ad_apply')->default(false);
            $t->unsignedSmallInteger('ad_limit')->default(25);
            $t->boolean('ad_create')->default(false);
            $t->boolean('ad_move')->default(false);
            $t->boolean('ad_password_options')->default(false);
            $t->boolean('ad_structure')->default(false);
        });
    }
    public function down(): void {
        Schema::table('nightly_report_settings',fn(Blueprint $t)=>$t->dropColumn(['ad_apply','ad_limit','ad_create','ad_move','ad_password_options','ad_structure']));
    }
};
