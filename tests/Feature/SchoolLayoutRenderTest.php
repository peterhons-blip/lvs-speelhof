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
            foreach (['portal_host','smartschool_host','oauth_client_id','oauth_client_secret','soap_accesscode','soap_path','smartschool_sender'] as $field) $t->string($field)->nullable();
        });
        Schema::create('scholen',function(Blueprint $t){$t->id();$t->string('schoolnaam');$t->unsignedInteger('instellingsnummer');});
        DB::table('scholen')->insert([
            ['id'=>1,'schoolnaam'=>'Testschool A','instellingsnummer'=>900001],
            ['id'=>2,'schoolnaam'=>'Testschool B','instellingsnummer'=>900002],
        ]);
        Schema::create('school_portal_audit',function(Blueprint $t){$t->id();});
        Schema::create('school_sync_settings',function(Blueprint $t){$t->unsignedBigInteger('school_id')->primary();});
        Schema::create('school_task_settings',function(Blueprint $t){$t->unsignedBigInteger('school_id');$t->string('task_key');$t->boolean('enabled');$t->string('run_at')->nullable();});
        DB::table('school_portal_settings')->insert([
            'school_id'=>2,'portal_name'=>'Testportaal B','school_name'=>'Testschool B',
            'campus'=>'Testcampus B','city'=>'Testgemeente','modules'=>'["lvs","bibliotheek","persoonlijke_bibliotheek","ema"]',
            'portal_host'=>'school-b.example.be','smartschool_host'=>'test-b.smartschool.be',
            'oauth_client_id'=>'demo-client','oauth_client_secret'=>'never-render-oauth-secret',
            'soap_accesscode'=>'never-render-soap-secret','soap_path'=>'/Webservices/V3?wsdl',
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

    public function test_platform_overview_and_settings_render_for_authorized_admin_without_secrets(): void
    {
        $context=new SchoolContext();
        $context->bind(1);
        $this->app->instance(SchoolContext::class,$context);
        config(['portal_tenancy.platform_admin_ids'=>'11','app.url'=>'https://school-a.example.be',
            'portal_tenancy.hosts_json'=>'{"school-a.example.be":1,"school-b.example.be":2}']);
        $this->withSession(['ss_user'=>$this->identity('collega','Collega A',11,'ICT-coördinator',1)])
            ->get('/platform/scholen')->assertOk()->assertSee('Geregistreerde scholen')
            ->assertSee('school-b.example.be')->assertSee('Voorbereiding');
        $this->get('/platform/scholen/2/instellen')->assertOk()->assertSee('Schoolidentiteit')
            ->assertSee('Smartschool-koppeling')->assertSee('Synchronisaties')->assertSee('Geplande taken')
            ->assertSee('Schoollogo')->assertSee('https://school-b.example.be/auth/smartschool/callback')
            ->assertDontSee('never-render-oauth-secret')->assertDontSee('never-render-soap-secret');
        $this->get('/platform/scholen/nieuw')->assertOk()->assertSee('School registreren');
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

    public function test_daily_task_overview_renders_chronologically_for_ict(): void
    {
        $context=new SchoolContext();
        $context->bind(1);
        $this->app->instance(SchoolContext::class,$context);
        config(['portal_tenancy.platform_admin_ids'=>'11','app.timezone'=>'UTC']);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-16 09:00:00','Europe/Brussels'));
        Schema::create('scheduled_task_runs',function(Blueprint $t){
            $t->id(); $t->unsignedBigInteger('school_id'); $t->string('task_key'); $t->string('status');
            $t->dateTime('started_at'); $t->dateTime('finished_at')->nullable(); $t->text('summary')->nullable();
        });
        Schema::create('nightly_report_settings',fn(Blueprint $t)=>$t->unsignedBigInteger('school_id')->primary());
        DB::table('scheduled_task_runs')->insert(['school_id'=>1,'task_key'=>'birthdays','status'=>'completed',
            'started_at'=>'2026-12-16 01:00:00','finished_at'=>'2026-12-16 01:01:00','summary'=>'Fictieve taak voltooid.']);
        $this->withSession(['ss_user'=>$this->identity('collega','Collega A',11,'ICT-coördinator',1)])
            ->get('/beheer/geplande-taken')->assertOk()
            ->assertSee('Vannacht en vandaag')->assertSee('Geen registratie')->assertSee('Fictieve taak voltooid.')
            ->assertSeeInOrder(['01:00','18-jarigen en co-accounts','02:00','Verjaardagsberichten','03:00','Leerlingensynchronisatie'])
            ->assertSeeInOrder(['Testen','Instellingen voor AD en rapportmail','Alle geregistreerde uitvoeringen'])->assertSee('Technisch log')
            ->assertSee('Laatste controle')->assertDontSee('Uitvoering bevestigen')->assertSee('Test EMA-wachtrij')->assertSee('Instellingen testen')->assertDontSee('<details class="library-form-card night-settings',false);
        $this->post('/beheer/geplande-taken/uitvoeren',['task'=>'birthdays','confirm'=>1,'day'=>'2026-12-16'])->assertForbidden();
        \Illuminate\Support\Facades\Artisan::shouldReceive('call')->once()
            ->with('smartschool:sync-leerlingen',['--dry-run'=>true,'--skip-scancodes'=>true,'--schoolid'=>1])->andReturn(0);
        \Illuminate\Support\Facades\Artisan::shouldReceive('output')->once()->andReturn('Processed=12, failed_classes=0 fictieve-naam');
        $this->post('/beheer/geplande-taken/test',['test'=>'student_sync'])->assertRedirect()
            ->assertSessionHas('task_preview',fn($result)=>$result['ok'] && str_contains($result['message'],'12') && !str_contains($result['message'],'fictieve-naam'));
        self::assertSame(1,DB::table('scheduled_task_runs')->count());
    }

    public function test_student_directory_renders_scoped_filters_and_bulk_controls(): void
    {
        Schema::table('leerlingen',function(Blueprint $t){
            $t->string('stamnummer')->nullable();
            $t->string('InformatInternNr')->nullable();
        });
        Route::get('/__test-student-directory',[\App\Http\Controllers\StudentManagementController::class,'index'])->middleware('web');
        $this->withSession(['ss_user'=>$this->identity('ict.b','Beheerder B',22,'ICT-coördinator')])
            ->get('/__test-student-directory?status=active')->assertOk()
            ->assertSee('Leerlingenbeheer')->assertSee('ZichtbaarB')->assertDontSee('GeheimA')
            ->assertSee('directory-tab is-current',false)->assertSee('id="students-bulk-form"',false)
            ->assertSee('Portaalrechten wijzigen')->assertSee('Aanmeldbrieven');

        DB::table('school_portal_role_permissions')->insert([
            'school_id'=>2,'role'=>'leerkracht','permission'=>'beheer.students.manage',
        ]);
        $this->withSession(['ss_user'=>$this->identity('collega','Collega B',21,'leerkracht')])
            ->get('/__test-student-directory?status=active')->assertOk()
            ->assertSee('ZichtbaarB')->assertDontSee('GeheimA')
            ->assertDontSee('id="students-bulk-form"',false)->assertDontSee('name="ids[]"',false);
    }

    public function test_letter_status_is_visible_on_ict_student_dossier_including_inactive_students(): void
    {
        (require database_path('migrations/2026_12_17_120000_create_student_access_letters.php'))->up();
        Schema::create('portal_student_permissions',function(Blueprint $t){$t->unsignedBigInteger('leerling_id');$t->string('permission');$t->boolean('allowed');});
        Schema::create('portal_role_permissions',function(Blueprint $t){$t->string('role');$t->string('permission');});
        DB::table('student_access_letters')->insert(['school_id'=>2,'student_id'=>21,'status'=>'existing','created_at'=>now(),'updated_at'=>now()]);
        Route::get('/__test-student-detail/{student}',[\App\Http\Controllers\StudentManagementController::class,'show'])->middleware('web');
        $this->withSession(['ss_user'=>$this->identity('ict.b','Beheerder B',22,'ICT-coördinator')])
            ->get('/__test-student-detail/21')->assertOk()
            ->assertSeeInOrder(['ZichtbaarB','Aanmeldbrief: Bestaand · geen nieuwe brief nodig','Smartschoolgegevens'])
            ->assertSee('Wachtwoord instellen en brief genereren');
        DB::table('leerlingen')->where('id',21)->update(['active'=>0]);
        $this->get('/__test-student-detail/21')->assertOk()
            ->assertSee('Aanmeldbrief: Bestaand · geen nieuwe brief nodig')->assertDontSee('Wachtwoord instellen en brief genereren');
        DB::table('school_portal_role_permissions')->insert(['school_id'=>2,'role'=>'leerkracht','permission'=>'beheer.students.manage']);
        $this->withSession(['ss_user'=>$this->identity('collega','Collega B',21,'leerkracht')])
            ->get('/__test-student-detail/21')->assertOk()->assertDontSee('Aanmeldbrief:');
    }

    public function test_letter_history_uses_the_portal_pagination_without_default_svg(): void
    {
        Route::get('/__test-letter-history',fn()=>view('beheer.students.letters',[
            'ready'=>true,'autoReady'=>true,
            'settings'=>['recipient'=>'','signer'=>'Test','contact'=>'','footer'=>'','track_new'=>true,'auto_new'=>true],
            'records'=>new \Illuminate\Pagination\LengthAwarePaginator([],31,30,1,['path'=>'/__test-letter-history']),
        ]))->middleware('web');
        $this->withSession(['ss_user'=>$this->identity('ict.b','Beheerder B',22,'ICT-coördinator')])
            ->get('/__test-letter-history')->assertOk()->assertSee('portal-users-pagination',false)
            ->assertSee('Volgende')->assertDontSee('Showing');
    }

    public function test_both_campuses_keep_the_module_menu_and_target_school_on_connection_pages(): void
    {
        $context=new SchoolContext();
        $context->bind(1);
        $this->app->instance(SchoolContext::class,$context);
        config(['portal_tenancy.platform_admin_ids'=>'11','app.url'=>'https://school-a.example.be',
            'portal_tenancy.hosts_json'=>'{"school-a.example.be":1,"school-b.example.be":2}']);
        Schema::create('school_connections',function(Blueprint $t){
            $t->integer('school_id'); $t->string('kind'); $t->text('payload');
        });
        foreach ([1,2] as $school) {
            foreach (['smtp','smartschool'] as $kind) {
                $url="https://test-$school.smartschool.be";
                $values=$kind==='smtp' ? ['password'=>'hidden-password','host'=>'smtp.example.invalid','port'=>587]
                    : ['url'=>$url,'wsdl'=>$url.'/Webservices/V3?wsdl','identifier'=>'username','sender'=>'test',
                        'accesscode'=>'hidden-access','client_id'=>'test','client_secret'=>'hidden-client'];
                DB::table('school_connections')->insert(['school_id'=>$school,'kind'=>$kind,
                    'payload'=>\Illuminate\Support\Facades\Crypt::encryptString(json_encode(compact('school','kind','values')))]);
            }
        }
        $this->withSession(['ss_user'=>$this->identity('collega','Collega A',11,'ICT-coördinator',1)]);
        foreach ([1,2] as $school) {
            foreach (['smtp','smartschool'] as $kind) {
                $response=$this->get("/platform/scholen/$school/koppeling/$kind")->assertOk()
                    ->assertSee('aria-label="Modules"',false)->assertSee('WERKOMGEVING')
                    ->assertDontSee('aria-label="Schoolinstellingen"',false)
                    ->assertDontSee('hidden-password')->assertDontSee('hidden-access')->assertDontSee('hidden-client')
                    ->assertSee('action="'.route('platform.connections',[$school,$kind]).'"',false);
                foreach (['smtp','smartschool'] as $target) {
                    $response->assertSee('href="'.route('platform.connections',[$school,$target]).'"',false);
                }
                if ($school===2) $response->assertSee('Je beheert Testschool B')->assertSee('Testcampus B');
                else $response->assertDontSee('Je beheert Testschool B');
            }
        }
        $this->get('/platform/scholen/2/instellen')->assertOk()->assertSee('aria-label="Modules"',false)
            ->assertSee('href="'.route('platform.connections',[2,'smtp']).'"',false);
    }
}
