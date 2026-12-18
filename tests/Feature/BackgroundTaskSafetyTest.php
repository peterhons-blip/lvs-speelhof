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

    private function runTask(string $task): int
    {
        $command=new RunScheduledTask();
        $command->setLaravel($this->app);
        return (new CommandTester($command))->execute(['task'=>$task,'--schoolid'=>1]);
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
        self::assertFalse($class::completeImport($base.'10.'));
        self::assertTrue($class::completeImport($base.'10. Lege klassen gecontroleerd.'));
        self::assertFalse($class::completeImport(str_replace('mislukte klassen: 0','mislukte klassen: 1',$base).'10. Lege klassen gecontroleerd.'));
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
