<?php

namespace Tests\Feature;

use App\Console\Commands\SmartschoolSyncLeerlingen;
use App\Services\{AdCampusTransfer,AdDeparture,AdNightlyCandidates,AdStudentPreview,ExternalPortalAccess,SchoolContext,SmartschoolSoap};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Crypt,DB,Http,Mail,Queue,Schema};
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

final class StudentLifecycleTest extends TestCase
{
    private const DOMAIN='ad.example.invalid';
    private const ROOT='OU=Pupils,DC=ad,DC=example,DC=invalid';
    private const GUID='11111111-2222-3333-4444-555555555555';
    private int $campus;
    private int $year;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null,'cache.default'=>'array','mail.default'=>'array',
            'portal_tenancy.enabled'=>true,'portal_tenancy.central'=>true,'portal_tenancy.local_demo'=>false]);
        DB::purge('sqlite');
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        self::assertTrue(app()->environment('testing'));
        Http::preventStrayRequests();
        Mail::fake();
        Queue::fake();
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
        Schema::create('klassen',function(Blueprint $t){
            $t->id();$t->integer('schoolid');$t->string('smartschool_class_id');
            $t->string('smartschool_code');$t->string('klasnaam');$t->timestamps();
        });
        Schema::create('leerlingen',function(Blueprint $t){
            $t->id();$t->integer('schoolid');$t->integer('klasid');$t->boolean('active')->default(true);
            $t->string('gebruikersnaam');$t->string('voornaam');$t->string('naam');
            $t->date('geboortedatum')->nullable();$t->string('e-mailadres')->nullable();$t->string('stamnummer')->nullable();$t->string('InformatInternNr')->nullable();$t->string('scannable_code')->nullable();
            $t->integer('sync_missing_count')->default(0);$t->timestamps();
        });
        foreach (['ad_student_links','ad_identity_exclusions'] as $table) {
            Schema::create($table,function(Blueprint $t){
                $t->id();$t->integer('actor_id')->default(0);$t->timestamps();$t->unique(['school_id','student_id']);$t->unique(['domain','object_guid']);
                $t->integer('school_id');$t->integer('student_id');$t->string('object_guid');$t->string('domain');
            });
        }
        Schema::create('ad_departure_tracking',function(Blueprint $t){
            $t->id();$t->integer('school_id');$t->integer('student_id');$t->string('object_guid');
            $t->string('domain');$t->string('username');$t->string('status');$t->date('first_seen');
            $t->date('last_seen');$t->integer('observations');$t->timestamps();$t->unique(['school_id','student_id']);
        });
    }

    private function campus(int $school,?int $year=null): void
    {
        $this->campus=$school;
        $this->year=$year??($school===2?1:3);
        app(SchoolContext::class)->bind($school);
        DB::table('scholen')->insert(['id'=>$school]);
        $platform=['school_id'=>$school,'smartschool_host'=>'fixture.smartschool.be'];
        DB::table('school_portal_settings')->insert($platform);
        DB::table('school_releases')->insert($platform+['mode'=>'active','sync_enabled'=>1,'jobs_enabled'=>0,'messages_enabled'=>0]);
        DB::table('school_connections')->insert(['school_id'=>$school,'kind'=>'smartschool',
            'payload'=>Crypt::encryptString(json_encode(['school'=>$school,'kind'=>'smartschool','values'=>[
                'wsdl'=>'https://fixture.invalid/test','accesscode'=>'fixture','identifier'=>'username',
            ]],JSON_THROW_ON_ERROR))]);
        DB::table('school_sync_settings')->insert(['school_id'=>$school,'teacher_group'=>'staff',
            'administration_group'=>'admin','student_class_codes'=>'A,B']);
        foreach ([10=>'A',20=>'B'] as $id=>$letter) {
            DB::table('klassen')->insert(['id'=>$id,'schoolid'=>$school,'smartschool_class_id'=>(string)$id,
                'smartschool_code'=>$letter,'klasnaam'=>$this->year.$letter]);
        }
        foreach ([1=>'pupil.test',2=>'stay.a',3=>'stay.b'] as $id=>$login) {
            DB::table('leerlingen')->insert(['id'=>$id,'schoolid'=>$school,'klasid'=>$id===3?20:10,
                'gebruikersnaam'=>$login,'voornaam'=>'Test','naam'=>'Pupil','scannable_code'=>'qr-'.$id]);
        }
        DB::table('ad_student_links')->insert(['student_id'=>1,'school_id'=>$school,'domain'=>self::DOMAIN,'object_guid'=>self::GUID]);
    }

    private function sync(array $classes,array $options=[],int $exit=0,?array $verify=null,array $details=[]): string
    {
        $soap=\Mockery::mock(SmartschoolSoap::class);
        $list=[];
        foreach ($classes as $code=>$pupils) {
            $list[]=['id'=>$code==='A'?10:20,'code'=>$code,'name'=>$this->year.$code,'isKlas'=>true,'isOfficial'=>true];
            $accounts=fn($pupils)=>array_map(fn($name)=>is_array($name)?$name+['basisrol'=>'leerling']:['gebruikersnaam'=>$name,'basisrol'=>'leerling'],$pupils);
            $call=$soap->shouldReceive('getAllAccountsExtended')->with($code,false);
            if ($verify===null) {
                $call->atMost()->once();
                if ($pupils===null) $call->andThrow(new \RuntimeException('Simulated outage'));
                else $call->andReturn($accounts($pupils));
            } else {
                $call->twice()->andReturn($accounts($pupils),$accounts($verify[$code]));
            }
        }
        $soap->shouldReceive('getClassListJson')->times($verify===null?1:2)->andReturn($list);
        foreach ($details as $login=>$profile) $soap->shouldReceive('getUserDetails')->with($login)->once()->andReturn($profile);
        $this->app->bind(SmartschoolSoap::class,fn()=>$soap);
        $command=new SmartschoolSyncLeerlingen();
        $command->setLaravel($this->app);
        $tester=new CommandTester($command);
        $actual=$tester->execute(array_replace(['--schoolid'=>$this->campus,'--skip-scancodes'=>true],$options));
        self::assertSame($exit,$actual,$tester->getDisplay());
        Mail::assertNothingSent();Queue::assertNothingPushed();Http::assertNothingSent();
        return $tester->getDisplay();
    }

    private function profile(): array
    {
        return ['domain'=>self::DOMAIN,'student_ou'=>self::ROOT,'upn_suffix'=>'example.invalid','years'=>[$this->year]];
    }

    private function directory(string $letter='A'): array
    {
        $groups=[];$ous=[];
        foreach (['A','B'] as $code) {
            $class=$this->year.$code;
            $groups[]=['name'=>$class,'category'=>'Security','dn'=>"CN=$class,OU=Groups,DC=example,DC=invalid"];
            $ous[]="OU=$class,OU={$this->year}de,".self::ROOT;
        }
        $index=$letter==='A'?0:1;
        return ['groups'=>$groups,'ous'=>$ous,'users'=>[[
            'sam'=>'pupil.test','guid'=>self::GUID,'enabled'=>true,'upn'=>'pupil.test@example.invalid',
            'dn'=>'CN=Test,'.$ous[$index],'groups'=>[$groups[$index]['dn'],'CN=Other,OU=Groups,DC=example,DC=invalid'],
        ]]];
    }

    private function actions(string $letter): array
    {
        // Run the same comparison on a synthetic inventory, without starting PowerShell.
        $compare=new \ReflectionMethod(AdStudentPreview::class,'compareInventory');
        $report=$compare->invoke(null,$this->profile(),[$this->year],AdStudentPreview::students(),$this->directory($letter));
        return collect($report['rows'])->firstWhere('id',1)['actions'];
    }

    public function test_tichelrij_departure_stops_and_speelhof_plans_transfer_instead_of_creation(): void
    {
        $this->campus(2,2);
        $this->sync(['A'=>['stay.a'],'B'=>['stay.b']]);
        $this->assertDatabaseHas('leerlingen',['id'=>1,'schoolid'=>2,'active'=>0]);
        $source=$this->directory('A');
        $observe=fn()=>AdDeparture::observe($this->profile(),$source,'2026-07-01');
        self::assertCount(1,$observe());
        DB::table('klassen')->insert(['id'=>30,'schoolid'=>1,'klasnaam'=>'3A',
            'smartschool_code'=>'A','smartschool_class_id'=>'30']);
        DB::table('leerlingen')->insert(['id'=>4,'schoolid'=>1,'klasid'=>30,'gebruikersnaam'=>'pupil.test',
            'voornaam'=>'Test','naam'=>'Pupil','active'=>1]);
        // Even an already pending departure must stop when the same login is active elsewhere.
        self::assertSame([],$observe());
        $this->assertDatabaseHas('ad_departure_tracking',['school_id'=>2,'student_id'=>1,'status'=>'review']);

        // Separate request scope for the receiving campus. The AD inventory still has the old OU.
        $this->app->forgetScopedInstances();
        app(SchoolContext::class)->bind(1);
        $this->year=3;
        $target=$this->directory('A');
        $inventory=$target;
        $inventory['users']=$source['users'];
        $compare=new \ReflectionMethod(AdStudentPreview::class,'compareInventory');
        $actions=fn($snapshot)=>$compare->invoke(null,$this->profile(),[3],AdStudentPreview::students(),$snapshot)['rows'][0]['actions'];
        $plan=$actions($inventory);
        self::assertSame('transfer',AdNightlyCandidates::operation($plan,['ad_transfer'=>true,'ad_create'=>true]));
        self::assertNull(AdNightlyCandidates::operation($plan,['ad_transfer'=>false,'ad_create'=>true,'ad_move'=>true]));
        self::assertSame([], $actions($target));
        $this->assertDatabaseHas('ad_student_links',['school_id'=>2,'student_id'=>1,'object_guid'=>self::GUID]);
    }

    private function handoffFixture(): void
    {
        $this->campus(2,2);
        DB::table('leerlingen')->where('id',1)->update(['active'=>0,'geboortedatum'=>'2012-01-02','InformatInternNr'=>'12345']);
        AdDeparture::observe($this->profile(),$this->directory(),'2026-07-01');
        DB::table('klassen')->insert(['id'=>30,'schoolid'=>1,'klasnaam'=>'3A','smartschool_code'=>'A','smartschool_class_id'=>'30']);
        DB::table('leerlingen')->insert(['id'=>4,'schoolid'=>1,'klasid'=>30,'gebruikersnaam'=>'pupil.test',
            'voornaam'=>'Test','naam'=>'Pupil','geboortedatum'=>'2012-01-02','InformatInternNr'=>'12345','active'=>1]);
        $this->app->forgetScopedInstances();
        app(SchoolContext::class)->bind(1);
    }

    public function test_summer_transfer_requires_proven_lvs_disable_and_both_permissions(): void
    {
        $this->travelTo(now()->setDate(2026,6,30));
        $this->handoffFixture();
        Schema::create('ad_sync_settings',function(Blueprint $t){
            $t->integer('school_id');$t->text('configuration');
        });
        Schema::create('ad_batch_history',function(Blueprint $t){
            $t->id();$t->integer('school_id');$t->integer('student_id');$t->string('operation');
            $t->string('status');$t->string('stage');$t->timestamps();
        });
        $archive='OU=Archive,'.self::ROOT;
        DB::table('ad_sync_settings')->insert(['school_id'=>2,'configuration'=>json_encode($this->profile()+['archive_ou'=>$archive])]);
        $this->travelTo(now()->setDate(2026,7,15));
        DB::table('ad_departure_tracking')->update(['status'=>'archived']);
        $history=['school_id'=>2,'student_id'=>1,'operation'=>'archive','status'=>'success','created_at'=>now()];
        $this->travelTo(now()->setDate(2026,9,1));
        $this->year=3;
        $inventory=$this->directory('A');
        $inventory['users'][0]['enabled']=false;
        $inventory['users'][0]['dn']='CN=Test,'.$archive;
        $compare=new \ReflectionMethod(AdStudentPreview::class,'compareInventory');
        $actions=fn($snapshot)=>$compare->invoke(null,$this->profile(),[3],AdStudentPreview::students(),$snapshot)['rows'][0]['actions'];
        $flags=['ad_transfer'=>true,'ad_reactivate'=>true,'ad_create'=>true];
        self::assertNull(AdNightlyCandidates::operation($actions($inventory),$flags));
        foreach (['verify','disable_unverified',AdDeparture::archiveStage(self::DOMAIN,'wrong',$archive)] as $stage) {
            DB::table('ad_batch_history')->insert($history+['stage'=>$stage]);
            self::assertNull(AdNightlyCandidates::operation($actions($inventory),$flags));
        }
        DB::table('ad_batch_history')->insert($history+['stage'=>AdDeparture::archiveStage(self::DOMAIN,self::GUID,$archive)]);
        $wrong=$inventory;
        $wrong['users'][0]['dn']='CN=Test,OU=Other,'.self::ROOT;
        self::assertNull(AdNightlyCandidates::operation($actions($wrong),$flags));
        $actions=$actions($inventory);
        self::assertSame('transfer',AdNightlyCandidates::operation($actions,$flags));
        foreach (['ad_transfer','ad_reactivate'] as $flag) {
            self::assertNull(AdNightlyCandidates::operation($actions,[$flag=>false]+$flags));
        }
        $plan=AdCampusTransfer::plan(4,'pupil.test',self::DOMAIN);
        self::assertSame($archive,$plan['archive_ou']);
        $reply=['status'=>'success','transfer_guid'=>self::GUID];
        self::assertSame('unconfirmed',AdCampusTransfer::apply($plan,'pupil.test',self::DOMAIN,0,fn()=>$reply)['status']);
        $this->assertDatabaseHas('ad_student_links',['school_id'=>2,'student_id'=>1]);
        AdCampusTransfer::apply($plan,'pupil.test',self::DOMAIN,0,fn()=>$reply+['reactivated'=>true]);
        $this->assertDatabaseHas('ad_student_links',['id'=>$plan['link_id'],'school_id'=>1,'student_id'=>4,'object_guid'=>self::GUID]);
        $this->assertDatabaseHas('ad_departure_tracking',['school_id'=>2,'student_id'=>1,'status'=>'cancelled']);
    }

    public function test_confirmed_transfer_moves_the_original_link_and_cancels_departure(): void
    {
        $this->handoffFixture();
        $plan=AdCampusTransfer::plan(4,'pupil.test',self::DOMAIN);
        self::assertSame(self::GUID,$plan['guid']);
        $result=AdCampusTransfer::apply($plan,'pupil.test',self::DOMAIN,0,function(){
            $this->assertDatabaseHas('ad_student_links',['school_id'=>2,'student_id'=>1]);
            return ['status'=>'success','transfer_guid'=>self::GUID];
        });
        self::assertSame('success',$result['status']);
        self::assertSame(1,DB::table('ad_student_links')->count());
        $this->assertDatabaseHas('ad_student_links',['id'=>$plan['link_id'],'school_id'=>1,'student_id'=>4,'object_guid'=>self::GUID]);
        $this->assertDatabaseHas('ad_departure_tracking',['school_id'=>2,'student_id'=>1,'status'=>'cancelled']);
        $this->assertDatabaseHas('leerlingen',['schoolid'=>2,'id'=>1,'active'=>0]);
        $this->assertDatabaseHas('leerlingen',['schoolid'=>1,'id'=>4,'active'=>1]);
        self::assertNull(AdCampusTransfer::plan(4,'pupil.test',self::DOMAIN));
    }

    public function test_transfer_refuses_conflicting_or_missing_identity_and_duplicate_logins(): void
    {
        $this->handoffFixture();
        foreach (['active'=>0,'geboortedatum'=>'2012-01-03','voornaam'=>'Other','naam'=>'Other','InformatInternNr'=>'12346'] as $field=>$value) {
            $q=DB::table('leerlingen')->where('id',4);
            $original=$q->value($field);
            $q->update([$field=>$value]);
            try {
                AdCampusTransfer::plan(4,'pupil.test',self::DOMAIN);
                self::fail('Conflict accepted: '.$field);
            } catch (\RuntimeException $error) {
                self::assertSame(AdCampusTransfer::BLOCKED,$error->getMessage());
            } finally { $q->update([$field=>$original]); }
        }
        DB::table('leerlingen')->insert(['schoolid'=>2,'klasid'=>10,'active'=>0,'gebruikersnaam'=>'pupil.test','voornaam'=>'Test','naam'=>'Pupil']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(AdCampusTransfer::BLOCKED);
        AdCampusTransfer::plan(4,'pupil.test',self::DOMAIN);
    }

    public function test_unconfirmed_transfer_cannot_change_link_or_cancel_departure(): void
    {
        $this->handoffFixture();
        $plan=AdCampusTransfer::plan(4,'pupil.test',self::DOMAIN);
        foreach ([['status'=>'failed'],['status'=>'success'],['status'=>'success','transfer_guid'=>'wrong']] as $reply) {
            $result=AdCampusTransfer::apply($plan,'pupil.test',self::DOMAIN,11,fn()=>$reply);
            self::assertNotSame('success',$result['status']);
            $this->assertDatabaseHas('ad_student_links',['school_id'=>2,'student_id'=>1,'object_guid'=>self::GUID]);
            $this->assertDatabaseHas('ad_departure_tracking',['school_id'=>2,'student_id'=>1,'status'=>'pending']);
        }
    }

    public function test_reactivation_before_transfer_prevents_any_ad_call(): void
    {
        $this->handoffFixture();
        $plan=AdCampusTransfer::plan(4,'pupil.test',self::DOMAIN);
        DB::table('leerlingen')->where('id',1)->update(['active'=>1]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(AdCampusTransfer::BLOCKED);
        AdCampusTransfer::apply($plan,'pupil.test',self::DOMAIN,0,fn()=>self::fail('Unexpected AD write'));
    }

    public function test_tichelrij_class_move_preserves_identity_and_only_proposes_a_move(): void
    {
        $this->campus(2);
        $classes=['A'=>['stay.a'],'B'=>['stay.b','pupil.test']];
        $output=$this->sync($classes);
        self::assertStringContainsString('created=0, updated=1',$output);
        self::assertStringContainsString('(1A → 1B) — pupil.test',\App\Services\NightlyReportDetails::sync($output));
        $this->assertDatabaseHas('leerlingen',['id'=>1,'klasid'=>20,'active'=>1,'scannable_code'=>'qr-1']);
        self::assertSame(3,DB::table('leerlingen')->count());
        $actions=$this->actions('A');
        self::assertEqualsCanonicalizing(['OU controleren / verplaatsen','Klaslidmaatschap controleren / toevoegen',
            'Oude klasgroep controleren: 1A'],$actions);
        self::assertSame('move',AdNightlyCandidates::operation($actions,['ad_move'=>true,'ad_create'=>true]));
        self::assertNull(AdNightlyCandidates::operation($actions,['ad_move'=>false,'ad_create'=>true]));
        self::assertSame([],$this->actions('B'));
        self::assertSame([],AdDeparture::observe($this->profile(),$this->directory(),'2026-12-18'));
        $repeat=$this->sync($classes);
        self::assertStringContainsString('created=0, updated=0',$repeat);
        self::assertStringNotContainsString('1A → 1B',$repeat);
    }

    public function test_student_report_lists_only_saved_fields_without_sensitive_values(): void
    {
        $this->campus(1);
        $oldQr='11111111-2222-3333-4444-555555555551';
        $newQr='11111111-2222-3333-4444-555555555559';
        DB::table('leerlingen')->where('id',1)->update([
            'geboortedatum'=>'2012-01-02','e-mailadres'=>'old@example.test','stamnummer'=>'old-stam-fixture',
            'InformatInternNr'=>'old-informat-fixture','scannable_code'=>$oldQr,'sync_missing_count'=>1,'active'=>0,
        ]);
        $row=['gebruikersnaam'=>'pupil.test','voornaam'=>'Andere','naam'=>'Naam','geboortedatum'=>'2012-02-03',
            'emailadres'=>'new@example.test','stamboeknummer'=>'new-stam-fixture','internnummer'=>'new-informat-fixture','scannableCode'=>$newQr];
        $classes=['A'=>['stay.a'],'B'=>['stay.b',$row]];
        $preview=$this->sync($classes,['--dry-run'=>true,'--skip-scancodes'=>false]);
        self::assertStringNotContainsString('SYNC_STUDENT_FIELDS:',$preview);
        $output=$this->sync($classes,['--skip-scancodes'=>false]);
        $summary=\App\Services\NightlyReportDetails::sync($output);
        self::assertStringContainsString('Andere Naam (3A → 3B) — pupil.test',$summary);
        self::assertStringContainsString('Gewijzigd: Klas, Voornaam, Familienaam, Geboortedatum, E-mailadres, QR-code, Stamnummer, Internnummer Informat, Status (opnieuw actief), Afwezigheidsopvolging gereset',$summary);
        self::assertStringNotContainsString('Gebruikersnaam',$summary);
        foreach ([$oldQr,$newQr,'old@example.test','new@example.test','2012-01-02','2012-02-03','old-stam-fixture','new-stam-fixture','old-informat-fixture','new-informat-fixture'] as $private) {
            self::assertStringNotContainsString($private,$summary);
            // The new field marker carries names of columns only.
            self::assertStringNotContainsString($private,$output);
        }
        $this->assertDatabaseHas('leerlingen',['id'=>1,'klasid'=>20,'active'=>1,'stamnummer'=>'new-stam-fixture','scannable_code'=>$newQr]);
        $repeat=$this->sync($classes,['--skip-scancodes'=>false]);
        self::assertStringNotContainsString('SYNC_STUDENT_FIELDS:',$repeat);
        self::assertStringNotContainsString('Gewijzigd:',\App\Services\NightlyReportDetails::sync($repeat));
    }

    public function test_speelhof_transfer_of_last_pupil_is_checked_after_the_new_class(): void
    {
        $this->campus(1);
        $output=$this->sync(['A'=>[],'B'=>['stay.a','stay.b','pupil.test']]);
        self::assertStringContainsString('EMPTY_VERIFIED=1',$output);
        self::assertSame(3,DB::table('leerlingen')->where('klasid',20)->where('active',1)->count());
    }

    public function test_partial_or_ambiguous_import_never_withdraws_a_pupil(): void
    {
        $this->campus(2);
        $partial=['A'=>['stay.a'],'B'=>['stay.b']];
        $this->sync($partial,['--only-class'=>'A']);
        $this->sync($partial,['--limit'=>1]);
        $this->sync($partial,['--dry-run'=>true]);
        $this->sync(['A'=>['stay.a']],[],1);
        $this->sync(['A'=>['stay.a'],'B'=>null],[],1);
        $this->sync(['A'=>[],'B'=>['stay.b']],[],1);
        $this->assertDatabaseHas('leerlingen',['id'=>1,'klasid'=>10,'active'=>1]);
        self::assertSame([],AdDeparture::observe($this->profile(),$this->directory(),'2026-12-18'));
    }

    public function test_conflicting_new_identity_preserves_existing_pupils_and_allows_only_verified_linked_moves(): void
    {
        $this->campus(2);
        $qr=fn($id)=>'11111111-2222-3333-4444-55555555555'.$id;
        foreach ([1,2,3] as $id) DB::table('leerlingen')->where('id',$id)->update(['stamnummer'=>'S'.$id,'InformatInternNr'=>'I'.$id,'scannable_code'=>$qr($id)]);
        $row=fn($login,$id)=>['gebruikersnaam'=>$login,'voornaam'=>'Test','naam'=>'Pupil','stamboeknummer'=>'S'.$id,'internnummer'=>'I'.$id,'scannableCode'=>$qr($id)];
        $output=$this->sync(['A'=>[$row('new.alias',2)],'B'=>[$row('stay.b',3),$row('pupil.test',1)]],['--skip-scancodes'=>false]);
        self::assertStringContainsString('identifier_conflicts=2',$output);
        self::assertStringContainsString('scancodes_conflicts=1',$output);
        self::assertStringContainsString('deactivated=0',$output);
        self::assertStringContainsString('pending_missing=1',$output);
        $this->assertDatabaseHas('leerlingen',['id'=>2,'active'=>1,'stamnummer'=>'S2','InformatInternNr'=>'I2']);
        $this->assertDatabaseHas('leerlingen',['id'=>1,'active'=>1,'klasid'=>20]);
        $this->assertDatabaseMissing('leerlingen',['gebruikersnaam'=>'new.alias']);
        $safety=\App\Support\StudentSyncSafety::class;
        self::assertNull($safety::movesForRun(2,25));
        $safety::bindMoves(2,25,$output);
        $ids=$safety::movesForRun(2,25);
        self::assertEqualsCanonicalizing([1,3],$ids);
        self::assertNull($safety::movesForRun(1,25));
        self::assertNull($safety::movesForRun(2,26));
        $ad=\App\Console\Commands\AdNightlyPreview::class;
        self::assertTrue($ad::restrictedMoveAllowed(2,1,'move',$ids,self::DOMAIN));
        self::assertFalse($ad::restrictedMoveAllowed(2,1,'create',$ids,self::DOMAIN));
        self::assertFalse($ad::restrictedMoveAllowed(2,1,'transfer',$ids,self::DOMAIN));
        self::assertFalse($ad::restrictedMoveAllowed(2,1,'password_options',$ids,self::DOMAIN));
        self::assertFalse($ad::restrictedMoveAllowed(2,2,'move',$ids,self::DOMAIN));
        self::assertFalse($ad::restrictedMoveAllowed(2,3,'move',$ids,self::DOMAIN));
        $safety::invalidateMoves(2);
        self::assertNull($safety::movesForRun(2,25));
    }

    private function renameFixture(bool $ad=true): array
    {
        $this->campus(2);
        foreach ([1,2,3] as $id) DB::table('leerlingen')->where('id',$id)->update([
            'stamnummer'=>'S'.$id,'InformatInternNr'=>'I'.$id,'scannable_code'=>'11111111-2222-3333-4444-55555555555'.$id,'geboortedatum'=>'2012-01-02']);
        (require database_path('migrations/2026_12_17_120000_create_student_access_letters.php'))->up();
        Schema::create('meldingen',function(Blueprint $t){$t->id();$t->integer('leerlingid');});
        DB::table('meldingen')->insert(['id'=>10,'leerlingid'=>1]);
        DB::table('student_access_letters')->insert(['school_id'=>2,'student_id'=>1,'status'=>'mailed','confirmed_slots'=>3,'processed_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        if ($ad) {
            Schema::create('ad_sync_settings',function(Blueprint $t){$t->integer('school_id');$t->text('configuration');});
            DB::table('ad_sync_settings')->insert(['school_id'=>2,'configuration'=>json_encode($this->profile())]);
        }
        $row=fn($login,$id)=>['gebruikersnaam'=>$login,'voornaam'=>'Test','naam'=>'Pupil','geboortedatum'=>'2012-01-02','stamboeknummer'=>'S'.$id,'internnummer'=>'I'.$id,'scannableCode'=>'11111111-2222-3333-4444-55555555555'.$id];
        return ['A'=>[$row('stay.a',2)],'B'=>[$row('stay.b',3),$row('pupil.renamed',1)]];
    }
    private function renameDetails(): array
    {
        return ['pupil.renamed'=>['gebruikersnaam'=>'pupil.renamed','basisrol'=>'leerling','status'=>'actief']];
    }
    private function assertRenameBlocked(): void
    {
        $this->assertDatabaseHas('leerlingen',['id'=>1,'gebruikersnaam'=>'pupil.test','active'=>1]);
        $this->assertDatabaseMissing('leerlingen',['gebruikersnaam'=>'pupil.renamed']);
        $this->assertDatabaseHas('student_access_letters',['student_id'=>1,'status'=>'mailed','confirmed_slots'=>3]);
    }
    public function test_full_sync_automatically_repairs_verified_username_change_with_existing_ad_guid_and_history(): void
    {
        $classes=$this->renameFixture();
        $out=$this->sync($classes,['--skip-scancodes'=>false],0,$classes,$this->renameDetails());
        self::assertStringContainsString('created=0, updated=1',$out);
        self::assertStringContainsString('identifier_conflicts=0',$out);
        self::assertStringContainsString('scancodes_conflicts=0',$out);
        self::assertStringContainsString('renamed=1',$out);
        self::assertStringContainsString('1A → 1B',\App\Services\NightlyReportDetails::sync($out));
        self::assertStringContainsString('Gewijzigd: Klas, Gebruikersnaam',\App\Services\NightlyReportDetails::sync($out));
        self::assertFalse(\App\Support\StudentSyncSafety::hasWarning($out));
        $this->assertDatabaseHas('leerlingen',['id'=>1,'gebruikersnaam'=>'pupil.renamed','klasid'=>20,'active'=>1,'stamnummer'=>'S1','InformatInternNr'=>'I1']);
        $this->assertDatabaseHas('meldingen',['leerlingid'=>1]);
        $this->assertDatabaseHas('ad_student_links',['student_id'=>1,'school_id'=>2,'object_guid'=>self::GUID]);
        $this->assertDatabaseHas('student_access_letters',['student_id'=>1,'status'=>'mailed','confirmed_slots'=>3]);
        self::assertSame(3,DB::table('leerlingen')->count());
        self::assertSame(1,DB::table('student_access_letters')->count());
        self::assertSame('move',AdNightlyCandidates::operation($this->actions('A'),['ad_move'=>true,'ad_create'=>true]));
        self::assertStringContainsString('created=0, updated=0',$this->sync($classes,['--skip-scancodes'=>false]));
    }
    public function test_automatic_rename_reports_derived_email_change_without_addresses(): void
    {
        $classes=$this->renameFixture();
        DB::table('school_sync_settings')->where('school_id',2)->update(['student_email_domain'=>'example.test']);
        foreach (['pupil.test','stay.a','stay.b'] as $login) DB::table('leerlingen')->where('gebruikersnaam',$login)->update(['e-mailadres'=>$login.'@example.test']);
        $out=$this->sync($classes,['--skip-scancodes'=>false],0,$classes,$this->renameDetails());
        $report=\App\Services\NightlyReportDetails::sync($out);
        self::assertStringContainsString('Gewijzigd: Klas, Gebruikersnaam, E-mailadres',$report);
        self::assertStringNotContainsString('@example.test',$report);
        $this->assertDatabaseHas('leerlingen',['id'=>1,'e-mailadres'=>'pupil.renamed@example.test']);
    }

    public function test_rename_with_changed_name_or_birth_date_stays_for_review(): void
    {
        $classes=$this->renameFixture();
        foreach (['naam'=>'Changed','geboortedatum'=>'2012-01-03'] as $key=>$value) {
            $changed=$classes;$changed['B'][1][$key]=$value;
            $out=$this->sync($changed,['--skip-scancodes'=>false]);
            self::assertStringContainsString('renamed=0',$out);
            self::assertStringContainsString('identifier_conflicts=2',$out);
            $this->assertRenameBlocked();
        }
    }
    public function test_rename_with_no_ad_link_in_configured_school_stays_for_review(): void
    {
        $classes=$this->renameFixture();
        DB::table('ad_student_links')->where('student_id',1)->delete();
        $out=$this->sync($classes,['--skip-scancodes'=>false],0,$classes,$this->renameDetails());
        self::assertStringContainsString('renamed=0',$out);
        self::assertStringContainsString('identifier_conflicts=2',$out);
        $this->assertRenameBlocked();
    }
    public function test_rename_when_old_login_is_still_in_second_snapshot_is_blocked(): void
    {
        $classes=$this->renameFixture();
        $second=$classes;
        $second['A'][]=array_replace($classes['B'][1],['gebruikersnaam'=>'pupil.test']);
        $out=$this->sync($classes,['--skip-scancodes'=>false],0,$second,$this->renameDetails());
        self::assertStringContainsString('renamed=0',$out);
        $this->assertRenameBlocked();
    }
    public function test_rename_never_runs_with_partial_or_preview_import(): void
    {
        $classes=$this->renameFixture();
        foreach ([['--dry-run'=>true],['--only-class'=>'B'],['--limit'=>2]] as $options) {
            $out=$this->sync($classes,$options+['--skip-scancodes'=>false]);
            self::assertStringContainsString('renamed=0',$out);
            $this->assertRenameBlocked();
        }
        $failed=$classes;$failed['A']=null;
        $this->sync($failed,['--skip-scancodes'=>false],1);
        $this->assertRenameBlocked();
    }
    public function test_rename_with_existing_duplicate_is_not_automatically_merged(): void
    {
        $classes=$this->renameFixture();
        DB::table('leerlingen')->insert(['id'=>4,'schoolid'=>2,'klasid'=>20,'gebruikersnaam'=>'pupil.renamed','voornaam'=>'Test','naam'=>'Pupil','geboortedatum'=>'2012-01-02','active'=>1]);
        $out=$this->sync($classes,['--skip-scancodes'=>false]);
        self::assertStringContainsString('renamed=0',$out);
        $this->assertDatabaseHas('leerlingen',['id'=>1,'gebruikersnaam'=>'pupil.test','active'=>1]);
        $this->assertDatabaseHas('leerlingen',['id'=>4,'gebruikersnaam'=>'pupil.renamed']);
    }

    public function test_withdrawal_and_return_preserve_history_and_cancel_pending_archive(): void
    {
        $this->campus(2);
        $absent=['A'=>['stay.a'],'B'=>['stay.b']];
        self::assertStringContainsString('deactivated=1',$this->sync($absent));
        $this->assertDatabaseHas('leerlingen',['id'=>1,'active'=>0,'scannable_code'=>'qr-1']);
        self::assertNull(app(ExternalPortalAccess::class)->student('pupil.test','leerling',1));
        self::assertSame([2,3],AdStudentPreview::students()->pluck('id')->all());
        $observe=fn($date)=>AdDeparture::observe($this->profile(),$this->directory(),$date);
        $observe('2026-12-18');
        self::assertSame(1,$observe('2026-12-18')[0]->observations);
        self::assertSame(2,$observe('2026-12-19')[0]->observations);
        self::assertSame(1,$observe('2026-12-21')[0]->observations);
        for ($i=22;$i<=28;$i++) {
            $row=$observe("2026-12-$i")[0];
            self::assertSame($i===28,AdDeparture::waitingPeriodPassed($row,'2026-12-'.($i-7),7));
        }
        self::assertStringContainsString('reactivated=1',$this->sync(['A'=>['stay.a'],'B'=>['stay.b','pupil.test']]));
        self::assertSame([],$observe('2026-12-29'));
        $this->assertDatabaseHas('ad_departure_tracking',['student_id'=>1,'status'=>'cancelled']);
        $this->assertDatabaseHas('leerlingen',['id'=>1,'active'=>1,'klasid'=>20]);
        $this->assertDatabaseHas('ad_student_links',['student_id'=>1,'object_guid'=>self::GUID]);
    }

    public function test_ambiguous_identity_across_campuses_stops_automatic_ad_archive(): void
    {
        $this->campus(1);
        DB::table('leerlingen')->insert(['id'=>4,'schoolid'=>2,'klasid'=>30,'gebruikersnaam'=>'pupil.test',
            'voornaam'=>'Other','naam'=>'Campus']);
        $this->sync(['A'=>['stay.a'],'B'=>['stay.b']]);
        $this->assertDatabaseHas('leerlingen',['id'=>4,'schoolid'=>2,'active'=>1]);
        $this->assertDatabaseHas('leerlingen',['id'=>1,'schoolid'=>1,'active'=>0]);
        self::assertSame([],AdDeparture::observe($this->profile(),$this->directory(),'2026-12-18'));
        self::assertSame(0,DB::table('ad_departure_tracking')->count());
    }
}
