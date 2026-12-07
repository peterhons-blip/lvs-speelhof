<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('school_staff_groups')) Schema::create('school_staff_groups',function(Blueprint $t){
            $t->unsignedBigInteger('school_id')->primary();
            $t->longText('configuration');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        // The labels, rooms and role categories come from the supplied 2025-2026
        // overview. Staff names are intentionally imported privately in the portal.
        $definitions=[
            ['LBV','D06','adjunct'],['Lich. Opv.','D01','pedagogisch'],
            ['PAV/Nederlands','B14','tac'],['Wiskunde','D05','adjunct'],
            ['Nederlands','A01','adjunct'],['MVT','A06','adjunct'],['Wet','C11','adjunct'],
            ['Gesch/Burgerschap/HW/MWW/Latijn','D08','pedagogisch'],
            ['WL/WS','C15','pedagogisch'],['HZ/HV','B02','pedagogisch'],
            ['Mech/LC','Atelier','tac'],['ET/TW/TWE','Atelier','tac'],
            ['HUHO/VZ/OPV','D04','pedagogisch'],['Economie','C16','tac'],
            ['Economie/Informatica','C16','pedagogisch'],
            ['Directie/Beleid','',''],['Ondersteunend personeel','',''],
        ];
        DB::transaction(function()use($definitions){
            $schools=[1];
            if (Schema::hasTable('school_subject_groups')) $schools=array_merge($schools,DB::table('school_subject_groups')->pluck('school_id')->all());
            if (Schema::hasTable('ema_settings')) $schools=array_merge($schools,DB::table('ema_settings')->pluck('school_id')->all());
            foreach (array_unique($schools) as $school) {
                if (DB::table('school_staff_groups')->where('school_id',$school)->exists()) continue;
                $groups=[];
                $blank=['members'=>[],'responsible_id'=>null,'responsible_role'=>'','room'=>'','kind'=>'vakgroep','pending'=>[]];
                if ((int)$school===1) foreach ($definitions as $i=>[$name,$room,$role]) $groups[$name]=array_replace($blank,['room'=>$room,'responsible_role'=>$role,'kind'=>$i>=15?'team':'vakgroep']);
                // Preserve previous group names referenced by EMA. Do not infer staff
                // membership from old subject-to-group mappings. The old table remains.
                $legacy=[];
                if (Schema::hasTable('school_subject_groups')) {
                    $raw=DB::table('school_subject_groups')->where('school_id',$school)->value('configuration');
                    if ($raw) $legacy=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
                }
                if (Schema::hasTable('ema_settings')) {
                    $raw=DB::table('ema_settings')->where('school_id',$school)->value('configuration');
                    $config=$raw?json_decode($raw,true,512,JSON_THROW_ON_ERROR):[];
                    $legacy=array_replace($config['groups']??[],$legacy);
                }
                foreach (array_keys($legacy) as $name) {
                    if (isset($groups[$name])) continue;
                    $same=null;
                    foreach (array_keys($groups) as $key) if (mb_strtolower(trim($key))===mb_strtolower(trim($name))) {$same=$key;break;}
                    if ($same!==null) {
                        $groups[$name]=$groups[$same];unset($groups[$same]);
                    } else $groups[$name]=$blank;
                }
                DB::table('school_staff_groups')->insert(['school_id'=>$school,'configuration'=>json_encode((object)$groups,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
            }
        });
    }

    public function down(): void
    {
        throw new \RuntimeException('Vakgroepen bevatten personeelskoppelingen. Gebruik een gecontroleerde back-up voor herstel.');
    }
};
