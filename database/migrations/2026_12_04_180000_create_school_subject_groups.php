<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('school_subject_groups')) {
            Schema::create('school_subject_groups',function(Blueprint $t){
                $t->unsignedBigInteger('school_id')->primary();
                $t->longText('configuration');
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
        // Preserve the actual school configuration. Never seed guessed subject mappings.
        if (Schema::hasTable('ema_settings')) DB::transaction(function(){
            foreach (DB::table('ema_settings')->get(['school_id','configuration','updated_by']) as $row) {
                $config=json_decode($row->configuration,true,512,JSON_THROW_ON_ERROR);
                DB::table('school_subject_groups')->insertOrIgnore([
                    'school_id'=>$row->school_id,
                    'configuration'=>json_encode((object)($config['groups']??[]),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                    'updated_by'=>$row->updated_by,'created_at'=>now(),'updated_at'=>now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Copy the current grouping back before removing the central store.
        if (Schema::hasTable('ema_settings')) DB::transaction(function(){
            foreach (DB::table('school_subject_groups')->get() as $row) {
                $raw=DB::table('ema_settings')->where('school_id',$row->school_id)->value('configuration');
                $config=$raw?json_decode($raw,true,512,JSON_THROW_ON_ERROR):[];
                $config['groups']=json_decode($row->configuration,true,512,JSON_THROW_ON_ERROR);
                DB::table('ema_settings')->updateOrInsert(['school_id'=>$row->school_id],[
                    'configuration'=>json_encode($config,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),
                    'updated_by'=>$row->updated_by,'updated_at'=>now(),
                ]);
            }
        });
        Schema::dropIfExists('school_subject_groups');
    }
};
