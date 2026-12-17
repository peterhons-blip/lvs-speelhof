<?php

namespace Tests\Feature;

use App\Services\LibraryAccess;
use App\Services\SchoolContext;
use App\Services\SchoolPortalSettings;
use App\Services\StaffAccountIdentity;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class MultiSchoolStaffIdentityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default'=>'sqlite',
            'database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null,
            'portal_tenancy.enabled'=>true,
            'portal_tenancy.platform_admin_ids'=>'11',
            'session.driver'=>'array',
            'mail.default'=>'array',
        ]);
        DB::purge('sqlite');
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('users',function(Blueprint $t){
            $t->id();
            $t->unsignedInteger('schoolid');
            $t->string('gebruikersnaam')->nullable();
            $t->string('smartschool_gebruikersnaam',50);
            $t->string('email')->nullable();
            $t->integer('groupId');
            $t->boolean('allowed_login')->default(false);
            $t->boolean('smartschool_active')->default(true);
            foreach (['gebruikersnaam','smartschool_gebruikersnaam','email'] as $column) $t->unique(['schoolid',$column]);
        });
        Schema::create('groups',function(Blueprint $t){$t->id();$t->string('groupname');});
        Schema::create('school_portal_settings',function(Blueprint $t){$t->unsignedBigInteger('school_id')->primary();$t->text('modules');});
        Schema::create('portal_role_permissions',function(Blueprint $t){$t->string('role');$t->string('permission');});
        Schema::create('school_portal_role_permissions',function(Blueprint $t){$t->unsignedBigInteger('school_id');$t->string('role');$t->string('permission');});
        Schema::create('portal_user_permissions',function(Blueprint $t){$t->unsignedBigInteger('user_id');$t->string('permission');$t->boolean('allowed');});
        DB::table('groups')->insert([['id'=>1,'groupname'=>'ICT-coördinator'],['id'=>2,'groupname'=>'leerkracht']]);
        DB::table('school_portal_settings')->insert(['school_id'=>2,'modules'=>'["lvs"]']);
        $base=['gebruikersnaam'=>'collega.test','smartschool_gebruikersnaam'=>'collega.test','email'=>'collega@example.invalid','allowed_login'=>1,'smartschool_active'=>1];
        DB::table('users')->insert([
            $base+['id'=>11,'schoolid'=>1,'groupId'=>1],
            $base+['id'=>22,'schoolid'=>2,'groupId'=>2],
        ]);
    }

    private function request(int $school): Request
    {
        $context=new SchoolContext();
        $context->bind($school);
        $this->app->instance(SchoolContext::class,$context);
        $this->app->forgetInstance(SchoolPortalSettings::class);
        $request=Request::create('https://school'.$school.'.example.invalid');
        $session=$this->app['session']->driver('array');
        $session->start();
        $session->put('ss_user',['school_id'=>$school,'principal_type'=>'staff','gebruikersnaam'=>'collega.test']);
        $request->setLaravelSession($session);
        return $request;
    }

    public function test_same_colleague_has_independent_roles_permissions_and_access_per_school(): void
    {
        $access=app(LibraryAccess::class);
        $requestA=$this->request(1);
        self::assertSame(11,$access->staffId($requestA));
        self::assertSame('ict_coordinator',$access->role($requestA));
        self::assertTrue(SchoolContext::mayManagePlatform(11));
        $requestB=$this->request(2);
        self::assertSame(22,$access->staffId($requestB));
        self::assertSame('leerkracht',$access->role($requestB));
        self::assertFalse(SchoolContext::mayManagePlatform(22));
        self::assertFalse($access->has($requestB,'beheer.staff.manage'));
        DB::table('users')->where('schoolid',2)->where('id',22)->update(['allowed_login'=>0]);
        $requestB=$this->request(2);
        self::assertNull($access->staffId($requestB));
        $requestA=$this->request(1);
        self::assertSame(11,$access->staffId($requestA));
    }

    public function test_duplicate_smartschool_username_in_the_same_school_is_rejected(): void
    {
        $this->expectException(QueryException::class);
        DB::table('users')->insert(['schoolid'=>1,'smartschool_gebruikersnaam'=>'collega.test','groupId'=>2]);
    }

    public function test_contact_email_is_reused_across_schools_but_not_for_a_second_account_within_one_school(): void
    {
        self::assertSame('collega@example.invalid',StaffAccountIdentity::emailForNewAccount(3,'collega.test','collega@example.invalid'));
        self::assertStringEndsWith('@staff.invalid',StaffAccountIdentity::emailForNewAccount(1,'other.test','collega@example.invalid'));
    }

    public function test_teacher_can_record_confidential_incidents_without_receiving_read_or_management_access(): void
    {
        $access=app(LibraryAccess::class);
        $grant=['school_id'=>2,'role'=>'leerkracht','permission'=>'lvs.meldingen.create'];
        DB::table('school_portal_role_permissions')->insert($grant);
        DB::table('portal_user_permissions')->insert([
            ['user_id'=>11,'permission'=>'lvs.meldingen.confidential.view','allowed'=>true],
            ['user_id'=>22,'permission'=>'lvs.visibility.manage','allowed'=>true],
        ]);
        $request=$this->request(2);
        self::assertTrue($access->has($request,'lvs.meldingen.confidential.create'));
        self::assertFalse($access->has($request,'lvs.meldingen.confidential.view'));
        self::assertFalse($access->has($request,'lvs.visibility.manage'));
        DB::table('portal_user_permissions')->insert(['user_id'=>22,'permission'=>'lvs.meldingen.create','allowed'=>false]);
        $next=$this->request(2);
        self::assertFalse($access->has($next,'lvs.meldingen.create'));
        self::assertFalse($access->has($next,'lvs.meldingen.confidential.create'));
    }

    public function test_student_and_coaccount_never_inherit_cached_staff_access_for_same_username(): void
    {
        $access=app(LibraryAccess::class);
        $request=$this->request(1);
        self::assertTrue($access->has($request,'lvs.view'));
        foreach (['leerling','coaccount'] as $principal) {
            $request->session()->put('ss_user.principal_type',$principal);
            self::assertNull($access->role($request));
            self::assertNull($access->staffId($request));
            self::assertFalse($access->has($request,'lvs.view'));
            self::assertFalse($access->has($request,'lvs.meldingen.confidential.view'));
        }
    }

    public function test_search_excludes_foreign_and_inactive_pupils_and_foreign_class_names(): void
    {
        DB::statement('create table leerlingen (id integer, schoolid integer, klasid integer, active integer, naam text, voornaam text)');
        DB::statement('create table klassen (id integer, schoolid integer, klasnaam text)');
        DB::insert("insert into klassen values (5,1,'Andere campus'),(6,2,'Eigen klas')");
        DB::insert("insert into leerlingen values (1,1,5,1,'Test','A'),(2,2,6,0,'Test','B'),(3,2,5,1,'Test','C'),(4,2,6,1,'Test','D')");
        DB::table('school_portal_role_permissions')->insert(['school_id'=>2,'role'=>'leerkracht','permission'=>'lvs.view']);
        $request=$this->request(2);
        $request->query->set('q','Test');
        $response=(new \App\Http\Controllers\MyClassesController())->search($request,app(LibraryAccess::class));
        self::assertSame(['C Test','D Test'],array_column($response->getData(true),'name'));
        self::assertSame([null,'Eigen klas'],array_column($response->getData(true),'class'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }
}
