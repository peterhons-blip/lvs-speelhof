<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('ad_identity_exclusions',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('school_id');$t->unsignedBigInteger('student_id');
            $t->string('domain',253);$t->uuid('object_guid');$t->unsignedBigInteger('actor_id');$t->timestamps();
            $t->unique(['school_id','student_id','domain','object_guid'],'ad_exclusion_unique');
        });
    }
    public function down(): void { Schema::dropIfExists('ad_identity_exclusions'); }
};
