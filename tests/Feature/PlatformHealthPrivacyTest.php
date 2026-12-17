<?php

namespace Tests\Feature;

use App\Http\Controllers\PlatformSchoolsController;
use App\Http\Controllers\StudentPhotoController;
use App\Services\{LibraryAccess,PlatformHealth,SchoolContext,WindowsOperationsStatus};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class PlatformHealthPrivacyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'health_test','database.connections.health_test'=>[
            'driver'=>'sqlite','database'=>':memory:','prefix'=>'',
        ],'portal_tenancy.platform_admin_ids'=>'11','portal_tenancy.local_demo'=>false,
            'portal_tenancy.enabled'=>false,'cache.default'=>'array','session.driver'=>'array',
            'lvs_performance.status_directory'=>null,'app.timezone'=>'UTC']);
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
    }

    private function actor(int $school, string $role, int $id=11, array $session=[]): array
    {
        $context=new SchoolContext();
        $context->bind($school);
        $this->app->instance(SchoolContext::class,$context);
        $request=Request::create('/platform/scholen?health=1');
        $store=$this->app['session']->driver('array');
        $store->flush();
        $store->put($session);
        $request->setLaravelSession($store);
        $this->app->instance('request',$request);
        $access=\Mockery::mock(LibraryAccess::class);
        $access->shouldReceive('role')->andReturn($role);
        $access->shouldReceive('staffId')->andReturn($id);
        return [$request,$access];
    }

    private function denied(int $code,callable $action): void
    {
        try { $action(); self::fail('Toegang had geweigerd moeten worden.'); }
        catch (HttpExceptionInterface $e) { self::assertSame($code,$e->getStatusCode()); }
    }

    public function test_direct_health_access_requires_primary_platform_admin_outside_preview(): void
    {
        foreach ([
            [1,'leerkracht',11,[]],[1,'directie',11,[]],[1,'ict_coordinator',12,[]],
            [2,'ict_coordinator',11,[]],[1,'ict_coordinator',11,['portal_preview'=>true]],
            [1,'ict_coordinator',11,['ss_user'=>['link_uuid'=>'linked']]],
        ] as $case) {
            [$request,$access]=$this->actor(...$case);
            $this->denied(403,fn()=>(new PlatformSchoolsController())->index($request,$access));
        }
    }

    public function test_photo_access_requires_permission_same_school_and_history_rights(): void
    {
        DB::statement('create table leerlingen (id integer, schoolid integer, active integer, InformatInternNr text)');
        DB::insert('insert into leerlingen values (1,1,1,null),(2,2,1,null),(3,2,0,null)');
        $photos=new StudentPhotoController();
        [$request,$access]=$this->actor(2,'leerkracht');
        $access->shouldReceive('has')->andReturn(false);
        $this->denied(403,fn()=>$photos->show($request,$access,2));
        [$request,$access]=$this->actor(2,'leerkracht');
        $access->shouldReceive('has')->andReturnUsing(fn($r,$permission)=>$permission==='lvs.view');
        $this->denied(404,fn()=>$photos->show($request,$access,1));
        $this->denied(404,fn()=>$photos->show($request,$access,3));
        self::assertTrue($photos->show($request,$access,2)->headers->hasCacheControlDirective('no-store'));
    }

    public function test_health_shows_only_operational_metadata_and_latest_school_run(): void
    {
        [$request,$access]=$this->actor(1,'ict_coordinator');
        DB::statement('create table scholen (id integer, schoolnaam text)');
        DB::insert("insert into scholen values (1,'Campus A'),(2,'Campus B')");
        DB::statement('create table scheduled_task_runs (id integer,school_id integer,task_key text,started_at text,status text,summary text)');
        DB::statement('create table jobs (queue text, available_at integer, reserved_at integer, payload text)');
        DB::statement('create table failed_jobs (queue text, failed_at text, exception text)');
        DB::table('jobs')->insert(['queue'=>'smartschool-sync','available_at'=>now()->timestamp-900,'payload'=>'PRIVATE_PAYLOAD']);
        DB::table('failed_jobs')->insert(['queue'=>'bibliotheek','failed_at'=>now(),'exception'=>'PRIVATE_ERROR']);
        foreach ([[1,1,'failed'],[2,1,'completed'],[3,2,'failed']] as [$id,$school,$status]) {
            DB::table('scheduled_task_runs')->insert(['id'=>$id,'school_id'=>$school,'task_key'=>'student_sync',
                'started_at'=>now('UTC'),'status'=>$status,'summary'=>'PRIVATE_SUMMARY']);
        }
        DB::statement('create table school_portal_settings (school_id integer, school_name text, campus text)');
        DB::insert("insert into school_portal_settings values (1,'Testschool Campus A','Campus A'),(2,'Testschool','Campus B')");
        $health=new PlatformHealth();
        $campuses=$health->campuses();
        self::assertSame(['Testschool Campus A','Testschool Campus B'],array_column($campuses,'name'));
        self::assertSame('Voltooid',collect($campuses[0]['rows'])->firstWhere('label','Leerlingensynchronisatie')['status']);
        self::assertSame('Uit',collect($campuses[1]['rows'])->firstWhere('label','Leerlingensynchronisatie')['status']);
        $windows=\Mockery::mock(WindowsOperationsStatus::class);
        $windows->shouldReceive('backup')->andReturn(['age'=>7201,'local'=>'ok','external'=>'failed','bytes'=>99,'file'=>'PRIVATE_FILE']);
        $this->app->instance(WindowsOperationsStatus::class,$windows);
        $shared=collect($health->shared($windows))->keyBy('label');
        self::assertSame('warn',$shared['Lokale back-up']['state']);
        self::assertSame('bad',$shared['Azure-back-up']['state']);
        self::assertSame('warn',$shared['Smartschool-wachtrij']['state']);
        self::assertSame('warn',$shared['Bibliotheekwachtrij']['state']);
        self::assertStringNotContainsString('PRIVATE_',json_encode([$shared,$campuses],JSON_THROW_ON_ERROR));

        // Render the actual view with a minimal shell, without unrelated navigation queries.
        $root=sys_get_temp_dir().'/lvs-health-'.bin2hex(random_bytes(8));
        mkdir($root.'/layouts',0700,true);
        try {
            file_put_contents($root.'/layouts/app.blade.php',"@yield('content')");
            view()->getFinder()->prependLocation($root);
            $response=(new PlatformSchoolsController())->index($request,$access);
            self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
            self::assertStringContainsString('Campus B',$response->getContent());
            self::assertStringNotContainsString('PRIVATE_',$response->getContent());
        } finally {
            unlink($root.'/layouts/app.blade.php');
            rmdir($root.'/layouts');
            rmdir($root);
        }
    }

    public function test_missing_execution_after_grace_period_in_brussels_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-18 04:14:00','UTC'));
        $task=['label'=>'AD','key'=>'ad_sync','time'=>'05:00','enabled'=>true,'released'=>true];
        $run=(object)['started_at'=>'2026-12-17 04:00:00','status'=>'completed'];
        $health=new PlatformHealth();
        self::assertSame('ok',$health->daily($task,$run)['state']);
        $this->travel(2)->minutes();
        self::assertSame('warn',$health->daily($task,$run)['state']);
        self::assertSame('warn',$health->daily($task,null)['state']);
        $run->status='failed';
        self::assertSame('bad',$health->daily($task,$run)['state']);
    }
}
