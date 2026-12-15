<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('ad_unknown_accounts',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('school_id');$t->string('domain',253);$t->uuid('object_guid');
            $t->string('username',100);$t->string('name',255);$t->string('status',24);$t->unsignedBigInteger('actor_id');
            $t->string('stage',100)->nullable();$t->timestamps();
            $t->unique(['school_id','domain','object_guid']);
        });
    }
    public function down(): void {Schema::dropIfExists('ad_unknown_accounts');}
};
