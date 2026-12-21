<?php

namespace Tests\Feature;

use App\Console\Commands\SmartschoolSyncStaff;
use App\Services\{NightlyReportDetails,NightlyReport,SchoolContext,SmartschoolSoap};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Crypt,DB,Http,Mail,Schema};
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

final class StaffSyncReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null,'cache.default'=>'array','mail.default'=>'array',
            'portal_tenancy.enabled'=>true,'portal_tenancy.central'=>true,'portal_tenancy.local_demo'=>false]);
        DB::purge('sqlite');
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        self::assertTrue(app()->environment('testing'));
        Http::preventStrayRequests();Mail::fake();
        Schema::create('scholen',fn(Blueprint $t)=>$t->id());
        Schema::create('school_releases',function(Blueprint $t){
            $t->integer('school_id');$t->string('smartschool_host');$t->string('mode');
            $t->boolean('sync_enabled');$t->boolean('jobs_enabled');$t->boolean('messages_enabled');
        });
        Schema::create('school_portal_settings',function(Blueprint $t){
            $t->integer('school_id');$t->string('smartschool_host');
        });
        Schema::create('school_connections',function(Blueprint $t){
            $t->integer('school_id');$t->string('kind');$t->text('payload');
        });
        Schema::create('school_sync_settings',function(Blueprint $t){
            $t->integer('school_id');$t->string('teacher_group');$t->string('administration_group');
            $t->string('student_class_codes');$t->string('student_email_domain')->nullable();
            $t->string('service_accounts')->nullable();
            foreach (['min_teachers','min_administration','min_total'] as $field) $t->integer($field)->default(1);
        });
        Schema::create('groups',function(Blueprint $t){$t->id();$t->string('groupname');});
        Schema::create('users',function(Blueprint $t){
            $t->id();$t->integer('schoolid');$t->string('smartschool_gebruikersnaam');$t->string('gebruikersnaam');
            $t->string('voornaam');$t->string('name');$t->string('email')->nullable();$t->date('geboortedatum')->nullable();
            $t->integer('groupId');$t->boolean('allowed_login');$t->boolean('smartschool_active')->nullable();$t->timestamps();
        });
        Schema::create('smartschool_staff_memberships',function(Blueprint $t){
            $t->integer('schoolid');$t->string('gebruikersnaam');$t->timestamp('last_seen_at')->nullable();$t->timestamps();
            $t->unique(['schoolid','gebruikersnaam']);
        });
        DB::table('scholen')->insert(['id'=>2]);
        $platform=['school_id'=>2,'smartschool_host'=>'fixture.smartschool.be'];
        DB::table('school_portal_settings')->insert($platform);
        DB::table('school_releases')->insert($platform+['mode'=>'active','sync_enabled'=>1,'jobs_enabled'=>0,'messages_enabled'=>0]);
        DB::table('school_connections')->insert(['school_id'=>2,'kind'=>'smartschool','payload'=>Crypt::encryptString(json_encode([
            'school'=>2,'kind'=>'smartschool','values'=>['wsdl'=>'https://fixture.invalid/test','accesscode'=>'fixture','identifier'=>'username']],JSON_THROW_ON_ERROR))]);
        DB::table('school_sync_settings')->insert(['school_id'=>2,'teacher_group'=>'staff','administration_group'=>'admin','student_class_codes'=>'A,B']);
        DB::table('groups')->insert([['id'=>1,'groupname'=>'leerkracht'],['id'=>2,'groupname'=>'administratie'],['id'=>3,'groupname'=>'directie']]);
        foreach (['collega.test','stable.test','returned.test','special.test','gone.test'] as $i=>$login) {
            DB::table('users')->insert(['id'=>$i+1,'schoolid'=>2,'smartschool_gebruikersnaam'=>$login,
                'gebruikersnaam'=>'legacy-'.$i,'voornaam'=>'Test','name'=>'Persoon','email'=>$login.'@old.example.test',
                'geboortedatum'=>'1980-01-02','groupId'=>$i===3?3:1,'allowed_login'=>$i!==2,'smartschool_active'=>$i!==2]);
        }
        DB::table('users')->insert(['id'=>10,'schoolid'=>1,'smartschool_gebruikersnaam'=>'collega.test',
            'gebruikersnaam'=>'campus1','voornaam'=>'Andere','name'=>'Campus','groupId'=>3,'allowed_login'=>1,'smartschool_active'=>1]);
    }

    private function sync(bool $apply): string
    {
        $row=fn($login)=>['gebruikersnaam'=>$login,'voornaam'=>'Test','naam'=>'Persoon','geboortedatum'=>'1980-01-02','emailadres'=>'different@example.test','basisrol'=>'leerkracht'];
        $changed=array_replace($row('collega.test'),['voornaam'=>'Nieuwe','naam'=>'Familienaam','geboortedatum'=>'1981-02-03']);
        $soap=\Mockery::mock(SmartschoolSoap::class);
        $soap->shouldReceive('getAllAccountsExtended')->with('staff',true)->once()->andReturn([$row('stable.test'),$row('returned.test')]);
        $soap->shouldReceive('getAllAccountsExtended')->with('admin',true)->once()->andReturn([$changed,$row('special.test')]);
        $this->app->bind(SmartschoolSoap::class,fn()=>$soap);
        $command=new SmartschoolSyncStaff();
        $command->setLaravel($this->app);
        $tester=new CommandTester($command);
        self::assertSame(0,$tester->execute(['--schoolid'=>2,'--apply'=>$apply]),$tester->getDisplay());
        Mail::assertNothingSent();Http::assertNothingSent();
        return $tester->getDisplay();
    }

    public function test_staff_reports_only_applied_fields_in_own_campus_and_preserves_manual_roles_and_login(): void
    {
        $preview=$this->sync(false);
        self::assertStringNotContainsString('SYNC_STAFF_FIELDS:',$preview);
        $this->assertDatabaseHas('users',['id'=>1,'voornaam'=>'Test','groupId'=>1]);
        $this->assertDatabaseHas('users',['id'=>3,'smartschool_active'=>0]);
        $output=$this->sync(true);
        self::assertStringContainsString('Bijwerken: 2',$output);
        $summary=NightlyReportDetails::sync($output);
        self::assertStringContainsString('Nieuwe Familienaam — collega.test · Gewijzigd: Voornaam, Familienaam, Geboortedatum, Rol',$summary);
        self::assertStringContainsString('Test Persoon — returned.test · Gewijzigd: Smartschool-status (actief)',$summary);
        self::assertStringContainsString("Gedeactiveerd:\n• Test Persoon — gone.test",$summary);
        foreach (['stable.test','special.test','Andere Campus','1981-02-03','1980-01-02','@old.example.test','different@example.test','E-mailadres','Gebruikersnaam','updated_at'] as $private) self::assertStringNotContainsString($private,$summary);
        $this->assertDatabaseHas('users',['id'=>1,'voornaam'=>'Nieuwe','name'=>'Familienaam','groupId'=>2,'email'=>'collega.test@old.example.test','gebruikersnaam'=>'legacy-0']);
        $this->assertDatabaseHas('users',['id'=>3,'smartschool_active'=>1,'allowed_login'=>0]);
        $this->assertDatabaseHas('users',['id'=>4,'groupId'=>3,'allowed_login'=>1]);
        $this->assertDatabaseHas('users',['id'=>5,'smartschool_active'=>0,'allowed_login'=>0]);
        $this->assertDatabaseHas('users',['id'=>10,'schoolid'=>1,'voornaam'=>'Andere','groupId'=>3]);
        $detail=NightlyReport::formatSyncDetail('staff_sync',"Synchronisatie: 0 nieuw, 2 bij te werken, 1 inactief te markeren.\n".$summary);
        $html=view('emails.nightly-report',['title'=>'Personeelssynchronisatie','items'=>[['title'=>'Personeelssynchronisatie','label'=>'Gelukt','timing'=>'Start 04:00','group'=>'ok','detail'=>$detail]],
            'counts'=>['ok'=>1,'attention'=>0,'waiting'=>0],'stamp'=>'21/12/2026','url'=>'https://example.test'])->render();
        self::assertStringContainsString('Gewijzigd: Voornaam, Familienaam, Geboortedatum, Rol',$html);
        self::assertStringNotContainsString('SYNC_STAFF_FIELDS',$html);
        $repeat=$this->sync(true);
        self::assertStringContainsString('Bijwerken: 0',$repeat);
        self::assertStringNotContainsString('SYNC_STAFF_FIELDS:',$repeat);
        self::assertSame('',NightlyReportDetails::sync($repeat));
    }

    public function test_staff_report_rejects_unlisted_columns_and_unmatched_names(): void
    {
        $output="SYNC_ACCOUNT_UPDATED: collega.test — Test Persoon\n"
            .'SYNC_STAFF_FIELDS: {"username":"collega.test","fields":["name","password","email","allowed_login","private-value"]}'."\n"
            .'SYNC_STAFF_FIELDS: {"username":"other.test","fields":["groupId"]}'."\n";
        $summary=NightlyReportDetails::sync($output);
        self::assertSame("Bijgewerkt:\n• Test Persoon — collega.test · Gewijzigd: Familienaam",$summary);
    }
}
