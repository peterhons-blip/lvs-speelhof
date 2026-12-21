<?php

namespace Tests\Feature;

use App\Console\Commands\RunScheduledTask;
use App\Services\SchoolContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Artisan,DB,Schema,Http,Mail};
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

final class BackgroundTaskSafetyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null,'portal_tenancy.enabled'=>true,
            'portal_tenancy.local_demo'=>false,'mail.default'=>'array','cache.default'=>'array',
        ]);
        DB::purge('sqlite');
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        Http::preventStrayRequests();Mail::fake();
        Schema::create('scheduled_task_runs',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('school_id');$t->string('task_key');$t->string('status');
            $t->timestamp('started_at');$t->timestamp('finished_at')->nullable();$t->text('summary')->nullable();$t->timestamps();
        });
    }

    private function runTask(string $task,int $school=1): int
    {
        $command=new RunScheduledTask();
        $command->setLaravel($this->app);
        return (new CommandTester($command))->execute(['task'=>$task,'--schoolid'=>$school]);
    }

    private function syncTables(): void
    {
        foreach (['smartschool_sync_runs','smartschool_staff_sync_runs'] as $table) {
            Schema::create($table,function(Blueprint $t){
                $t->id();$t->integer('school_id');$t->string('status');$t->string('summary')->nullable();
                $t->boolean('refresh_scancodes')->default(false);$t->boolean('apply_changes')->default(false);
                $t->string('requested_by')->nullable();$t->timestamp('started_at')->nullable();
                $t->timestamp('finished_at')->nullable();$t->timestamps();
            });
        }
    }

    public function test_duplicate_worker_delivery_and_late_failure_preserve_final_results(): void
    {
        $this->syncTables();
        Artisan::shouldReceive('call')->once()->with('smartschool:sync-leerlingen',['--schoolid'=>1])->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('smartschool:sync-personeel',['--schoolid'=>1])->andReturn(0);
        Artisan::shouldReceive('output')->twice()->andReturn(
            "Klaar. Processed=8, identifier_conflicts=1, failed_classes=0\nSYNC_ACCOUNT_CREATED: private-test",
            'Nieuw: 0 | Bijwerken: 1 | Uitschakelen: 0');
        foreach ([
            ['smartschool_sync_runs',new \App\Jobs\RunSmartschoolStudentSync(1,1),'warning'],
            ['smartschool_staff_sync_runs',new \App\Jobs\RunSmartschoolStaffSync(1,1),'completed'],
        ] as [$table,$job,$expected]) {
            DB::table($table)->insert(['school_id'=>1,'status'=>'waiting']);
            $job->handle();
            $job->handle();
            $job->failed(new \RuntimeException('late failure'));
            $row=DB::table($table)->first();
            self::assertSame($expected,$row->status);
            self::assertStringNotContainsString('private-test',$row->summary);
        }
    }

    public function test_failed_worker_preserves_other_campus_and_hides_exception_details(): void
    {
        $this->syncTables();
        foreach ([
            'smartschool_sync_runs'=>\App\Jobs\RunSmartschoolStudentSync::class,
            'smartschool_staff_sync_runs'=>\App\Jobs\RunSmartschoolStaffSync::class,
        ] as $table=>$type) {
            DB::table($table)->insert(['school_id'=>2,'status'=>'running']);
            $error=new \RuntimeException('private-test');
            (new $type(1,1))->failed($error);
            self::assertSame('running',DB::table($table)->value('status'));
            (new $type(1,2))->failed($error);
            $row=DB::table($table)->first();
            self::assertSame('failed',$row->status);
            self::assertNotNull($row->finished_at);
            self::assertStringNotContainsString('private-test',$row->summary);
        }
    }

    public function test_manual_student_sync_respects_lock_and_only_queues_once(): void
    {
        $this->syncTables();
        Schema::create('leerlingen',fn(Blueprint $t)=>$t->string('scannable_code'));
        \Illuminate\Support\Facades\Queue::fake();
        $access=\Mockery::mock(\App\Services\LibraryAccess::class);
        $access->shouldReceive('requirePermission')->times(3);
        $access->shouldReceive('username')->once()->andReturn('test');
        $controller=new \App\Http\Controllers\SmartschoolStudentSyncController();
        $request=\Illuminate\Http\Request::create('/','POST',['confirm_sync'=>'1']);
        $lock=\Illuminate\Support\Facades\Cache::lock('smartschool:sync-leerlingen:school:1',60);
        self::assertTrue($lock->get());
        try {
            $controller->start($request,$access);
            self::assertSame(0,DB::table('smartschool_sync_runs')->count());
        } finally { $lock->release(); }
        DB::table('smartschool_sync_runs')->insert(['school_id'=>2,'status'=>'running']);
        $controller->start($request,$access);
        $controller->start($request,$access);
        self::assertSame(1,DB::table('smartschool_sync_runs')->where('school_id',1)->count());
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\RunSmartschoolStudentSync::class,1);
    }

    public function test_uncertain_and_successful_adult_actions_are_never_sent_twice(): void
    {
        Schema::create('birthday_18_actions',function(Blueprint $t){
            $t->id();$t->integer('school_id');$t->integer('student_id');$t->date('target_date');
            $t->string('action_key');$t->string('recipient');$t->string('status');$t->text('error_message')->nullable();
            $t->timestamps();$t->unique(['school_id','student_id','target_date','action_key']);
        });
        $actions=new \App\Services\Birthday18Actions();
        foreach ([true,false] as $success) {
            $calls=0;
            $callback=function() use (&$calls,$success) {
                $calls++;
                if (!$success) throw new \RuntimeException('Simulated timeout');
            };
            $key=$success?'confirmed':'timeout';
            foreach ([1,1,2] as $school) {
                self::assertSame($success && $school===1,$actions->run($school,10,'2026-12-18',$key,'fixture',$callback));
            }
            self::assertSame(1,$calls);
        }
        Mail::assertNothingSent();Http::assertNothingSent();
    }

    public function test_ad_scope_separates_years_archives_and_domains(): void
    {
        Schema::create('ad_sync_settings',function(Blueprint $t){$t->integer('school_id');$t->text('configuration');});
        $scope=\App\Services\AdSchoolScope::class;
        $first=['domain'=>'ad.example.org','server'=>'dc.example.org','upn_suffix'=>'example.org','years'=>[3,4],
            'student_ou'=>'OU=Pupils,DC=ad,DC=example,DC=org','group_ou'=>'OU=Groups,DC=ad,DC=example,DC=org'];
        DB::table('ad_sync_settings')->insert(['school_id'=>1,'configuration'=>json_encode($first)]);
        $next=array_replace($first,['years'=>[1,2]]);
        $scope::validate($next,2);
        self::assertSame('', $scope::defaults(2)['server']);
        foreach ([['years'=>[2,3]],['archive_ou'=>'OU=3de,'.$first['student_ou']],
            ['server'=>'dc.other.example.org'],['group_ou'=>'OU=4de,'.$first['student_ou']]] as $change) {
            try {
                $scope::validate(array_replace($next,$change),2);
                self::fail('Unsafe AD scope accepted');
            } catch (\Illuminate\Validation\ValidationException $e) {
                self::assertArrayHasKey('ad',$e->errors());
            }
        }
    }

    public function test_student_sync_exception_stays_failed_and_does_not_trigger_a_second_call(): void
    {
        Artisan::shouldReceive('call')->once()->with('smartschool:sync-leerlingen',['--schoolid'=>1])
            ->andThrow(new \RuntimeException('private-test'));
        self::assertSame(1,$this->runTask('student_sync'));
        self::assertSame(1,$this->runTask('student_sync'));
        $row=DB::table('scheduled_task_runs')->sole();
        self::assertSame('failed',$row->status);
        self::assertNotNull($row->finished_at);
        self::assertStringNotContainsString('private-test',$row->summary);
    }

    public function test_secondary_class_links_and_ad_are_independent_of_primary_runs_and_release(): void
    {
        config(['portal_tenancy.central'=>true]);
        Schema::create('school_portal_settings',function(Blueprint $t){
            $t->integer('school_id');$t->string('smartschool_host');
        });
        Schema::create('school_releases',function(Blueprint $t){
            $t->integer('school_id');$t->string('smartschool_host');$t->string('mode');
            $t->boolean('jobs_enabled');$t->boolean('sync_enabled');$t->boolean('messages_enabled');
        });
        Schema::create('school_task_settings',function(Blueprint $t){
            $t->integer('school_id');$t->string('task_key');$t->boolean('enabled');
        });
        Schema::create('nightly_report_settings',function(Blueprint $t){
            $t->integer('school_id');$t->boolean('ad_enabled');
        });
        $school=['school_id'=>2,'smartschool_host'=>'test-b.smartschool.be'];
        DB::table('school_portal_settings')->insert($school);
        DB::table('school_releases')->insert($school+['mode'=>'active','jobs_enabled'=>1,'sync_enabled'=>0,'messages_enabled'=>0]);
        DB::table('school_task_settings')->insert(['school_id'=>2,'task_key'=>'class_staff_sync','enabled'=>1]);
        DB::table('nightly_report_settings')->insert(['school_id'=>2,'ad_enabled'=>1]);
        foreach (['class_staff_sync','ad_sync'] as $task) {
            DB::table('scheduled_task_runs')->insert(['school_id'=>1,'task_key'=>$task,'status'=>'completed',
                'started_at'=>now(),'finished_at'=>now(),'summary'=>'Primary']);
        }
        // Only the scheduling gate sees production. All child commands are mocked.
        Artisan::shouldReceive('call')->once()->withArgs(fn($name,$args)=>
            $name==='smartschool:sync-klaskoppelingen' && $args==['--apply'=>true,'--schoolid'=>2])->andReturn(0);
        Artisan::shouldReceive('call')->once()->with('ad:nightly-preview',['--schoolid'=>2])->andReturn(1);
        Artisan::shouldReceive('output')->twice()->andReturn(
            "Leerkrachten: 23 koppelingen opgeslagen.\nKlastitularissen: 7 koppelingen opgeslagen.\n"
            .'CLASS_LINK_REPORT: {"kind":"teacher","report":{"counts":{"added":1,"removed":0,"changed":0},"groups":{"added":["Test Leerkracht — 1A · vakken: Frans"],"removed":[],"changed":[]}}}',
            "AD_STOP=technical\nprivate-test\nAD_APPLY aangemaakt=0 klas=0 opties=0 structuur=0 mislukt=1 overgeslagen=0");
        $this->app->instance('env','production');
        try {
            self::assertSame(1,$this->runTask('class_staff_sync',2));
            self::assertSame(1,$this->runTask('ad_sync',2));
            self::assertSame(0,DB::table('scheduled_task_runs')->where('school_id',2)->count());
            DB::table('school_releases')->where('school_id',2)->update(['sync_enabled'=>1]);
            self::assertSame(0,$this->runTask('class_staff_sync',2));
            self::assertSame(1,$this->runTask('ad_sync',2));
            self::assertSame(1,$this->runTask('ad_sync',2));
        } finally { $this->app->instance('env','testing'); }
        $rows=DB::table('scheduled_task_runs')->where('school_id',2)->get()->keyBy('task_key');
        self::assertSame('completed',$rows['class_staff_sync']->status);
        self::assertStringContainsString('Klastitularissen: 7',$rows['class_staff_sync']->summary);
        self::assertStringContainsString('Vakleerkrachten · toegevoegd: 1',$rows['class_staff_sync']->summary);
        self::assertStringContainsString('Test Leerkracht — 1A · vakken: Frans',$rows['class_staff_sync']->summary);
        self::assertSame('failed',$rows['ad_sync']->status);
        self::assertStringNotContainsString('private-test',$rows['ad_sync']->summary);
        self::assertSame(2,DB::table('scheduled_task_runs')->where('school_id',1)->where('summary','Primary')->count());
        Mail::assertNothingSent();Http::assertNothingSent();
    }

    public function test_coaccount_changes_require_explicit_confirmation_for_each_slot(): void
    {
        $soap=new class extends \App\Services\SmartschoolSoap {
            public array $attempts=[];
            public array $responses=[];
            public function __construct() {}
            protected function saveAccountParameter(string $username,string $field,string $value): mixed
            {
                $this->attempts[$field]=$value;
                return array_shift($this->responses);
            }
        };
        $soap->responses=[0,'0',0,0,'0',0];
        $soap->disableCoAccounts('fixture');
        self::assertSame(array_map(fn($i)=>'status_coaccount'.$i,range(1,6)),array_keys($soap->attempts));
        self::assertSame(['niet actief'],array_values(array_unique($soap->attempts)));
        $soap->responses=[0,5,'0',false,null,0];
        try {
            $soap->disableCoAccounts('fixture');
            self::fail('Unconfirmed writes must not be reported as successful');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('nummers 2, 4, 5',$error->getMessage());
        }
        self::assertSame([],$soap->responses);
        $soap->responses=[false];
        $this->expectException(\RuntimeException::class);
        $soap->enableCoAccount('fixture',1);
    }

    public function test_explicit_smartschool_rejection_is_never_logged_as_sent(): void
    {
        $log=\Mockery::mock(\App\Services\SentItemLog::class);
        $log->shouldReceive('sourceFromStack')->once()->andReturn('test');
        $log->shouldReceive('record')->once()->withArgs(fn(...$args)=>$args[4]==='failed');
        $this->app->instance(\App\Services\SentItemLog::class,$log);
        $soap=new class extends \App\Services\SmartschoolSoap {
            public function __construct() {}
            protected function submitMessage(mixed ...$arguments): mixed { return false; }
        };
        $this->expectException(\RuntimeException::class);
        $soap->sendMessage('fixture','test','test','fixture-sender');
    }

    public function test_unconfirmed_privacy_action_is_a_warning_without_personal_details(): void
    {
        Artisan::shouldReceive('call')->once()->with('leerlingen:check-18',['--schoolid'=>1])->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('Controle co-accounts vereist: private-test');
        self::assertSame(0,$this->runTask('becoming_18'));
        $row=DB::table('scheduled_task_runs')->sole();
        self::assertSame('warning',$row->status);
        self::assertStringContainsString('actiehistoriek',$row->summary);
        self::assertStringNotContainsString('private-test',$row->summary);
    }

    public function test_all_seven_monitored_tasks_forward_original_arguments_and_school_id(): void
    {
        $tasks=[
            'becoming_18'=>['leerlingen:check-18',[]],
            'birthdays'=>['verjaardagen:check',[]],
            'student_sync'=>['smartschool:sync-leerlingen',[]],
            'staff_sync'=>['smartschool:sync-personeel',['--apply'=>true]],
            'class_staff_sync'=>['smartschool:sync-klaskoppelingen',['--apply'=>true]],
            'library_reminders'=>['bibliotheek:herinneringen',[]],
            'secretariat_reminders'=>['leerlingen:secretariaat-herinneringen',[]],
        ];
        foreach ($tasks as $key=>[$command,$options]) {
            Artisan::shouldReceive('call')->once()->withArgs(fn($name,$args)=>$name===$command && $args==($options+['--schoolid'=>1]))->andReturn(0);
        }
        Artisan::shouldReceive('output')->times(7)->andReturn('Klaar.');
        foreach ($tasks as $key=>$unused) {
            self::assertSame(0,$this->runTask($key));
            $this->assertDatabaseHas('scheduled_task_runs',['school_id'=>1,'task_key'=>$key,'status'=>'completed']);
        }
        self::assertSame(7,DB::table('scheduled_task_runs')->count());
        self::assertSame(7,DB::table('scheduled_task_runs')->whereNotNull('finished_at')->count());
        Mail::assertNothingSent();Http::assertNothingSent();
    }

    public function test_birthday_delivery_failure_is_visible_as_warning_and_not_success(): void
    {
        Artisan::shouldReceive('call')->once()->with('verjaardagen:check',['--schoolid'=>1])->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('Verzenden mislukt voor leerling #1 via smartschool.');
        self::assertSame(0,$this->runTask('birthdays'));
        $this->assertDatabaseHas('scheduled_task_runs',['task_key'=>'birthdays','school_id'=>1,'status'=>'warning']);
    }


    private function celebrationFixtures(): void
    {
        Schema::create('klassen',function(Blueprint $t){$t->id();$t->integer('schoolid');$t->string('klasnaam');});
        Schema::create('leerlingen',function(Blueprint $t){
            $t->id();$t->integer('schoolid');$t->integer('klasid');$t->string('voornaam');$t->string('naam');
        });
        Schema::create('users',function(Blueprint $t){
            $t->id();$t->integer('schoolid');$t->string('voornaam');$t->string('name');
        });
        DB::table('klassen')->insert([['id'=>1,'schoolid'=>1,'klasnaam'=>'6A'],['id'=>2,'schoolid'=>2,'klasnaam'=>'Andere campus']]);
        DB::table('leerlingen')->insert([
            ['id'=>11,'schoolid'=>1,'klasid'=>1,'voornaam'=>'Noor','naam'=>'Voorbeeld'],
            ['id'=>12,'schoolid'=>1,'klasid'=>1,'voornaam'=>'Sam','naam'=>'Test'],
            ['id'=>13,'schoolid'=>2,'klasid'=>2,'voornaam'=>'Andere','naam'=>'Leerling'],
        ]);
        DB::table('users')->insert([
            ['id'=>11,'schoolid'=>1,'voornaam'=>'Alex','name'=>'Medewerker'],
            ['id'=>14,'schoolid'=>2,'voornaam'=>'Andere','name'=>'Medewerker'],
        ]);
    }

    public function test_birthday_report_lists_school_local_people_and_channel_outcomes_without_extra_mail(): void
    {
        $this->celebrationFixtures();
        Artisan::shouldReceive('call')->once()->with('verjaardagen:check',['--schoolid'=>1])->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn(implode("\n",[
            'BIRTHDAY_REPORT_READY=1','BIRTHDAY_REPORT=leerling 11 none birthday',
            'BIRTHDAY_REPORT=leerling 11 smartschool sent','Leerling: verstuurd naar private-test via smartschool',
            'BIRTHDAY_REPORT=leerling 11 email failed','Verzenden mislukt: secret@example.test',
            'BIRTHDAY_REPORT=leerling 12 none birthday','BIRTHDAY_REPORT=leerling 12 smartschool previous',
            'BIRTHDAY_REPORT=user 11 none birthday','BIRTHDAY_REPORT=user 11 smartschool sent',
            'User: verstuurd naar private-test via smartschool','BIRTHDAY_REPORT=leerling 13 none birthday',
            'BIRTHDAY_REPORT=user 14 none birthday','BIRTHDAY_REPORT=leerling 12 email arbitrary-private-text',
        ]));
        self::assertSame(0,$this->runTask('birthdays'));
        $row=DB::table('scheduled_task_runs')->sole();
        self::assertSame('warning',$row->status);
        $detail=\App\Services\NightlyReport::formatSyncDetail('birthdays',$row->summary);
        foreach (['Leerlingberichten verzonden: 1','Personeelsberichten verzonden: 1','Jarige leerlingen: 2',
            'Jarig personeel: 1','Noor Voorbeeld · 6A · Smartschool: verzonden volgens taak; E-mail: niet bevestigd',
            'Sam Test · 6A · Smartschool: eerder geregistreerd; geen nieuwe verzending','Alex Medewerker'] as $expected) {
            self::assertStringContainsString($expected,$detail);
        }
        foreach (['Andere','private-test','secret@example.test','arbitrary-private-text'] as $private) self::assertStringNotContainsString($private,$detail);
        $presentation=\App\Services\NightlyReportDetails::presentation($detail);
        self::assertCount(2,$presentation['sections']);
        self::assertCount(4,$presentation['metrics']);
        Mail::assertNothingSent();Http::assertNothingSent();
        self::assertNotContains('birthdays',\App\Services\NightlyReport::SYNCS);
    }

    public function test_adult_report_distinguishes_confirmed_actions_and_advance_warnings_by_name(): void
    {
        $this->celebrationFixtures();
        Artisan::shouldReceive('call')->once()->with('leerlingen:check-18',['--schoolid'=>1])->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn(implode("\n",[
            'AGE18_REPORT_READY=1','AGE18_REPORT=11 today listed','AGE18_REPORT=12 advance listed',
            'AGE18_REPORT=13 today listed','AGE18_REPORT=13 disable_coaccounts confirmed',
            'AGE18_REPORT=11 disable_coaccounts unconfirmed','AGE18_REPORT=11 adult_student_notice skipped',
            'AGE18_REPORT=11 adult_secretariat_notice confirmed','AGE18_REPORT=12 advance_student confirmed',
            'AGE18_REPORT=12 advance_coaccount confirmed','AGE18_REPORT=12 advance_coaccount unconfirmed',
            'AGE18_REPORT=0 overview_ss confirmed','AGE18_REPORT=0 overview_email skipped',
            'private-test 2008-12-21 secret@example.test',
        ]));
        self::assertSame(0,$this->runTask('becoming_18'));
        $row=DB::table('scheduled_task_runs')->sole();
        self::assertSame('warning',$row->status);
        $detail=\App\Services\NightlyReport::formatSyncDetail('becoming_18',$row->summary);
        foreach (['Worden vandaag 18: 1','Voorafwaarschuwingen: 1','Noor Voorbeeld · 6A · Co-accounts uitschakelen: niet bevestigd; Bericht aan leerling: niet uitgevoerd; Uitnodiging secretariaat: bevestigd',
            'Sam Test · 6A · Voorafbericht leerling: bevestigd; Voorafberichten co-accounts: 1 bevestigd, 1 niet bevestigd',
            'Overzicht Smartschool: bevestigd','Overzicht e-mail: niet uitgevoerd','kan eerder verwerkt zijn'] as $expected) self::assertStringContainsString($expected,$detail);
        foreach (['Andere','private-test','2008-12-21','secret@example.test'] as $private) self::assertStringNotContainsString($private,$detail);
        self::assertCount(2,\App\Services\NightlyReportDetails::presentation($detail)['sections']);
        Mail::assertNothingSent();Http::assertNothingSent();
        self::assertNotContains('becoming_18',\App\Services\NightlyReport::SYNCS);
    }

    public function test_celebration_report_distinguishes_empty_run_from_unconfirmed_or_preview_output(): void
    {
        $this->celebrationFixtures();
        app(SchoolContext::class)->bind(1);
        $details=\App\Services\NightlyReportDetails::class;
        self::assertSame('',$details::celebrations('birthdays','TEST: leerling #11 via smartschool',1));
        self::assertSame('',$details::celebrations('becoming_18',"AGE18_REPORT_READY=1\nAGE18_REPORT=13 today listed",2));
        self::assertStringContainsString('Geen jarigen',$details::celebrations('birthdays','BIRTHDAY_REPORT_READY=1',1));
        self::assertStringContainsString('Geen leerlingen vandaag 18',$details::celebrations('becoming_18','AGE18_REPORT_READY=1',1));
    }

    public function test_automatic_rename_is_reported_without_blocking_complete_ad_import(): void
    {
        Artisan::shouldReceive('call')->once()->with('smartschool:sync-leerlingen',['--schoolid'=>1])->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('Klaar. Processed=20, created=0, updated=1, classes_created=0, deactivated=0, reactivated=0, pending_missing=0, scancodes_updated=0, scancodes_missing=0, scancodes_conflicts=0, stamnummers_received=20, informatnummers_received=20, identifier_conflicts=0, failed_classes=0, empty_classes=0, renamed=1');
        self::assertSame(0,$this->runTask('student_sync'));
        $row=DB::table('scheduled_task_runs')->first();
        self::assertSame('completed',$row->status);
        self::assertStringContainsString('Gebruikersnamen automatisch hersteld: 1.',$row->summary);
        self::assertTrue(\App\Console\Commands\AdNightlyPreview::completeImport($row->summary));
    }

    public function test_student_sync_summary_handles_current_output_and_partial_failures(): void
    {
        Artisan::shouldReceive('call')->once()->with('smartschool:sync-leerlingen',['--schoolid'=>1])->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('Klaar. Processed=20, created=0, updated=2, classes_created=0, deactivated=0, reactivated=0, pending_missing=1, scancodes_updated=0, scancodes_missing=0, scancodes_conflicts=0, stamnummers_received=20, informatnummers_received=20, identifier_conflicts=0, failed_classes=1, empty_classes=0');
        self::assertSame(0,$this->runTask('student_sync'));
        $row=DB::table('scheduled_task_runs')->first();
        self::assertSame('warning',$row->status);
        self::assertStringContainsString('Verwerkt: 20',$row->summary);
        self::assertStringContainsString('mislukte klassen: 1',$row->summary);
    }

    public function test_failed_child_command_is_recorded_as_failed(): void
    {
        Artisan::shouldReceive('call')->once()->withArgs(fn($name,$args)=>$name==='smartschool:sync-personeel' && $args==['--schoolid'=>1,'--apply'=>true])->andReturn(1);
        Artisan::shouldReceive('output')->once()->andReturn('Onvolledige groep.');
        self::assertSame(1,$this->runTask('staff_sync'));
        $this->assertDatabaseHas('scheduled_task_runs',['task_key'=>'staff_sync','school_id'=>1,'status'=>'failed']);
    }

    public function test_duplicate_daily_runs_and_concurrent_starts_are_blocked(): void
    {
        $lock = \Illuminate\Support\Facades\Cache::lock('daily-task:1:birthdays',60);
        self::assertTrue($lock->get());
        self::assertSame(1,$this->runTask('birthdays'));
        $lock->release();
        Artisan::shouldReceive('call')->once()->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('OK');
        self::assertSame(0,$this->runTask('birthdays'));
        self::assertSame(1,$this->runTask('birthdays'));
        self::assertSame(1,DB::table('scheduled_task_runs')->count());
    }

    public function test_watchdog_alerts_once_and_rearms_after_recovery(): void
    {
        $calls=0;
        $notify=function() use (&$calls) { $calls++; };
        \App\Services\SchedulerHealth::beat();
        \App\Services\SchedulerHealth::check($notify);
        self::assertSame(0,$calls);
        $this->travel(6)->minutes();
        \App\Services\SchedulerHealth::check($notify);
        \App\Services\SchedulerHealth::check($notify);
        self::assertSame(1,$calls);
        \App\Services\SchedulerHealth::beat();
        \App\Services\SchedulerHealth::check($notify);
        $this->travel(6)->minutes();
        \App\Services\SchedulerHealth::check($notify);
        self::assertSame(2,$calls);
    }

    public function test_ad_only_accepts_verified_empty_classes(): void
    {
        $base='Verwerkt: 640; nieuw: 0; conflicten: 0; mislukte klassen: 0; lege klassen: ';
        $class=\App\Console\Commands\AdNightlyPreview::class;
        self::assertTrue($class::completeImport($base.'0.'));
        $modern=str_replace('conflicten: 0','QR-codeconflicten: 0; identificatieconflicten: 0',$base);
        self::assertTrue($class::completeImport($modern.'0.'));
        self::assertFalse($class::completeImport(str_replace('QR-codeconflicten: 0','QR-codeconflicten: 1',$modern).'0.'));
        self::assertFalse($class::completeImport(str_replace('identificatieconflicten: 0','identificatieconflicten: 2',$modern).'0.'));
        self::assertFalse($class::completeImport($base.'10.'));
        self::assertTrue($class::completeImport($base.'10. Lege klassen gecontroleerd.'));
        self::assertFalse($class::completeImport(str_replace('mislukte klassen: 0','mislukte klassen: 1',$base).'10. Lege klassen gecontroleerd.'));
    }

    public function test_report_sync_names_are_grouped_and_raw_output_is_not_used(): void
    {
        $summary=\App\Services\NightlyReportDetails::sync("private-log\r\nSYNC_ACCOUNT_CREATED: test.first — Test <Naam> (1A)\r\nSYNC_ACCOUNT_DEACTIVATED: test.second — Tweede Test\r\nSYNC_ACCOUNT_REACTIVATED: test.third — Derde Test\r\n");
        self::assertStringContainsString("Aangemaakt:\n• Test <Naam> (1A) — test.first",$summary);
        self::assertStringContainsString("Gedeactiveerd:\n• Tweede Test — test.second",$summary);
        self::assertStringContainsString("Opnieuw actief:\n• Derde Test — test.third",$summary);
        self::assertStringNotContainsString('private-log',$summary);
        $detail=\App\Services\NightlyReport::formatSyncDetail('student_sync',"Verwerkt: 10; nieuw: 1; gedeactiveerd: 1.\nAanmeldbrieven: 1 verzonden, 0 in wachtlijst, 0 ter controle.\n".$summary);
        $presentation=\App\Services\NightlyReportDetails::presentation($detail);
        self::assertSame(['label'=>'Verwerkt','value'=>'10'],$presentation['metrics'][0]);
        self::assertSame(['title'=>'Aangemaakt','names'=>['Test <Naam> (1A) — test.first']],$presentation['sections'][0]);
        $item=['title'=>'Leerlingensynchronisatie','label'=>'Gelukt','timing'=>'Start 03:00','group'=>'ok','detail'=>$detail];
        $html=view('emails.nightly-report',['title'=>'Leerlingensynchronisatie','items'=>[$item],
            'counts'=>['ok'=>1,'attention'=>0,'waiting'=>0],'stamp'=>'21/12/2026','url'=>'https://example.test'])->render();
        self::assertStringContainsString('Test &lt;Naam&gt; (1A) — test.first',$html);
        self::assertStringContainsString('Gedeactiveerd (1)',$html);
        self::assertStringNotContainsString('private-log',$html);
        self::assertStringNotContainsString('SYNC_ACCOUNT_',$html);
        Mail::assertNothingSent();Http::assertNothingSent();
    }

    public function test_student_report_renders_field_labels_and_ignores_unknown_markers(): void
    {
        $output="SYNC_ACCOUNT_UPDATED: pupil.test — Test <Naam> (1A → 1B)\r\n"
            .'SYNC_STUDENT_FIELDS: {"username":"pupil.test","fields":["klasid","stamnummer","onbekend","<private-value>","updated_at"]}'."\n"
            .'SYNC_STUDENT_FIELDS: {"username":"other.test","fields":["naam"]}'."\n";
        $summary=\App\Services\NightlyReportDetails::sync($output);
        self::assertStringContainsString('Gewijzigd: Klas, Stamnummer',$summary);
        foreach (['private-value','updated_at','other.test','Familienaam','onbekend'] as $private) self::assertStringNotContainsString($private,$summary);
        $item=['title'=>'Leerlingensynchronisatie','label'=>'Gelukt','timing'=>'Start 03:00','group'=>'ok','detail'=>$summary];
        $html=view('emails.nightly-report',['title'=>'Leerlingensynchronisatie','items'=>[$item],
            'counts'=>['ok'=>1,'attention'=>0,'waiting'=>0],'stamp'=>'21/12/2026','url'=>'https://example.test'])->render();
        self::assertStringContainsString('Test &lt;Naam&gt; (1A → 1B) — pupil.test',$html);
        self::assertStringContainsString('Gewijzigd: Klas, Stamnummer',$html);
        self::assertStringNotContainsString('SYNC_STUDENT_FIELDS',$html);
        Mail::assertNothingSent();Http::assertNothingSent();
    }

    public function test_ad_class_report_uses_actual_preflight_ou_or_old_group_not_current_lvs_class(): void
    {
        $root='OU=Pupils,DC=example,DC=test';
        $groupRoot='OU=Groups,DC=example,DC=test';
        $config=['student_ou'=>$root,'group_ou'=>$groupRoot,'years'=>[1],
            'class_map'=>['1A'=>['ou'=>'OU=Former,OU=1de,'.$root,'group'=>'1Alpha']]];
        $classes=['1A','1B','1C','3A'];
        $plan=['source'=>'CN=Test,OU=Former,OU=1de,'.$root,'target'=>'OU=1B,OU=1de,'.$root,
            'group'=>'1B','remove'=>['CN=1Alpha,'.$groupRoot]];
        $class=\App\Services\NightlyReportDetails::class;
        self::assertSame(['from'=>'1A','to'=>'1B'],$class::adClassChange($plan,$config,$classes));
        $plan['source']='CN=Test,'.$plan['target'];
        self::assertSame(['from'=>'1A','to'=>'1B'],$class::adClassChange($plan,$config,$classes));
        $plan['remove'][]='CN=1C,'.$groupRoot;
        self::assertSame(['from'=>'Onbekend','to'=>'1B'],$class::adClassChange($plan,$config,$classes));
        $plan['source']='CN=Test,OU=OtherCampus,DC=example,DC=test';
        $plan['remove']=['CN=Unknown,'.$groupRoot];
        self::assertSame(['from'=>'Onbekend','to'=>'1B'],$class::adClassChange($plan,$config,$classes));
    }

    public function test_ad_report_names_only_current_school_confirmed_audit_rows_and_failed_actions(): void
    {
        app(SchoolContext::class)->bind(1);
        Schema::create('leerlingen',function(Blueprint $t){
            $t->id();$t->integer('schoolid');$t->integer('klasid');$t->string('voornaam');$t->string('naam');$t->string('gebruikersnaam');
        });
        Schema::create('klassen',function(Blueprint $t){$t->id();$t->integer('schoolid');$t->string('klasnaam');});
        Schema::create('ad_batch_history',function(Blueprint $t){
            $t->id();$t->integer('school_id');$t->integer('actor_id');$t->integer('student_id');$t->string('operation');$t->string('status');$t->string('stage')->nullable();
        });
        DB::table('klassen')->insert([['id'=>1,'schoolid'=>1,'klasnaam'=>'3A'],['id'=>2,'schoolid'=>2,'klasnaam'=>'1B']]);
        foreach ([1=>'Archief',2=>'Correctie',3=>'AndereCampus',4=>'OudeActie',5=>'Handmatig',6=>'Geslaagd',7=>'ZonderHistoriek'] as $id=>$name) {
            DB::table('leerlingen')->insert(['id'=>$id,'schoolid'=>$id===3?2:1,'klasid'=>$id===3?2:1,'voornaam'=>$name,'naam'=>'Test','gebruikersnaam'=>'test.'.$id]);
            DB::table('ad_batch_history')->insert(['id'=>$id,'school_id'=>$id===3?2:1,'actor_id'=>$id===5?9:0,
                'student_id'=>$id,'operation'=>in_array($id,[2,3,6,7],true)?'move':'archive','status'=>$id===2?'unconfirmed':'success','stage'=>'private-test']);
        }
        $output="AD_REPORT_AUDIT=1\r\nAD_REPORT_AUDIT=2\nAD_REPORT_AUDIT=3\nAD_REPORT_AUDIT=5\nAD_REPORT_AUDIT=6\nAD_REPORT_AUDIT=7\n"
            .'AD_REPORT_CLASS=2 {"from":"MisluktOud","to":"MisluktNieuw"}'."\n"
            .'AD_REPORT_CLASS=6 {"from":"3B","to":"3A"}'."\n"
            .'AD_REPORT_CLASS=3 {"from":"AndereCampusOud","to":"AndereCampusNieuw"}'."\n";
        $summary=\App\Services\NightlyReportDetails::ad($output,1);
        self::assertStringContainsString("Geblokkeerd en gearchiveerd:\n• Archief Test — test.1 · 3A",$summary);
        self::assertStringContainsString("Te controleren:\n• Correctie Test — test.2 · 3A · Klasgroep gecorrigeerd (niet bevestigd)",$summary);
        self::assertStringContainsString("Geslaagd Test — test.6 · 3B → 3A",$summary);
        self::assertStringContainsString("ZonderHistoriek Test — test.7 · Onbekend → 3A",$summary);
        foreach (['AndereCampus','OudeActie','Handmatig','private-test','MisluktOud'] as $private) self::assertStringNotContainsString($private,$summary);
        self::assertSame('',\App\Services\NightlyReportDetails::ad($output,2));
        $detail=\App\Services\NightlyReport::formatSyncDetail('ad_sync',"Veiligheidsstop. AD: 0 accounts aangemaakt, 0 klascorrecties, 0 wachtwoordopties, 0 structuuronderdelen, 1 fouten of veiligheidsstops, 0 overgeslagen. Uitgeschreven: 2 in opvolging, 1 geblokkeerd en gearchiveerd.\n".$summary);
        $presentation=\App\Services\NightlyReportDetails::presentation($detail);
        self::assertContains(['label'=>'Geblokkeerd en gearchiveerd','value'=>'1'],$presentation['metrics']);
        self::assertContains('Veiligheidsstop.',$presentation['notes']);
        self::assertSame('Te controleren',$presentation['sections'][1]['title']);
        Mail::assertNothingSent();Http::assertNothingSent();
    }

    public function test_report_template_renders_and_escapes_results(): void
    {
        $item=['title'=>'Leerlingensynchronisatie','label'=>'Gelukt','timing'=>'Start 03:00','group'=>'ok','detail'=>'640 verwerkt <test>'];
        $html=view('emails.nightly-report',['title'=>'Dagelijks taakrapport','items'=>[$item,$item],
            'counts'=>['ok'=>2,'attention'=>0,'waiting'=>0],'stamp'=>'16/12/2026','url'=>'https://example.test'])->render();
        self::assertStringContainsString('640 verwerkt &lt;test&gt;',$html);
        self::assertStringContainsString('2 gelukt',$html);
    }

    public function test_ad_recovery_requires_fresh_verified_import_and_blocks_duplicate_writes(): void
    {
        Schema::create('ad_batch_history',function(Blueprint $t){$t->id();$t->unsignedBigInteger('school_id');$t->timestamp('created_at');});
        $this->travelTo(now('Europe/Brussels')->setTime(12,0));
        $add=fn($key,$status,$summary)=>DB::table('scheduled_task_runs')->insertGetId([
            'task_key'=>$key,'school_id'=>1,'started_at'=>now(),'finished_at'=>now(),'status'=>$status,'summary'=>$summary,
        ]);
        $import='Verwerkt: 640; nieuw: 0; conflicten: 0; mislukte klassen: 0; lege klassen: 10.';
        $id=$add('student_sync','completed',$import);
        $ad=$add('ad_sync','failed','AD: 0 accounts aangemaakt, 0 klascorrecties, 0 wachtwoordopties, 0 structuuronderdelen, 1 fouten of veiligheidsstops, 0 overgeslagen. Controleer historiek bij problemen. Campusovergangen: 0 uitgevoerd.');
        $class=\App\Services\AdRetry::class;
        self::assertSame(['student_sync'=>$id],$class::next());
        $add('student_sync','completed',$import.' Lege klassen gecontroleerd.');
        self::assertSame(['ad_sync'=>$ad],$class::next());
        $key='ad-nightly-write:1:'.now('Europe/Brussels')->toDateString();
        \Illuminate\Support\Facades\Cache::put($key,true,60);
        self::assertSame([],$class::next());
        \Illuminate\Support\Facades\Cache::forget($key);
        DB::table('ad_batch_history')->insert(['school_id'=>1,'created_at'=>now()]);
        self::assertSame([],$class::next());
    }

    public function test_ad_zero_failure_counter_is_not_a_warning(): void
    {
        $command = new RunScheduledTask();
        $check = new \ReflectionMethod($command, 'hasWarning');
        $line = 'AD_APPLY aangemaakt=0 klas=0 opties=0 structuur=0 mislukt=0 overgeslagen=0';
        self::assertFalse($check->invoke($command,'ad_sync',$line));
        self::assertTrue($check->invoke($command,'ad_sync',str_replace('mislukt=0','mislukt=1',$line)));
        self::assertTrue($check->invoke($command,'ad_sync',str_replace('overgeslagen=0','overgeslagen=2',$line)));
        self::assertTrue($check->invoke($command,'ad_sync',$line."\nWAARSCHUWING: Controle vereist."));
        self::assertTrue($check->invoke($command,'ad_sync',$line."\nActie mislukt."));
        self::assertTrue($check->invoke($command,'ad_sync','AD_PREVIEW leerlingen=640 aandacht=3 accounts=640 wijzigingen=0'));
    }
}
