<?php

namespace Tests\Feature;

use App\Services\LocalSchoolDemo;
use App\Services\SchoolContext;
use App\Services\SchoolPortalSettings;
use App\Services\SchoolTaskPlan;
use Illuminate\Http\Request;
use Tests\TestCase;

final class LocalSchoolDemoTest extends TestCase
{
    public function test_demo_flag_is_not_a_production_school_release(): void
    {
        config(['portal_tenancy.local_demo'=>true]);
        self::assertFalse(LocalSchoolDemo::safeDatabase()); // APP_ENV=testing
        self::assertSame([],SchoolContext::releasedSchools());
        self::assertSame([],SchoolTaskPlan::schedules());
        self::assertFalse(SchoolTaskPlan::mayExecute(1,'birthdays'));
        self::assertFalse(app(SchoolPortalSettings::class)->externalMessagesAllowed());
        $this->artisan('portal:demo-seed',['--apply'=>true])->assertFailed();
    }

    public function test_demo_request_must_be_loopback(): void
    {
        config(['portal_tenancy.local_demo'=>true,'portal_tenancy.enabled'=>true]);
        $request=Request::create('http://lvs-b.test', 'GET',[],[],[],['REMOTE_ADDR'=>'192.0.2.1']);
        self::assertFalse(LocalSchoolDemo::allowsRequest($request,2));
    }

    public function test_smartschool_oauth_and_soap_are_disabled_in_demo_mode(): void
    {
        config(['portal_tenancy.local_demo'=>true]);
        $settings=app(SchoolPortalSettings::class);
        foreach (['oauth','soap'] as $method) {
            try {
                $settings->$method();
                self::fail('External configuration was available in demo mode.');
            } catch (\RuntimeException $exception) {
                self::assertStringContainsString('uitgeschakeld',$exception->getMessage());
            }
        }
    }

    public function test_legacy_preflight_refuses_non_mariadb_database(): void
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null]);
        \Illuminate\Support\Facades\DB::purge('sqlite');
        $this->artisan('portal:multischool-preflight')->assertFailed();
    }

    public function test_default_release_gate_is_unchanged(): void
    {
        config(['portal_tenancy.local_demo'=>false]);
        self::assertSame([1],SchoolContext::releasedSchools());
        self::assertFalse(SchoolContext::canRunSchool(2));
    }
}
