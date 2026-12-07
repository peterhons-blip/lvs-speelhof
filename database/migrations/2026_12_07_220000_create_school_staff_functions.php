<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('school_staff_functions')) Schema::create('school_staff_functions',function(Blueprint $t){
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('user_id');
            $t->string('function_key',40);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->primary(['school_id','user_id','function_key'],'school_staff_function_pk');
            $t->index(['school_id','function_key','user_id'],'school_staff_function_lookup');
        });
    }

    public function down(): void
    {
        throw new \RuntimeException('Personeelsfuncties bevatten schoolgegevens. Gebruik een gecontroleerde back-up voor herstel.');
    }
};
