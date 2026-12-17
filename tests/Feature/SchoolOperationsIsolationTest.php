<?php

namespace Tests\Feature;

use App\Services\BirthdaySettings;
use App\Services\SchoolAudit;
use App\Services\SchoolContext;
use App\Services\SchoolPortalSettings;
use App\Services\SchoolTaskPlan;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class SchoolOperationsIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default'=>'sqlite',
            'database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null,
            'portal_tenancy.enabled'=>true,
            'session.driver'=>'array',
            'mail.default'=>'array',
        ]);
        DB::purge('sqlite');
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('birthday_settings',function(Blueprint $t){
            $t->string('setting_key')->primary(); $t->text('setting_value');
        });
        Schema::create('school_birthday_settings',function(Blueprint $t){
            $t->unsignedBigInteger('school_id'); $t->string('setting_key'); $t->text('setting_value');
            $t->primary(['school_id','setting_key']);
        });
        Schema::create('portal_sent_items',function(Blueprint $t){
            $t->id(); $t->unsignedBigInteger('school_id')->nullable(); $t->string('subject');
        });
        Schema::create('school_task_settings',function(Blueprint $t){
            $t->unsignedBigInteger('school_id'); $t->string('task_key'); $t->boolean('enabled');
            $t->string('run_at')->nullable(); $t->primary(['school_id','task_key']);
        });
        Schema::create('school_portal_settings',function(Blueprint $t){
            $t->unsignedBigInteger('school_id')->primary(); $t->text('modules');
        });
        Schema::create('portal_role_permissions',function(Blueprint $t){
            $t->string('role'); $t->string('permission');
        });
        Schema::create('school_portal_role_permissions',function(Blueprint $t){
            $t->unsignedBigInteger('school_id'); $t->string('role'); $t->string('permission');
        });
        $this->school(1);
    }

    private function school(int $id): void
    {
        $context=new SchoolContext();
        $context->bind($id);
        $this->app->instance(SchoolContext::class,$context);
        $this->app->forgetInstance(SchoolPortalSettings::class);
    }

    public function test_birthday_and_privacy_settings_are_independent(): void
    {
        BirthdaySettings::put('subject_students','School A');
        $this->school(2);
        $settings=app(BirthdaySettings::class)->all();
        self::assertSame('0',$settings['enabled']);
        self::assertSame('0',$settings['adult_disable_coaccounts']);
        self::assertSame('2',$settings['school_id']);
        BirthdaySettings::put('subject_students','School B');
        BirthdaySettings::put('warning_days','10');
        self::assertSame('School B',app(BirthdaySettings::class)->all()['subject_students']);
        $this->school(1);
        self::assertSame('School A',app(BirthdaySettings::class)->all()['subject_students']);
        self::assertSame('7',app(BirthdaySettings::class)->all()['warning_days']);
    }

    public function test_audit_entries_cannot_cross_school_and_unclassified_rows_remain_hidden(): void
    {
        DB::table('portal_sent_items')->insert(['school_id'=>null,'subject'=>'Legacy unknown']);
        SchoolAudit::insert('portal_sent_items',['subject'=>'A']);
        $this->school(2);
        SchoolAudit::insert('portal_sent_items',['subject'=>'B']);
        self::assertSame(['B'],SchoolAudit::table('portal_sent_items')->pluck('subject')->all());
        $this->school(1);
        self::assertSame(['A'],SchoolAudit::table('portal_sent_items')->pluck('subject')->all());
        config(['portal_tenancy.enabled'=>false]);
        self::assertEqualsCanonicalizing(['A','Legacy unknown'],SchoolAudit::table('portal_sent_items')->pluck('subject')->all());
    }

    private function legacyAuditFixture(): void
    {
        Schema::create('scholen',fn(Blueprint $t)=>$t->id());
        DB::table('scholen')->insert(['id'=>1]);
        foreach (['users','leerlingen','klassen'] as $table) {
            Schema::create($table,fn(Blueprint $t)=>[$t->id(),$t->unsignedInteger('schoolid')->nullable()]);
            DB::table($table)->insert(['schoolid'=>1]);
        }
        foreach (['scheduled_task_runs','birthday_18_privacy_audit'] as $table) {
            Schema::create($table,fn(Blueprint $t)=>[$t->id(),$t->unsignedBigInteger('school_id')->nullable()]);
            DB::table($table)->insert(['school_id'=>null]);
        }
        DB::table('portal_sent_items')->insert([
            ['school_id'=>null,'subject'=>'Legacy A'],
            ['school_id'=>1,'subject'=>'Current A'],
        ]);
    }

    public function test_legacy_audit_preview_and_apply_only_restore_unclassified_school_one_records(): void
    {
        $this->legacyAuditFixture();
        $this->artisan('portal:restore-legacy-audit')->assertSuccessful();
        self::assertSame(1,DB::table('portal_sent_items')->whereNull('school_id')->count());
        $this->artisan('portal:restore-legacy-audit',['--apply'=>true])->assertSuccessful();
        self::assertSame(2,DB::table('portal_sent_items')->where('school_id',1)->count());
        self::assertSame(1,DB::table('scheduled_task_runs')->where('school_id',1)->count());
        self::assertSame(1,DB::table('birthday_18_privacy_audit')->where('school_id',1)->count());
        $this->artisan('portal:restore-legacy-audit',['--apply'=>true])->assertSuccessful();
        self::assertSame(2,DB::table('portal_sent_items')->count());
        $this->school(2);
        self::assertSame(0,SchoolAudit::table('portal_sent_items')->count());
    }

    public function test_legacy_audit_restore_refuses_other_schools_without_changing_records(): void
    {
        $this->legacyAuditFixture();
        DB::table('scholen')->insert(['id'=>2]);
        $this->artisan('portal:restore-legacy-audit',['--apply'=>true])->assertFailed();
        self::assertSame(1,DB::table('portal_sent_items')->whereNull('school_id')->count());
        DB::table('scholen')->where('id',2)->delete();
        DB::table('scheduled_task_runs')->insert(['school_id'=>2]);
        $this->artisan('portal:restore-legacy-audit',['--apply'=>true])->assertFailed();
        self::assertSame(1,DB::table('portal_sent_items')->whereNull('school_id')->count());
    }

    public function test_legacy_activity_history_requires_verified_school_one_ownership(): void
    {
        $original=storage_path();
        $temp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'lvs-activity-'.bin2hex(random_bytes(8));
        mkdir($temp.DIRECTORY_SEPARATOR.'logs',0700,true);
        $this->app->useStoragePath($temp);
        try {
            $day=now()->format('Y-m-d');
            $line=static fn(array $data)=>'['.$day.' 12:00:00] testing.INFO: portal_activity '.json_encode($data+['kind'=>'login','event'=>'success'])."\n";
            file_put_contents(storage_path('logs/portal-activity-'.$day.'.log'),$line(['actor'=>'legacy-a']).$line(['actor'=>'explicit-b','school_id'=>2]));
            file_put_contents(storage_path('logs/portal-activity-school-1-'.$day.'.log'),$line(['actor'=>'current-a','school_id'=>1]));
            file_put_contents(storage_path('logs/portal-activity-school-2-'.$day.'.log'),$line(['actor'=>'current-b','school_id'=>2]));
            $activity=new \App\Services\PortalActivityLog();
            config(['portal_tenancy.legacy_activity_school1_verified'=>false]);
            self::assertSame(['current-a'],array_column($activity->recent('login'),1));
            config(['portal_tenancy.legacy_activity_school1_verified'=>true]);
            self::assertEqualsCanonicalizing(['current-a','legacy-a'],array_column($activity->recent('login'),1));
            $this->school(2);
            self::assertSame(['current-b'],array_column($activity->recent('login'),1));
        } finally {
            $this->app->useStoragePath($original);
            \Illuminate\Support\Facades\File::deleteDirectory($temp);
        }
    }

    public function test_new_school_roles_and_modules_do_not_inherit_school_one(): void
    {
        DB::table('portal_role_permissions')->insert(['role'=>'leerkracht','permission'=>'ema.approve']);
        DB::table('school_portal_role_permissions')->insert(['school_id'=>2,'role'=>'leerkracht','permission'=>'ema.view']);
        DB::table('school_portal_settings')->insert(['school_id'=>2,'modules'=>json_encode(['ema','persoonlijke_bibliotheek'])]);
        $this->school(2);
        $settings=app(SchoolPortalSettings::class);
        self::assertTrue($settings->moduleEnabled('ema'));
        self::assertFalse($settings->moduleEnabled('lvs'));
        self::assertFalse($settings->moduleEnabled('persoonlijke_bibliotheek'));
        self::assertFalse($settings->moduleEnabled('unknown_module'));
        self::assertFalse($settings->externalMessagesAllowed());
        self::assertSame(['ema.view'],SchoolContext::roles()->where('role','leerkracht')->pluck('permission')->all());
        $this->school(1);
        self::assertSame(['ema.approve'],SchoolContext::roles()->where('role','leerkracht')->pluck('permission')->all());
    }

    public function test_task_plan_is_school_specific_but_configuration_does_not_release_execution(): void
    {
        DB::table('school_task_settings')->insert(['school_id'=>2,'task_key'=>'birthdays','enabled'=>true,'run_at'=>'06:30']);
        $plan=SchoolTaskPlan::forSchool(2);
        self::assertTrue($plan['birthdays']['enabled']);
        self::assertSame('06:30',$plan['birthdays']['time']);
        self::assertFalse($plan['birthdays']['released']);
        self::assertFalse($plan['student_sync']['enabled']);
        self::assertFalse(SchoolTaskPlan::mayExecute(2,'birthdays'));
        self::assertSame('02:00',SchoolTaskPlan::forSchool(1)['birthdays']['time']);
        self::assertTrue(SchoolTaskPlan::mayExecute(1,'birthdays'));
    }

    public function test_scheduler_registers_only_released_schools_and_preserves_times(): void
    {
        DB::table('school_task_settings')->insert(['school_id'=>2,'task_key'=>'birthdays','enabled'=>true,'run_at'=>'06:30']);
        $scheduled=collect(SchoolTaskPlan::schedules());
        self::assertCount(8,$scheduled);
        self::assertSame([1],$scheduled->pluck('school_id')->unique()->values()->all());
        self::assertSame('02:00',$scheduled->firstWhere('task_key','birthdays')['time']);
        self::assertNull($scheduled->firstWhere('task_key','ema_outbox')['time']);
    }

    public function test_unreleased_school_commands_fail_before_sending_or_syncing(): void
    {
        foreach ([
            ['monitor:scheduled',['task'=>'birthdays','--schoolid'=>2]],
            ['verjaardagen:check',['--schoolid'=>2]],
            ['leerlingen:check-18',['--schoolid'=>2]],
            ['ema:send-notifications',['--schoolid'=>2]],
        ] as [$command,$parameters]) {
            $this->artisan($command,$parameters)->assertFailed();
        }
    }

    private function scheduledOverviewFixture(): void
    {
        config(['app.timezone'=>'UTC', 'portal_tenancy.platform_admin_ids'=>'', 'portal_tenancy.local_demo'=>false]);
        Schema::create('scheduled_task_runs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id')->nullable();
            $t->string('task_key');
            $t->string('status');
            $t->dateTime('started_at');
            $t->dateTime('finished_at')->nullable();
            $t->string('summary')->nullable();
        });
        Schema::create('nightly_report_settings', function (Blueprint $t) {
            $t->unsignedBigInteger('school_id')->primary();
            $t->string('mail_time');
        });
        DB::table('nightly_report_settings')->insert(['school_id'=>1, 'mail_time'=>'06:45']);
    }

    private function overviewData(?string $date = null): array
    {
        $request = \Illuminate\Http\Request::create('/beheer/geplande-taken', 'GET', $date ? ['date'=>$date] : []);
        $access = \Mockery::mock(\App\Services\LibraryAccess::class);
        $access->shouldReceive('requirePermission')->once()->with($request, 'beheer.scheduled_tasks.view');
        $access->shouldReceive('role')->with($request)->andReturn('leerkracht');
        $access->shouldReceive('staffId')->with($request)->andReturn(5);
        return (new \App\Http\Controllers\ScheduledTasksController())->index($request, $access)->getData();
    }

    public function test_task_overview_orders_the_actual_plan_and_distinguishes_daily_statuses(): void
    {
        $this->scheduledOverviewFixture();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-16 08:02:00', 'Europe/Brussels'));
        $rows = [
            [1, 'birthdays', 'completed', '2026-12-15 01:00:00', '2026-12-15 01:01:00'],
            [1, 'becoming_18', 'completed', '2026-12-15 23:30:00', '2026-12-15 23:31:00'],
            [1, 'student_sync', 'failed', '2026-12-16 02:00:00', '2026-12-16 02:01:00'],
            [1, 'student_sync', 'completed', '2026-12-16 02:10:00', '2026-12-16 02:11:00'],
            [1, 'staff_sync', 'running', '2026-12-16 03:00:00', null],
            [1, 'class_staff_sync', 'warning', '2026-12-16 04:00:00', '2026-12-16 04:01:00'],
            [2, 'birthdays', 'completed', '2026-12-16 01:00:00', '2026-12-16 01:01:00'],
            [null, 'birthdays', 'completed', '2026-12-16 01:01:00', '2026-12-16 01:02:00'],
        ];
        foreach ($rows as [$school, $task, $status, $start, $finish]) {
            DB::table('scheduled_task_runs')->insert(['school_id'=>$school, 'task_key'=>$task, 'status'=>$status, 'started_at'=>$start, 'finished_at'=>$finish]);
        }
        $data = $this->overviewData();
        $tasks = $data['scheduledTasks'];
        self::assertSame('2026-12-16', $data['selectedDate']);
        self::assertSame(['becoming_18','birthdays','student_sync','staff_sync','class_staff_sync','ad_sync','nightly_report','library_reminders','secretariat_reminders'], array_keys($tasks));
        self::assertSame('06:45', $tasks['nightly_report']['time']);
        self::assertSame('disabled', $tasks['nightly_report']['status']);
        self::assertSame('completed', $tasks['becoming_18']['status']);
        self::assertSame('00:30', $tasks['becoming_18']['run']->started_local->format('H:i'));
        self::assertSame('missing', $tasks['birthdays']['status']);
        self::assertSame('completed', $tasks['student_sync']['status']);
        self::assertSame(2, $tasks['student_sync']['attempts']);
        self::assertSame('unfinished', $tasks['staff_sync']['status']);
        self::assertSame('warning', $tasks['class_staff_sync']['status']);
        self::assertSame('starting', $tasks['library_reminders']['status']);
        self::assertSame('upcoming', $tasks['secretariat_reminders']['status']);
        self::assertSame(['completed'=>2,'attention'=>2,'missing'=>1,'upcoming'=>2,'disabled'=>2], $data['counts']);
        self::assertSame(['becoming_18','student_sync','student_sync','staff_sync','class_staff_sync'], $data['taskHistory']->pluck('task_key')->all());

        $yesterday = $this->overviewData('2026-12-15');
        self::assertSame('completed', $yesterday['scheduledTasks']['birthdays']['status']);
        self::assertCount(1, $yesterday['taskHistory']);
        self::assertSame('2026-12-16', $this->overviewData('2026-12-32')['selectedDate']);

        $this->school(2);
        $other = $this->overviewData();
        self::assertCount(1, $other['taskHistory']);
        self::assertSame(2, (int) $other['taskHistory']->first()->school_id);
        self::assertSame('disabled', $other['scheduledTasks']['student_sync']['status']);
        self::assertFalse($other['canViewLogs']);
        self::assertFalse($other['emaActive']);
    }

    public function test_task_overview_does_not_report_missing_runs_without_monitoring(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-16 09:00:00', 'Europe/Brussels'));
        $data = $this->overviewData();
        self::assertFalse($data['taskMonitoringEnabled']);
        self::assertSame('unknown', $data['scheduledTasks']['birthdays']['status']);
        self::assertSame(0, $data['missingCount']);
        self::assertCount(0, $data['taskHistory']);
    }

    public function test_management_campus_flags_are_independent_and_its_login_stays_open(): void
    {
        config(['portal_tenancy.central'=>true,'portal_tenancy.platform_admin_ids'=>'11',
            'portal_tenancy.local_demo'=>false,'services.smartschool.url'=>'https://alpha.smartschool.be']);
        DB::statement('create table scholen (id integer primary key)');
        DB::insert('insert into scholen values (1),(2)');
        DB::statement('alter table school_portal_settings add column smartschool_host text');
        DB::insert("insert into school_portal_settings values (2,'[]','beta.smartschool.be')");
        DB::statement('create table school_releases (school_id integer primary key, mode text, smartschool_host text unique, sync_enabled integer, jobs_enabled integer, messages_enabled integer, updated_by integer, updated_at text)');
        DB::statement('create table school_portal_audit (id integer primary key, school_id integer, actor_id integer, event text, changed_fields text, created_at text)');
        DB::insert("insert into school_releases values (2,'active','beta.smartschool.be',1,1,1,11,null)");
        DB::insert("insert into school_task_settings values (2,'student_sync',1,'03:00')");
        self::assertTrue(SchoolTaskPlan::mayExecute(1,'student_sync'));
        foreach (['blocked','preparation','test','ict'] as $mode) {
            try {
                \App\Services\SchoolRelease::save(1,11,$mode,false,false,false);
                self::fail('De beheercampus mag niet sluiten.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                self::assertSame(403,$e->getStatusCode());
            }
        }
        \App\Services\SchoolRelease::save(1,11,'active',false,true,true);
        self::assertFalse(SchoolTaskPlan::mayExecute(1,'student_sync'));
        self::assertTrue(SchoolTaskPlan::mayExecute(1,'birthdays'));
        self::assertTrue(SchoolTaskPlan::mayExecute(2,'student_sync'));
        \App\Services\SchoolRelease::save(1,11,'active',true,true,false);
        self::assertFalse(\App\Services\SchoolRelease::permits(1,'messages'));
        self::assertFalse(SchoolTaskPlan::mayExecute(1,'birthdays'));
        self::assertTrue(SchoolTaskPlan::mayExecute(1,'student_sync'));
        \App\Services\SchoolRelease::save(1,11,'active',true,false,true);
        self::assertFalse(SchoolTaskPlan::mayExecute(1,'student_sync'));
        self::assertTrue(\App\Services\SchoolRelease::permits(1,'sync'));
        self::assertTrue(SchoolTaskPlan::mayExecute(2,'student_sync'));
        self::assertSame('active',\App\Services\SchoolReadiness::state(1));
        self::assertSame(3,DB::table('school_portal_audit')->where('school_id',1)->count());
    }

    public function test_school_cards_show_both_checklists_and_protect_management_campus(): void
    {
        config(['portal_tenancy.central'=>true,'portal_tenancy.local_demo'=>false,'app.url'=>'https://example.invalid',
            'services.smartschool'=>['client_id'=>'test','client_secret'=>'test','redirect_uri'=>'https://example.invalid/callback',
                'wsdl'=>'test','accesscode'=>'test']]);
        $checks=\App\Services\SchoolReadiness::checks(1);
        self::assertCount(7,$checks);
        self::assertTrue($checks['OAuth ingesteld']);
        self::assertTrue($checks['Alle officiële klassen']);
        self::assertTrue($checks['Twee personeelsgroepen']);
        self::assertFalse(\App\Services\SchoolReadiness::checks(2)['OAuth ingesteld']);
        $root=sys_get_temp_dir().'/lvs-cards-'.bin2hex(random_bytes(8));
        mkdir($root.'/layouts',0700,true);
        try {
            file_put_contents($root.'/layouts/app.blade.php',"@yield('content')");
            view()->getFinder()->prependLocation($root);
            request()->setLaravelSession($this->app['session']->driver('array'));
            $html=view('platform.schools',[
                'errors'=>new \Illuminate\Support\ViewErrorBag(),
                'schools'=>collect([(object)['id'=>1,'schoolnaam'=>'Alpha','instellingsnummer'=>'001'],
                    (object)['id'=>2,'schoolnaam'=>'Beta','instellingsnummer'=>'002']]),
                'configured'=>collect([2=>(object)['school_name'=>'Beta','campus'=>'Campus B','portal_slug'=>'beta']]),
                'portalLinks'=>collect([1=>'/a',2=>'/b']),'ready'=>true,'loginReady'=>false,
                'defaultSchool'=>null,'loginChoices'=>collect(),
            ])->render();
            self::assertSame(2,substr_count($html,'Schoolstatus en controles &nbsp;'));
            self::assertSame(2,substr_count($html,'Portaal openen'));
            $primary=explode('</article>',explode('id="school-1"',$html)[1])[0];
            self::assertStringNotContainsString('value="blocked"',$primary);
            self::assertStringContainsString('value="blocked"',$html);
        } finally {
            unlink($root.'/layouts/app.blade.php');
            rmdir($root.'/layouts');
            rmdir($root);
        }
    }
}
