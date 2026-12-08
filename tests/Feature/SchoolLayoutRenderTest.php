<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveSchoolContext;
use App\Services\SchoolContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class SchoolLayoutRenderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default'=>'sqlite',
            'database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null,
            'portal_tenancy.enabled'=>true,
            'portal_tenancy.local_demo'=>false,
            'portal_tenancy.platform_admin_ids'=>'',
            'session.driver'=>'array',
            'mail.default'=>'array',
            'lvs_performance.enabled'=>false,
        ]);
        DB::purge('sqlite');
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('school_portal_settings',function(Blueprint $t){
            $t->unsignedBigInteger('school_id')->primary();
            $t->string('portal_name');
            $t->string('school_name');
            $t->string('campus');
            $t->string('city');
            $t->text('modules');
        });
        DB::table('school_portal_settings')->insert([
            'school_id'=>2,'portal_name'=>'Testportaal B','school_name'=>'Testschool B',
            'campus'=>'Testcampus B','city'=>'Testgemeente','modules'=>'["lvs","bibliotheek","persoonlijke_bibliotheek","ema"]',
        ]);
        Schema::create('groups',function(Blueprint $t){$t->id();$t->string('groupname');});
        Schema::create('users',function(Blueprint $t){
            $t->id();$t->unsignedInteger('schoolid');$t->unsignedBigInteger('groupId');
            $t->string('voornaam');$t->string('name');$t->string('smartschool_gebruikersnaam');
            $t->boolean('allowed_login');$t->boolean('smartschool_active');
        });
        DB::table('groups')->insert([['id'=>1,'groupname'=>'ICT-coördinator'],['id'=>2,'groupname'=>'leerkracht']]);
        foreach ([[11,1,1,'collega','Collega A'],[12,1,2,'leraar.a','AlleenSchoolA'],[21,2,2,'collega','Collega B'],[22,2,1,'ict.b','Beheerder B']] as [$id,$school,$group,$login,$name]) {
            DB::table('users')->insert(['id'=>$id,'schoolid'=>$school,'groupId'=>$group,'voornaam'=>'Test','name'=>$name,
                'smartschool_gebruikersnaam'=>$login,'allowed_login'=>1,'smartschool_active'=>1]);
        }
        Schema::create('klassen',function(Blueprint $t){$t->id();$t->unsignedInteger('schoolid');$t->string('klasnaam');});
        Schema::create('leerlingen',function(Blueprint $t){
            $t->id();$t->unsignedInteger('schoolid');$t->unsignedBigInteger('klasid');
            $t->string('voornaam');$t->string('naam');$t->string('gebruikersnaam');$t->date('geboortedatum');$t->boolean('active');
        });
        DB::table('klassen')->insert([['id'=>11,'schoolid'=>1,'klasnaam'=>'Klas A'],['id'=>21,'schoolid'=>2,'klasnaam'=>'Klas B']]);
        DB::table('leerlingen')->insert([
            ['id'=>11,'schoolid'=>1,'klasid'=>11,'voornaam'=>'Leerling','naam'=>'GeheimA','gebruikersnaam'=>'pupil','geboortedatum'=>'2012-01-15','active'=>1],
            ['id'=>21,'schoolid'=>2,'klasid'=>21,'voornaam'=>'Leerling','naam'=>'ZichtbaarB','gebruikersnaam'=>'pupil','geboortedatum'=>'2012-01-15','active'=>1],
        ]);
        Schema::create('school_portal_role_permissions',function(Blueprint $t){$t->unsignedBigInteger('school_id');$t->string('role');$t->string('permission');});
        foreach (['lvs.dashboard.view','lvs.view','persoonlijke_bibliotheek.view','persoonlijke_bibliotheek.catalog.view','ema.view'] as $permission) {
            DB::table('school_portal_role_permissions')->insert(['school_id'=>2,'role'=>'leerkracht','permission'=>$permission]);
        }
        app(SchoolContext::class)->bind(2);
        // Only bypass the release middleware in this isolated test. Render the
        // real Blade templates with school-specific authorization and session.
        $this->withoutMiddleware(ResolveSchoolContext::class);
        Route::get('/__test-school-layout',fn()=>view('home',[
            'lvs'=>['leerlingen'=>1],'personalLibrary'=>['Titels in catalogus'=>1],
        ]))->middleware('web');
    }

    private function identity(string $username,string $name,int $id,string $role,int $school=2): array
    {
        return ['school_id'=>$school,'id'=>(string)$id,'principal_type'=>'staff','gebruikersnaam'=>$username,'voornaam'=>'Test','naam'=>$name,'groupname'=>$role];
    }

    public function test_public_school_login_renders(): void
    {
        $this->get('/__test-school-layout')->assertOk()->assertSee('Testportaal B')->assertSee('Aanmelden via Smartschool');
    }

    public function test_secondary_school_teacher_dashboard_renders(): void
    {
        $this->withSession(['ss_user'=>$this->identity('collega','Collega B',21,'leerkracht')])
            ->get('/__test-school-layout')->assertOk()->assertSee('Testportaal B')->assertSee('Welkom, Test!')
            ->assertSee('Mijn bibliotheek')->assertDontSee('Platformbeheer')->assertDontSee('Inloggen als');
    }

    public function test_platform_button_is_in_account_bar_for_explicitly_authorized_ict(): void
    {
        $context=new SchoolContext();
        $context->bind(1);
        $this->app->instance(SchoolContext::class,$context);
        config(['portal_tenancy.platform_admin_ids'=>'11']);
        $response=$this->withSession(['ss_user'=>$this->identity('collega','Collega A',11,'ICT-coördinator',1)])
            ->get('/__test-school-layout')->assertOk()->assertSee('Platformbeheer');
        $html=$response->getContent();
        self::assertStringContainsString('portal-platform-link',$html);
        self::assertLessThan(strpos($html,'WERKOMGEVING'),strpos($html,'portal-platform-link'));
    }

    public function test_secondary_ict_cannot_open_platform_management_even_with_allowlisted_id(): void
    {
        config(['portal_tenancy.platform_admin_ids'=>'22']);
        $this->withSession(['ss_user'=>$this->identity('ict.b','Beheerder B',22,'ICT-coördinator')])
            ->get('/platform/scholen')->assertForbidden();
    }

    public function test_secondary_ict_picker_only_displays_own_school(): void
    {
        $this->withSession(['ss_user'=>$this->identity('ict.b','Beheerder B',22,'ICT-coördinator')])
            ->get('/__test-school-layout')->assertOk()->assertSee('Inloggen als')->assertSee('Collega B')
            ->assertSee('ZichtbaarB')->assertDontSee('AlleenSchoolA')->assertDontSee('GeheimA')->assertDontSee('Platformbeheer');
    }
}
