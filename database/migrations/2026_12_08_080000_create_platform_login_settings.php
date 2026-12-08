<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('platform_login_settings')) {
            Schema::create('platform_login_settings',function(Blueprint $t){
                $t->unsignedTinyInteger('id')->primary();
                // 0 selects the general school chooser. No row preserves the old configuration.
                $t->unsignedBigInteger('default_school_id');
                $t->unsignedBigInteger('updated_by');
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        throw new \RuntimeException('Bewaar de platforminstelling; herstel via een gecontroleerde back-up.');
    }
};
