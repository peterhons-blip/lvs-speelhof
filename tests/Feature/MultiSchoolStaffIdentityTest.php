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
}
