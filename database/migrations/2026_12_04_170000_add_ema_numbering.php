<?php

use App\Support\LegacyDatabaseSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!LegacyDatabaseSchema::hasColumn('ema_requests','ema_category')) {
            Schema::table('ema_requests',function(Blueprint $t){
                $t->string('ema_category',16)->nullable();
                $t->unsignedBigInteger('ema_number')->nullable();
                $t->unique(['school_id','school_year','ema_category','ema_number'],'ema_official_number');
            });
        }
        // No guessed classification or renumbering of existing requests.
        if (!Schema::hasTable('ema_number_sequences')) Schema::create('ema_number_sequences',function(Blueprint $t){
            $t->unsignedBigInteger('school_id');
            $t->string('school_year',9);
            $t->string('ema_category',16);
            $t->unsignedBigInteger('next_number');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->primary(['school_id','school_year','ema_category'],'ema_sequence_pk');
        });
    }

    public function down(): void
    {
        // Do not roll back live official numbering without a verified backup.
        Schema::dropIfExists('ema_number_sequences');
        Schema::table('ema_requests',function(Blueprint $t){
            $t->dropUnique('ema_official_number');
            $t->dropColumn(['ema_category','ema_number']);
        });
    }
};
