<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('ad_sync_settings')) Schema::create('ad_sync_settings',function(Blueprint $t){
            $t->unsignedBigInteger('school_id')->primary();
            $t->text('configuration');
            $t->text('initial_password')->nullable();
            $t->timestamps();
        });
    }
    public function down(): void { throw new \RuntimeException('AD-instellingen niet automatisch wissen.'); }
};
