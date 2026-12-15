<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('ad_batch_history',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('school_id');$t->unsignedBigInteger('actor_id');
            $t->unsignedBigInteger('student_id');$t->string('operation',16);$t->string('status',24);
            $t->string('stage',100)->nullable();$t->timestamps();
            $t->index(['school_id','created_at']);
        });
    }
    public function down(): void { throw new \RuntimeException('AD-audithistoriek niet automatisch wissen.'); }
};
