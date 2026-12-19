<?php

namespace Tests\Feature;

use App\Services\{SchoolContext,StudentAccessLetters,StudentAccessLetterCodes,SentItemLog,SchoolAudit};
use Illuminate\Support\Facades\{Cache,Crypt,DB,Schema,Storage};
use Tests\TestCase;

final class StudentAccessLettersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','database.connections.sqlite.url'=>null]);
        DB::purge('sqlite');
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        (require database_path('migrations/2026_12_16_190000_create_school_connections.php'))->up();
        (require database_path('migrations/2026_12_17_120000_create_student_access_letters.php'))->up();
        app(SchoolContext::class)->bind(2);
    }

    public function test_main_account_password_route_is_post_only_and_blocks_nonproduction_writes(): void
    {
        $route=app('router')->getRoutes()->getByName('beheer.coaccounts.main.reset');
        self::assertSame(['POST'],$route->methods());
        $context=new SchoolContext(); $context->bind(1);
        $this->app->instance(SchoolContext::class,$context);
        config(['portal_tenancy.local_demo'=>false]);
        $request=\Illuminate\Http\Request::create('/beheer/co-accounts/8/hoofdaccount/wachtwoord','POST',[
            'password'=>'FixtureOnly9074','password_confirmation'=>'FixtureOnly9074','confirm'=>'1',
        ]);
        $request->setLaravelSession(new \Illuminate\Session\Store('test',new \Illuminate\Session\ArraySessionHandler(120)));
        $access=\Mockery::mock(\App\Services\LibraryAccess::class);
        $access->shouldReceive('staffId')->with($request)->andReturn(1);
        $access->shouldReceive('role')->with($request)->andReturn('ict_coordinator');
        $access->shouldReceive('requirePermission')->with($request,'beheer.coaccounts.view')->once();
        $access->shouldReceive('requirePermission')->with($request,'beheer.coaccounts.password.reset')->once();
        $soap=\Mockery::mock(\App\Services\SmartschoolSoap::class);
        $soap->shouldNotReceive('setAccessLetterPassword');
        $this->app->instance(\App\Services\SmartschoolSoap::class,$soap);
        try {
            app(\App\Http\Controllers\CoAccountController::class)->resetMainPassword($request,$access,8);
            self::fail('A password write must not run outside production.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            self::assertSame(403,$e->getStatusCode());
        }
    }

    public function test_new_account_log_records_only_school_local_id_and_action(): void
    {
        $logger=\Mockery::mock(\Psr\Log\LoggerInterface::class);
        $logger->shouldReceive('info')->once()->with('portal_activity',[
            'school_id'=>2,'kind'=>'new_accounts','event'=>'Hoofdaccount: wachtwoord ingesteld',
            'actor'=>'42','type'=>'Smartschool','status'=>200,
        ]);
        \Illuminate\Support\Facades\Log::shouldReceive('build')->once()->with(\Mockery::on(
            fn(array $config)=>$config['driver']==='daily' && str_ends_with($config['path'],'portal-activity-school-2.log')
        ))->andReturn($logger);
        \App\Services\PortalActivityLog::newAccount(42,'Hoofdaccount: wachtwoord ingesteld','Smartschool',200);
    }

    public function test_campus_template_and_defaults_are_school_scoped(): void
    {
        self::assertSame('tichelrij',StudentAccessLetters::letterTemplate());
        self::assertSame('Tom Bronckaers',StudentAccessLetters::settings()['signer']);
        self::assertFalse(StudentAccessLetters::settings()['auto_new']);
        self::assertSame('',StudentAccessLetters::settings()['recipient']);
        $context=new SchoolContext();
        $context->bind(1);
        $this->app->instance(SchoolContext::class,$context);
        self::assertSame('speelhof',StudentAccessLetters::letterTemplate());
        self::assertSame('Smartschoolbeheer',StudentAccessLetters::settings()['signer']);
    }

    public function test_new_imports_only_register_for_review_and_are_school_scoped(): void
    {
        StudentAccessLetters::trackNew(8);
        self::assertNull(StudentAccessLetters::status(8));
        foreach ([1,2] as $school) {
            DB::table('school_connections')->insert(['school_id'=>$school,'kind'=>'student_letters','updated_by'=>1,
                'payload'=>Crypt::encryptString(json_encode(['school'=>$school,'kind'=>'student_letters','values'=>['track_new'=>true,'recipient'=>'test'.$school.'@example.invalid']]))]);
        }
        StudentAccessLetters::trackNew(8);
        StudentAccessLetters::trackNew(8);
        self::assertSame(1,DB::table('student_access_letters')->count());
        self::assertSame(2,(int)StudentAccessLetters::status(8)->school_id);
        self::assertSame('review',StudentAccessLetters::status(8)->status);
        self::assertSame('test2@example.invalid',StudentAccessLetters::settings()['recipient']);
        self::assertSame(0,(int)StudentAccessLetters::status(8)->confirmed_slots);
    }

    public function test_password_writes_are_blocked_in_test_environment(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Aanmeldbrieven zijn niet vrijgegeven.');
        StudentAccessLetters::issue(8,'all',true,1);
    }

    public function test_print_email_contains_pupil_details_and_four_excel_columns(): void
    {
        $student=(object)['gebruikersnaam'=>'emma.voorbeeld','voornaam'=>'Emma','naam'=>'Voorbeeld','klasnaam'=>'7 ZK'];
        $mail=StudentAccessLetters::mailMessage($student,'Testschool | Campus B','all','print@example.invalid',[
            'Smartschool-leerling.pdf'=>'fixture student PDF',
            'Smartschool-co-accounts.pdf'=>'fixture parent PDF',
        ]);
        self::assertSame('print@example.invalid',$mail->getTo()[0]->getAddress());
        self::assertStringContainsString('7 ZK · Voorbeeld · Emma · emma.voorbeeld',$mail->getSubject());
        $body=$mail->getTextBody();
        self::assertStringContainsString('Campus: Testschool | Campus B',$body);
        self::assertStringContainsString('Accounts: Leerling en beide co-accounts (3 accounts)',$body);
        self::assertStringContainsString('PDF-bijlagen: 2',$body);
        self::assertStringContainsString('Controleer of de leerling al in de laptoplijst staat.',$body);
        self::assertStringContainsString("Klas: 7 ZK\nNaam: Voorbeeld\nVoornaam: Emma\nGebruikersnaam: emma.voorbeeld",$body);
        self::assertStringEndsWith("7 ZK\tVoorbeeld\tEmma\temma.voorbeeld",$body);
        self::assertStringContainsString("Klas | Naam | Voornaam | Gebruikersnaam",$body);
        self::assertStringContainsString("Klas · Naam · Voornaam · Gebruikersnaam",$mail->getHtmlBody());
        self::assertStringContainsString('Laptoplijst',$mail->getHtmlBody());
        self::assertSame(2,count($mail->getAttachments()));
        self::assertStringNotContainsString('fixture student PDF',$body);
        self::assertStringNotContainsString('fixture parent PDF',$mail->getHtmlBody());
    }

    public function test_speelhof_laptop_list_uses_username_first_without_changing_email_details(): void
    {
        $context=new SchoolContext(); $context->bind(1);
        $this->app->instance(SchoolContext::class,$context);
        $student=(object)['gebruikersnaam'=>'emma.voorbeeld','voornaam'=>'Emma','naam'=>'Voorbeeld','klasnaam'=>'7 ZK'];
        $mail=StudentAccessLetters::mailMessage($student,'Campus Speelhof','all','print@example.invalid',[]);
        self::assertStringContainsString('7 ZK · Voorbeeld · Emma · emma.voorbeeld',$mail->getSubject());
        self::assertStringContainsString("Klas: 7 ZK\nNaam: Voorbeeld\nVoornaam: Emma\nGebruikersnaam: emma.voorbeeld",$mail->getTextBody());
        self::assertStringContainsString('Gebruikersnaam | Voornaam | Naam | Klas- of groepsnaam',$mail->getTextBody());
        self::assertStringEndsWith("emma.voorbeeld\tEmma\tVoorbeeld\t7 ZK",$mail->getTextBody());
        self::assertStringContainsString('Gebruikersnaam · Voornaam · Naam · Klas- of groepsnaam',$mail->getHtmlBody());
        self::assertMatchesRegularExpression('/>emma\.voorbeeld<\/td><td[^>]*>Emma<\/td><td[^>]*>Voorbeeld<\/td><td[^>]*>7 ZK<\/td>/',$mail->getHtmlBody());
    }

    public function test_credential_mail_audit_is_school_scoped_and_contains_no_credentials(): void
    {
        Schema::create('portal_sent_items',function($table){
            $table->id(); $table->unsignedBigInteger('school_id');
            foreach (['channel','source','recipient','status'] as $field) $table->string($field);
            foreach (['sender','recipient_type','subject','error_message'] as $field) $table->text($field)->nullable();
            $table->integer('coaccount')->nullable(); $table->timestamp('created_at')->nullable();
        });
        $student=(object)['gebruikersnaam'=>'test.leerling','voornaam'=>'Test','naam'=>'Leerling','klasnaam'=>'1 A'];
        $mail=StudentAccessLetters::mailMessage($student,'Campus Test','all','print@example.invalid',[
            'Smartschool-leerling.pdf'=>'SECRET-FIXTURE-PASSWORD',
            'Smartschool-co-account-1.pdf'=>'SECRET-FIXTURE-PARENT1',
            'Smartschool-co-account-2.pdf'=>'SECRET-FIXTURE-PARENT2',
        ])->from('sender@example.invalid');
        app(SentItemLog::class)->recordCredentialLetter($mail,true);
        $row=SchoolAudit::table('portal_sent_items')->first();
        self::assertSame(2,(int)$row->school_id);
        self::assertSame('email',$row->channel);
        self::assertSame('Smartschool-aanmeldbrieven',$row->source);
        self::assertSame('print@example.invalid',$row->recipient);
        self::assertSame('sender@example.invalid',$row->sender);
        self::assertSame($mail->getSubject(),$row->subject);
        self::assertSame('to',$row->recipient_type);
        self::assertSame('sent',$row->status);
        self::assertNull($row->error_message);
        self::assertSame(1,SchoolAudit::table('portal_sent_items')->count());

        $context=new SchoolContext(); $context->bind(1);
        $this->app->instance(SchoolContext::class,$context);
        self::assertSame(0,SchoolAudit::table('portal_sent_items')->count());
        app(SentItemLog::class)->recordCredentialLetter($mail,false);
        $failed=SchoolAudit::table('portal_sent_items')->first();
        self::assertSame(1,(int)$failed->school_id);
        self::assertSame('failed',$failed->status);
        self::assertSame('SMTP-verzending niet bevestigd. Controleer de afdrukmailbox.',$failed->error_message);
        self::assertStringNotContainsString('SECRET-FIXTURE',json_encode(DB::table('portal_sent_items')->get(),JSON_THROW_ON_ERROR));
        self::assertSame(2,DB::table('portal_sent_items')->count());
    }

    public function test_print_email_escapes_html_and_preserves_four_spreadsheet_fields(): void
    {
        $student=(object)['gebruikersnaam'=>'voorbeeld.test','voornaam'=>"Voor\nbeeld",'naam'=>'<Test>','klasnaam'=>"=1+1\tA"];
        $mail=StudentAccessLetters::mailMessage($student,'Campus & school','parents','print@example.invalid',[
            'Smartschool-co-accounts.pdf'=>'fixture',
        ]);
        self::assertStringContainsString('Co-account 1 en 2 (2 accounts)',$mail->getTextBody());
        self::assertStringEndsWith("'=1+1 A\t<Test>\tVoor beeld\tvoorbeeld.test",$mail->getTextBody());
        self::assertStringContainsString('&lt;Test&gt;',$mail->getHtmlBody());
        self::assertStringContainsString('Campus &amp; school',$mail->getHtmlBody());
        self::assertStringNotContainsString('<Test>',$mail->getHtmlBody());
        self::assertSame(1,count($mail->getAttachments()));
    }

    public function test_automatic_baseline_is_opt_in_scope_specific_and_does_not_run_in_tests(): void
    {
        self::assertSame('disabled',StudentAccessLetters::prepareAutomaticBatch(['a']));
        foreach ([1,2] as $school) {
            DB::table('school_connections')->insert(['school_id'=>$school,'kind'=>'student_letters','updated_by'=>1,
                'payload'=>Crypt::encryptString(json_encode(['school'=>$school,'kind'=>'student_letters','values'=>[
                    'track_new'=>true,'auto_new'=>true,'auto_generation'=>'test-generation','recipient'=>'test@example.invalid',
                ]]))]);
        }
        self::assertFalse(StudentAccessLetters::automaticReady(['a','b']));
        self::assertSame(0,StudentAccessLetters::automaticBatch([8],['a','b'])['sent']);
        self::assertFalse(StudentAccessLetters::automaticReady(['a','b']));
        self::assertSame('baseline',StudentAccessLetters::prepareAutomaticBatch(['a','b']));
        self::assertTrue(StudentAccessLetters::automaticReady(['b','a']));
        self::assertSame('ready',StudentAccessLetters::prepareAutomaticBatch(['b','a']));
        self::assertFalse(StudentAccessLetters::automaticReady(['a','c']));
        $key='student-letters-baseline:1:'.hash('sha256','test-generation|'.json_encode(['a','b']));
        self::assertNull(Cache::get($key));
    }

    public function test_automation_excludes_previously_used_or_unconfirmed_account_slots(): void
    {
        $details=['last_successful_login'=>null,'last_successful_login_coaccount1'=>'','last_successful_login_coaccount2'=>null];
        self::assertTrue(StudentAccessLetters::unusedAccounts($details));
        foreach (array_keys($details) as $key) {
            $copy=$details; unset($copy[$key]);
            self::assertFalse(StudentAccessLetters::unusedAccounts($copy));
            $copy=$details; $copy[$key]='2026-09-01 09:00:00';
            self::assertFalse(StudentAccessLetters::unusedAccounts($copy));
        }
        self::assertFalse(StudentAccessLetters::unusedAccounts($details+['isAuthenticatorAppEnabled'=>true]));
        self::assertFalse(StudentAccessLetters::unusedAccounts($details+['email_coaccount2_isVerified'=>'1']));
    }

    public function test_first_two_free_coaccounts_can_be_selected_for_activation(): void
    {
        $details=['status1'=>'niet actief','status2'=>'niet actief','status3'=>'niet actief',
            'type_coaccount1'=>0,'type_coaccount2'=>'0','last_successful_login_coaccount1'=>null,'last_successful_login_coaccount2'=>''];
        self::assertSame([1,2],StudentAccessLetters::coAccountsToActivate($details,[0,1,2],true,true));
        self::assertSame([1,2],StudentAccessLetters::coAccountsToActivate($details,[1,2],true));
        self::assertSame([],StudentAccessLetters::coAccountsToActivate($details,[0],false));
        self::assertFalse(StudentAccessLetters::freeCoAccount($details,3));
        $active=array_replace($details,['status1'=>'actief','status2'=>'actief']);
        self::assertSame([],StudentAccessLetters::coAccountsToActivate($active,[0,1,2],false));
        $missing=$details; unset($missing['last_successful_login_coaccount1']);
        self::assertTrue(StudentAccessLetters::freeCoAccount($missing,1));
        self::assertFalse(StudentAccessLetters::freeCoAccount($missing,1,true));
        foreach ([
            ['voornaam_coaccount1'=>'Test'],['naam_coaccount1'=>'Ouder'],
            ['type_coaccount1'=>'Vader'],['email_coaccount1'=>'parent@example.invalid'],
            ['mobielnummer_coaccount1'=>'0123456789'],['telefoonnummer_coaccount1'=>'0123456789'],
            ['last_successful_login_coaccount1'=>'2026-09-01 09:00:00'],
            ['email_coaccount1_isVerified'=>true],['authenticator_app_enabled1'=>true],
            ['yubikey_enabled1'=>'1'],['wettelijkverantwoordelijke_coaccount1'=>true],
            ['status1'=>'geblokkeerd'],['naam_coaccount1'=>['unexpected']],
        ] as $blocked) {
            self::assertFalse(StudentAccessLetters::freeCoAccount(array_replace($details,$blocked),1));
        }
        try {
            StudentAccessLetters::coAccountsToActivate($details,[1,2],false);
            self::fail('Activation without authorization accepted.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Co-account 1',$e->getMessage());
        }
        $blocked=array_replace($details,['naam_coaccount2'=>'Existing parent']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Co-account 2');
        StudentAccessLetters::coAccountsToActivate($blocked,[0,1,2],true);
    }

    public function test_automatic_free_account_activation_requires_minor_and_no_contact_warning(): void
    {
        $birth=now('Europe/Brussels')->subYears(12)->toDateString();
        $student=(object)['geboortedatum'=>$birth];
        $details=['geboortedatum'=>$birth];
        self::assertTrue(StudentAccessLetters::automaticFreeAccountAllowed($student,$details));
        self::assertFalse(StudentAccessLetters::automaticFreeAccountAllowed($student,[]));
        self::assertFalse(StudentAccessLetters::automaticFreeAccountAllowed($student,['geboortedatum'=>now()->subYears(19)->toDateString()]));
        self::assertFalse(StudentAccessLetters::automaticFreeAccountAllowed((object)[],$details));
        self::assertFalse(StudentAccessLetters::automaticFreeAccountAllowed($student,$details+['Overige'=>'Check restrictions']));
        self::assertFalse(StudentAccessLetters::automaticFreeAccountAllowed($student,$details+['informat_comm_1_comment'=>'Check restrictions']));
    }

    public function test_automatic_candidate_excludes_cross_campus_history_and_prior_letter_status(): void
    {
        Schema::create('leerlingen',function($table){
            $table->id(); $table->integer('schoolid'); $table->integer('active');
            $table->string('gebruikersnaam'); $table->string('voornaam'); $table->string('naam');
            $table->string('stamnummer')->nullable(); $table->string('InformatInternNr')->nullable();
        });
        DB::table('school_connections')->insert(['school_id'=>2,'kind'=>'student_letters','updated_by'=>1,
            'payload'=>Crypt::encryptString(json_encode(['school'=>2,'kind'=>'student_letters','values'=>['track_new'=>true]]))]);
        DB::table('leerlingen')->insert(['id'=>8,'schoolid'=>2,'active'=>1,'gebruikersnaam'=>'test.leerling','voornaam'=>'Test','naam'=>'Leerling','stamnummer'=>'123','InformatInternNr'=>'456']);
        self::assertTrue(StudentAccessLetters::trackNew(8));
        self::assertFalse(StudentAccessLetters::trackNew(8));
        self::assertFalse(StudentAccessLetters::automaticCandidate(8));
        StudentAccessLetters::enqueue([8]);
        self::assertTrue(StudentAccessLetters::automaticCandidate(8));
        DB::table('leerlingen')->insert(['id'=>9,'schoolid'=>1,'active'=>0,'gebruikersnaam'=>'TEST.LEERLING','voornaam'=>'Test','naam'=>'Leerling','stamnummer'=>'987']);
        self::assertFalse(StudentAccessLetters::automaticCandidate(8));
        self::assertStringContainsString('Gebruikersnaam',StudentAccessLetters::automaticCandidateRejection(8));
        DB::table('leerlingen')->where('id',9)->update(['gebruikersnaam'=>'ander','voornaam'=>'Test','naam'=>'Leerling']);
        self::assertStringContainsString('Volledige naam',StudentAccessLetters::automaticCandidateRejection(8));
        DB::table('leerlingen')->where('id',9)->update(['voornaam'=>'Ander','naam'=>'Account','stamnummer'=>'123','InformatInternNr'=>'456']);
        // The same administrative numbers at a different campus do not prove an existing identity.
        self::assertTrue(StudentAccessLetters::automaticCandidate(8));
        DB::table('leerlingen')->where('id',9)->update(['schoolid'=>2]);
        self::assertSame('Stamnummer komt al voor binnen deze campus',StudentAccessLetters::automaticCandidateRejection(8));
        DB::table('leerlingen')->where('id',9)->update(['stamnummer'=>'987']);
        self::assertSame('Informat-internnummer komt al voor binnen deze campus',StudentAccessLetters::automaticCandidateRejection(8));
        DB::table('leerlingen')->where('id',9)->delete();
        foreach (['started','mailed','downloaded','unconfirmed','skipped'] as $status) {
            DB::table('student_access_letters')->where('school_id',2)->where('student_id',8)->update(['status'=>$status]);
            self::assertFalse(StudentAccessLetters::automaticCandidate(8));
        }
    }

    public function test_queue_is_persistent_school_scoped_and_limited_per_run(): void
    {
        Schema::create('leerlingen',function($table){$table->id();$table->integer('schoolid');});
        $now=now();
        for ($i=1;$i<=13;$i++) {
            DB::table('leerlingen')->insert(['id'=>$i,'schoolid'=>2]);
            DB::table('student_access_letters')->insert(['school_id'=>2,'student_id'=>$i,'status'=>'review','created_at'=>$now,'updated_at'=>$now]);
        }
        DB::table('leerlingen')->insert(['id'=>14,'schoolid'=>2]);
        DB::table('student_access_letters')->insert(['school_id'=>1,'student_id'=>99,'status'=>'queued','created_at'=>$now,'updated_at'=>$now]);
        StudentAccessLetters::registerExisting();
        self::assertSame('existing',StudentAccessLetters::status(14)->status);
        self::assertSame('review',StudentAccessLetters::status(13)->status);
        StudentAccessLetters::enqueue(range(1,12));
        self::assertSame(range(1,10),array_map('intval',StudentAccessLetters::queuedIds()));
        DB::table('student_access_letters')->where('school_id',2)->whereIn('student_id',range(1,10))->update(['status'=>'mailed']);
        self::assertSame([11,12],array_map('intval',StudentAccessLetters::queuedIds()));
        StudentAccessLetters::enqueue(range(1,12));
        self::assertSame([11,12],array_map('intval',StudentAccessLetters::queuedIds()));
        self::assertSame('review',StudentAccessLetters::status(13)->status);
    }

    public function test_conflicts_quarantine_only_affected_new_and_queued_registrations(): void
    {
        foreach ([[2,1,'review'],[2,2,'queued'],[2,3,'review'],[1,2,'queued']] as [$school,$id,$status]) {
            DB::table('student_access_letters')->insert(['school_id'=>$school,'student_id'=>$id,'status'=>$status,'created_at'=>now(),'updated_at'=>now()]);
        }
        StudentAccessLetters::enqueue([1,3],[1,2]);
        self::assertSame('review',StudentAccessLetters::status(1)->status);
        self::assertSame('review',StudentAccessLetters::status(2)->status);
        self::assertSame('queued',StudentAccessLetters::status(3)->status);
        self::assertSame('queued',DB::table('student_access_letters')->where('school_id',1)->where('student_id',2)->value('status'));
    }

    public function test_temporary_codes_are_encrypted_bound_and_expire_without_resets(): void
    {
        Storage::fake('local');
        $passwords=[0=>'Example123',1=>'Example456',2=>'Example789'];
        $status=(object)['school_id'=>2,'student_id'=>8,'scope'=>'all','status'=>'mailed','confirmed_slots'=>3];
        StudentAccessLetterCodes::save(8,'example.student','all',$passwords);
        $path='student-access-codes/2/8.enc';
        $disk=Storage::disk('local');
        self::assertStringNotContainsString($passwords[0],$disk->get($path));
        self::assertSame($passwords,StudentAccessLetterCodes::read(8,'example.student',$status));
        self::assertNull(StudentAccessLetterCodes::read(8,'other.student',$status));
        $status->confirmed_slots=2;
        self::assertNull(StudentAccessLetterCodes::read(8,'example.student',$status));
        $status->confirmed_slots=3;
        $status->school_id=1;
        self::assertNull(StudentAccessLetterCodes::read(8,'example.student',$status));
        $status->school_id=2;
        $status->scope='student';
        self::assertNull(StudentAccessLetterCodes::read(8,'example.student',$status));
        $status->scope='all';
        StudentAccessLetterCodes::forget(8);
        self::assertFalse($disk->exists($path));
        StudentAccessLetterCodes::save(8,'example.student','all',$passwords);
        $this->travel(15)->days();
        self::assertNull(StudentAccessLetterCodes::read(8,'example.student',$status));
        StudentAccessLetterCodes::prune();
        self::assertFalse($disk->exists($path));
        $this->travelBack();
    }
}
