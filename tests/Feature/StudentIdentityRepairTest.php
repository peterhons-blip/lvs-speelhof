<?php

namespace Tests\Feature;

use App\Services\{SchoolContext,StudentIdentityRepair,StudentIdentityRepairBlocked};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class StudentIdentityRepairTest extends TestCase
{
    private const QR='01234567-89AB-CDEF-0123-456789ABCDEF';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','database.connections.sqlite.url'=>null]);
        DB::purge('sqlite');
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        app(SchoolContext::class)->bind(2);
        Schema::create('leerlingen',function(Blueprint $t){
            $t->id();$t->integer('schoolid');$t->integer('klasid');$t->boolean('active');$t->string('gebruikersnaam');
            $t->string('voornaam');$t->string('naam');$t->date('geboortedatum');$t->string('stamnummer')->nullable();
            $t->string('InformatInternNr')->nullable();$t->string('scannable_code')->nullable();$t->timestamps();
        });
        Schema::create('klassen',function(Blueprint $t){$t->id();$t->integer('schoolid');$t->string('smartschool_code');$t->string('smartschool_class_id');});
        Schema::create('ad_student_links',function(Blueprint $t){$t->integer('school_id');$t->integer('student_id');$t->string('object_guid');$t->string('domain');});
        Schema::create('meldingen',function(Blueprint $t){$t->id();$t->integer('leerlingid');});
        (require database_path('migrations/2026_12_17_120000_create_student_access_letters.php'))->up();
        $base=['schoolid'=>2,'voornaam'=>'Test','naam'=>'Pupil','geboortedatum'=>'2012-01-02'];
        DB::table('leerlingen')->insert($base+['id'=>8,'klasid'=>1,'active'=>0,'gebruikersnaam'=>'long.old.name','stamnummer'=>'S8','InformatInternNr'=>'I8','scannable_code'=>self::QR]);
        DB::table('leerlingen')->insert($base+['id'=>9,'klasid'=>2,'active'=>1,'gebruikersnaam'=>'new.name']);
        DB::table('klassen')->insert(['id'=>2,'schoolid'=>2,'smartschool_code'=>'B','smartschool_class_id'=>'20']);
        DB::table('ad_student_links')->insert(['school_id'=>2,'student_id'=>8,'object_guid'=>'fixture','domain'=>'fixture.invalid']);
        DB::table('meldingen')->insert(['id'=>1,'leerlingid'=>8]);
        DB::table('student_access_letters')->insert(['school_id'=>2,'student_id'=>9,'status'=>'review','created_at'=>now(),'updated_at'=>now()]);
    }
    private function source(): array
    {
        return ['rows'=>[['row'=>['gebruikersnaam'=>'new.name','voornaam'=>'Test','naam'=>'Pupil','geboortedatum'=>'2012-01-02',
            'stamboeknummer'=>'S8','internnummer'=>'I8','scannableCode'=>self::QR],'code'=>'B','class_id'=>'20']],
            'details'=>['gebruikersnaam'=>'new.name','basisrol'=>'leerling','status'=>'actief']];
    }
    public function test_preview_and_confirmed_repair_preserve_original_id_history_and_guid(): void
    {
        $p=StudentIdentityRepair::plan(2,8,'new.name',9,$this->source());
        $this->assertDatabaseHas('leerlingen',['id'=>8,'gebruikersnaam'=>'long.old.name','active'=>0]);
        StudentIdentityRepair::apply($p,$this->source());
        $this->assertDatabaseHas('leerlingen',['id'=>8,'gebruikersnaam'=>'new.name','active'=>1,'klasid'=>2,'stamnummer'=>'S8','InformatInternNr'=>'I8','scannable_code'=>self::QR]);
        $this->assertDatabaseHas('leerlingen',['id'=>9,'gebruikersnaam'=>'__lvsdup_9','active'=>0]);
        $this->assertDatabaseHas('meldingen',['leerlingid'=>8]);
        $this->assertDatabaseHas('ad_student_links',['student_id'=>8,'object_guid'=>'fixture']);
        $this->assertDatabaseHas('student_access_letters',['student_id'=>8,'status'=>'existing']);
        $this->assertDatabaseHas('student_access_letters',['student_id'=>9,'status'=>'skipped']);
        self::assertSame(2,DB::table('leerlingen')->count());
    }
    public function test_future_rename_without_duplicate_preserves_original_id(): void
    {
        DB::table('student_access_letters')->where('student_id',9)->delete();
        DB::table('leerlingen')->where('id',9)->delete();
        $p=StudentIdentityRepair::plan(2,8,'new.name',null,$this->source());
        StudentIdentityRepair::apply($p,$this->source());
        $this->assertDatabaseHas('leerlingen',['id'=>8,'gebruikersnaam'=>'new.name','active'=>1]);
        self::assertSame(1,DB::table('leerlingen')->count());
    }
    public function test_mismatching_source_identifiers_or_existing_old_login_are_blocked(): void
    {
        $cases=[];
        $wrong=$this->source();$wrong['rows'][0]['row']['stamboeknummer']='other';$cases[]=$wrong;
        $wrong=$this->source();$wrong['rows'][0]['row']['geboortedatum']='2012-01-03';$cases[]=$wrong;
        $wrong=$this->source();$wrong['rows'][]=['row'=>['gebruikersnaam'=>'long.old.name'],'code'=>'A','class_id'=>'10'];$cases[]=$wrong;
        foreach ($cases as $source) {
            try {StudentIdentityRepair::plan(2,8,'new.name',9,$source);self::fail('Onzekere identiteit geaccepteerd.');}
            catch (StudentIdentityRepairBlocked) {}
        }
        $this->assertDatabaseHas('leerlingen',['id'=>8,'gebruikersnaam'=>'long.old.name','active'=>0]);
    }
    public function test_existing_ad_link_on_duplicate_moves_to_original_not_a_new_account(): void
    {
        DB::table('ad_student_links')->where('student_id',8)->update(['student_id'=>9]);
        $p=StudentIdentityRepair::plan(2,8,'new.name',9,$this->source());
        self::assertTrue($p['transfer_link']);
        StudentIdentityRepair::apply($p,$this->source());
        $this->assertDatabaseHas('ad_student_links',['school_id'=>2,'student_id'=>8,'object_guid'=>'fixture','domain'=>'fixture.invalid']);
        self::assertSame(1,DB::table('ad_student_links')->count());
    }
    public function test_ad_configured_without_link_blocks_apply(): void
    {
        DB::table('ad_student_links')->delete();
        Schema::create('ad_sync_settings',fn(Blueprint $t)=>$t->integer('school_id'));
        DB::table('ad_sync_settings')->insert(['school_id'=>2]);
        $p=StudentIdentityRepair::plan(2,8,'new.name',9,$this->source());
        self::assertTrue($p['needs_link']);
        $this->expectException(StudentIdentityRepairBlocked::class);
        StudentIdentityRepair::apply($p,$this->source());
    }
    public function test_dependent_duplicate_and_changed_plan_block_repair(): void
    {
        $p=StudentIdentityRepair::plan(2,8,'new.name',9,$this->source());
        DB::table('meldingen')->insert(['id'=>2,'leerlingid'=>9]);
        $this->expectException(StudentIdentityRepairBlocked::class);
        StudentIdentityRepair::apply($p,$this->source());
    }
}
