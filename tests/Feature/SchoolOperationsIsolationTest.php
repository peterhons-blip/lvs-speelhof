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
}
