<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('campus_admin_grants',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('previous_group');
            $t->boolean('previous_login');
            $t->unsignedBigInteger('actor_id');
            $t->timestamp('created_at');
            $t->unique(['school_id','user_id']);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('campus_admin_grants')->exists()) throw new \RuntimeException('Verwijder eerst de beheerderskoppelingen.');
        Schema::dropIfExists('campus_admin_grants');
    }
};
