<?php

namespace Tests\Feature;

use App\Services\CentralSchoolDirectory;
use App\Services\CentralSchoolSession as Central;
use App\Services\SchoolContext;
use App\Services\SchoolPortalLink;
use App\Services\SchoolPortalSlug;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CentralSchoolLoginTest extends TestCase
{
    private const ORIGIN='https://portal.example.be';
    private const CALLBACK=self::ORIGIN.'/auth/smartschool/callback';
    private const STATE='synthetic-state-for-test';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url'=>self::ORIGIN,
            'database.default'=>'sqlite',
            'database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null,
            'portal_tenancy.enabled'=>true,
            'portal_tenancy.central'=>true,
            'portal_tenancy.local_demo'=>false,
            'portal_tenancy.primary_slug'=>'testschool-a',
            'portal_tenancy.default_school_id'=>1,
            'portal_tenancy.name'=>'Testportaal A',
            'portal_tenancy.campus'=>'Testcampus A',
            'portal_tenancy.school_name'=>'Testschool A',
            'portal_tenancy.platform_admin_ids'=>'11',
            'session.driver'=>'array',
            'session.domain'=>null,
            'session.secure'=>true,
            'session.block'=>true,
            'session.block_store'=>'array',
            'mail.default'=>'array',
            'services.smartschool.url'=>'https://test-a.smartschool.be',
            'services.smartschool.client_id'=>'synthetic-client',
            'services.smartschool.client_secret'=>'synthetic-secret',
            'services.smartschool.redirect_uri'=>self::CALLBACK,
            'lvs_performance.enabled'=>false,
        ]);
        DB::purge('sqlite');
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        Http::preventStrayRequests();
        Schema::create('scholen',fn(Blueprint $t)=>[$t->id(),$t->string('schoolnaam'),$t->unsignedInteger('instellingsnummer')->default(900001)]);
        (require database_path('migrations/2026_12_08_080000_create_platform_login_settings.php'))->up();
        Schema::create('school_portal_audit',fn(Blueprint $t)=>[$t->id(),$t->unsignedBigInteger('school_id'),$t->unsignedBigInteger('actor_id'),$t->string('event'),$t->text('changed_fields'),$t->timestamp('created_at')]);
        DB::table('scholen')->insert([['id'=>1,'schoolnaam'=>'Testschool A'],['id'=>2,'schoolnaam'=>'Testschool B']]);
        Schema::create('school_portal_settings',function(Blueprint $t){
            $t->unsignedBigInteger('school_id')->primary();
            $t->string('school_name');
            $t->string('portal_slug')->nullable()->unique();
            $t->string('portal_host')->nullable();
            $t->string('smartschool_host');
            $t->string('portal_name')->default('Testportaal B');
            $t->string('campus')->nullable();
            $t->string('city')->nullable();
            $t->text('modules');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        DB::table('school_portal_settings')->insert(['school_id'=>2,'school_name'=>'Testschool B',
            'portal_slug'=>'testschool-b','smartschool_host'=>'test-b.smartschool.be','modules'=>'["lvs","bibliotheek"]']);
        Schema::create('groups',fn(Blueprint $t)=>[$t->id(),$t->string('groupname')]);
        DB::table('groups')->insert([['id'=>1,'groupname'=>'ICT-coördinator'],['id'=>2,'groupname'=>'leerkracht']]);
        Schema::create('users',function(Blueprint $t){
            $t->id();$t->unsignedInteger('schoolid');$t->unsignedBigInteger('groupId');
            $t->string('smartschool_gebruikersnaam');$t->string('voornaam');$t->string('name');
            $t->boolean('allowed_login')->default(true);$t->boolean('smartschool_active')->default(true);
            $t->unique(['schoolid','smartschool_gebruikersnaam']);
        });
        DB::table('users')->insert([
            ['id'=>11,'schoolid'=>1,'groupId'=>1,'smartschool_gebruikersnaam'=>'collega','voornaam'=>'Alex','name'=>'Test'],
            ['id'=>22,'schoolid'=>2,'groupId'=>2,'smartschool_gebruikersnaam'=>'collega','voornaam'=>'Alex','name'=>'Test'],
        ]);
        Schema::create('klassen',function(Blueprint $t){$t->id();$t->unsignedInteger('schoolid');$t->string('klasnaam');});
        Schema::create('leerlingen',function(Blueprint $t){
            $t->id();$t->unsignedInteger('schoolid');$t->unsignedBigInteger('klasid');
            $t->string('voornaam');$t->string('naam');$t->string('gebruikersnaam');$t->date('geboortedatum');$t->boolean('active');
        });
        // Exercise the real HTTP middleware and controllers. Only this test
        // directory simulates two released schools; production release is unchanged.
        $this->app->instance(CentralSchoolDirectory::class,new class extends CentralSchoolDirectory {
            public function available(): Collection
            {
                return collect([
                    1=>(object)['id'=>1,'name'=>'Testschool A','host'=>'test-a.smartschool.be','slug'=>'testschool-a'],
                    2=>(object)['id'=>2,'name'=>'Testschool B','host'=>'test-b.smartschool.be','slug'=>'testschool-b'],
                ]);
            }
        });
        Route::get('/__central/dashboard',fn()=>view('home'))->middleware('web');
        Route::get('/__central/context',function(){
            return response()->json(['school'=>SchoolContext::id(),'identity'=>session('ss_user')]);
        })->middleware('web');
    }

    private function identity(int $school,string $providerId='shared-test-id'): array
    {
        return ['school_id'=>$school,'id'=>$providerId,'local_staff_id'=>$school===1?11:22,
            'principal_type'=>'staff','gebruikersnaam'=>'collega','voornaam'=>'Alex','naam'=>'Test',
            'platform'=>$school===1?'test-a.smartschool.be':'test-b.smartschool.be',
            'central_verified_at'=>time(),'groupname'=>$school===1?'ICT-coördinator':'leerkracht'];
    }

    private function pending(int $school,array $extra=[]): array
    {
        return $extra+[
            Central::PENDING=>$school,'smartschool_oauth_school'=>$school,
            'smartschool_oauth_started'=>time(),'smartschool_oauth_state'=>self::STATE,
        ];
    }

    private function provider(string $host,string $id='shared-test-id'): void
    {
        Http::fake([
            'https://oauth.smartschool.be/OAuth/index/token'=>Http::response(['access_token'=>'synthetic-token']),
            'https://oauth.smartschool.be/Api/V1/userinfo'=>Http::response([
                'userID'=>$id,'username'=>'collega','name'=>'Alex','surname'=>'Test',
                'platform'=>$host,'isMainAccount'=>true,'isCoAccount'=>false,
            ]),
        ]);
    }

    public function test_production_directory_does_not_release_second_school(): void
    {
        self::assertSame([1],(new CentralSchoolDirectory())->available()->keys()->all());
        self::assertFalse(SchoolContext::canRunSchool(2));
    }

    public function test_unique_login_link_renders_without_authorizing_the_school(): void
    {
        $this->get(self::ORIGIN.'/s/testschool-b/login')->assertOk()
            ->assertSee('Testschool B')->assertSee('Aanmelden via Smartschool')
            ->assertSessionMissing('ss_user');
        Http::assertNothingSent();
        self::assertSame(self::ORIGIN.'/s/testschool-b/login',SchoolPortalLink::forSchool(2,'Testschool B',null));
    }

    public function test_primary_login_uses_original_branded_layout_and_secure_school_post(): void
    {
        $this->get(self::ORIGIN.'/s/testschool-a/login')->assertOk()
            ->assertSee('Testportaal A')->assertSee('TESTCAMPUS A')->assertSee('Testschool A')
            ->assertSee('portal-login-art')->assertSee('images/logo.jpg')
            ->assertSee('name="_token"',false)->assertSee(self::ORIGIN.'/scholen-kiezen/1')
            ->assertSee('Aanmelden via Smartschool')->assertSee('Andere school kiezen')
            ->assertSessionMissing('ss_user');
        Http::assertNothingSent();
    }

    public function test_root_defaults_to_configured_released_school_without_authenticating(): void
    {
        $this->get(self::ORIGIN.'/')->assertRedirect(self::ORIGIN.'/s/testschool-a/login')
            ->assertSessionMissing('ss_user')->assertSessionMissing(Central::PENDING);
        Http::assertNothingSent();
    }

    public function test_root_defaults_to_another_released_school_when_configured(): void
    {
        config(['portal_tenancy.default_school_id'=>2]);
        $this->get(self::ORIGIN.'/')->assertRedirect(self::ORIGIN.'/s/testschool-b/login');
        Http::assertNothingSent();
    }

    public function test_root_stays_neutral_without_a_released_default_school(): void
    {
        config(['portal_tenancy.default_school_id'=>99]);
        $this->get(self::ORIGIN.'/')->assertRedirect(self::ORIGIN.'/scholen-kiezen');
        Http::assertNothingSent();
    }

    public function test_database_default_school_overrides_environment(): void
    {
        DB::table('platform_login_settings')->insert(['id'=>1,'default_school_id'=>2,'updated_by'=>11]);
        $this->get(self::ORIGIN.'/')->assertRedirect(self::ORIGIN.'/s/testschool-b/login')->assertSessionMissing('ss_user');
        Http::assertNothingSent();
    }

    public function test_database_choice_for_general_school_page_overrides_environment(): void
    {
        DB::table('platform_login_settings')->insert(['id'=>1,'default_school_id'=>0,'updated_by'=>11]);
        $this->get(self::ORIGIN.'/')->assertRedirect(self::ORIGIN.'/scholen-kiezen');
        Http::assertNothingSent();
    }

    public function test_school_directory_uses_public_branding_and_no_automatic_login(): void
    {
        $this->get(self::ORIGIN.'/scholen-kiezen')->assertOk()
            ->assertSee('Beschikbare scholen')->assertSee('Testschool A')->assertSee('Testschool B')
            ->assertSee('images/logo.jpg')->assertSee('portal-directory-card')
            ->assertSee('Aanmelden via Smartschool')->assertSessionMissing('ss_user');
        Http::assertNothingSent();
    }

    public function test_platform_admin_can_save_default_school_with_audit(): void
    {
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])
            ->post(self::ORIGIN.'/platform/scholen/standaard',['_token'=>'csrf','default_school_id'=>'2'])
            ->assertRedirect(self::ORIGIN.'/platform/scholen');
        $this->assertDatabaseHas('platform_login_settings',['id'=>1,'default_school_id'=>2,'updated_by'=>11]);
        $this->assertDatabaseHas('school_portal_audit',['school_id'=>1,'actor_id'=>11,'event'=>'default_school_saved']);
        Http::assertNothingSent();
    }

    public function test_platform_default_rejects_unreleased_school(): void
    {
        $this->app->instance(CentralSchoolDirectory::class,new CentralSchoolDirectory());
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])
            ->postJson(self::ORIGIN.'/platform/scholen/standaard',['_token'=>'csrf','default_school_id'=>2])
            ->assertUnprocessable();
        $this->assertDatabaseCount('platform_login_settings',0);
    }

    public function test_secondary_school_user_cannot_change_platform_default(): void
    {
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf'])
            ->post(self::ORIGIN.'/platform/scholen/standaard',['_token'=>'csrf','default_school_id'=>1])
            ->assertForbidden();
        $this->assertDatabaseCount('platform_login_settings',0);
    }

    public function test_platform_default_rejects_missing_csrf(): void
    {
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])
            ->post(self::ORIGIN.'/platform/scholen/standaard',['default_school_id'=>1])->assertStatus(419);
        $this->assertDatabaseCount('platform_login_settings',0);
    }

    public function test_primary_school_settings_render_for_platform_admin(): void
    {
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])
            ->get(self::ORIGIN.'/platform/scholen/1/instellen')->assertOk()
            ->assertSee('Schoolidentiteit')->assertSee('Schoollogo')->assertSee('Testportaal A')
            ->assertSee('test-a.smartschool.be')->assertSee('Schoolinstellingen bewaren')
            ->assertDontSee('synthetic-secret');
        Http::assertNothingSent();
    }

    public function test_primary_school_save_changes_branding_without_changing_integration_or_access(): void
    {
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])
            ->post(self::ORIGIN.'/platform/scholen/1/instellen',[
                '_token'=>'csrf','school_name'=>'Nieuwe testschool','portal_name'=>'Nieuw portaal',
                'campus'=>'Nieuwe campus','city'=>'Teststad','smartschool_host'=>'wrong.smartschool.be',
                'portal_slug'=>'wrong-slug','modules'=>[],'school_id'=>2,
            ])->assertRedirect(self::ORIGIN.'/platform/scholen/1/instellen');
        $this->assertDatabaseHas('school_portal_settings',['school_id'=>1,'school_name'=>'Nieuwe testschool',
            'portal_name'=>'Nieuw portaal','campus'=>'Nieuwe campus','city'=>'Teststad',
            'smartschool_host'=>'test-a.smartschool.be','portal_slug'=>null,'updated_by'=>11]);
        $this->assertDatabaseHas('school_portal_settings',['school_id'=>2,'school_name'=>'Testschool B']);
        $this->assertDatabaseHas('school_portal_audit',['school_id'=>1,'event'=>'branding_saved','actor_id'=>11]);
        $this->assertDatabaseHas('scholen',['id'=>1,'schoolnaam'=>'Testschool A']);
        $brand=app(\App\Services\SchoolPortalSettings::class)->loginBranding(1);
        self::assertSame('Nieuw portaal',$brand['name']);
        self::assertSame('Nieuwe campus',$brand['campus']);
        self::assertSame('Nieuwe testschool Nieuwe campus',(new CentralSchoolDirectory())->available()->get(1)->name);
        self::assertSame('testschool-a',(new CentralSchoolDirectory())->available()->get(1)->slug);
        self::assertTrue(Central::oauthReady());
        Http::assertNothingSent();
    }

    public function test_other_school_cannot_edit_primary_settings(): void
    {
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf'])
            ->get(self::ORIGIN.'/platform/scholen/1/instellen')->assertForbidden();
        $this->post(self::ORIGIN.'/platform/scholen/1/instellen',['_token'=>'csrf','school_name'=>'Wrong'])->assertForbidden();
        $this->assertDatabaseMissing('school_portal_settings',['school_id'=>1]);
    }

    public function test_slug_and_legacy_host_do_not_grant_access(): void
    {
        $this->get(self::ORIGIN.'/s/unknown/login')->assertNotFound();
    }

    public function test_unapproved_origin_is_rejected(): void
    {
        $this->get('https://untrusted.example.be/s/testschool-a/login')->assertNotFound();
    }

    public function test_oauth_redirect_uses_selected_school_and_same_callback(): void
    {
        $this->withSession([Central::PENDING=>2])->get(self::ORIGIN.'/login')
            ->assertRedirectContains('https://test-b.smartschool.be/OAuth?')
            ->assertSessionHas('smartschool_oauth_school',2);
        $response=$this->getSessionState();
        self::assertNotEmpty($response);
    }

    private function getSessionState(): string
    {
        return (string)session('smartschool_oauth_state');
    }

    public function test_successful_callback_remembers_two_independently_verified_school_accounts(): void
    {
        $this->provider('test-b.smartschool.be');
        $this->withSession($this->pending(2,[Central::ACCOUNTS=>[1=>$this->identity(1)]]))
            ->get(self::CALLBACK.'?code=demo-code&state='.self::STATE)->assertRedirect(self::ORIGIN)
            ->assertSessionHas('ss_user.school_id',2)->assertSessionHas('ss_user.local_staff_id',22)
            ->assertSessionHas('ss_user.groupname','leerkracht')
            ->assertSessionHas(Central::ACCOUNTS.'.1.local_staff_id',11)
            ->assertSessionHas(Central::ACCOUNTS.'.2.local_staff_id',22)
            ->assertSessionMissing('smartschool_oauth_state');
        Http::assertSent(fn($request)=>$request->url()==='https://oauth.smartschool.be/OAuth/index/token'
            && $request['redirect_uri']===self::CALLBACK);
    }

    public function test_wrong_platform_is_denied_even_if_username_matches(): void
    {
        $this->provider('test-a.smartschool.be');
        $this->withSession($this->pending(2))->get(self::CALLBACK.'?code=demo-code&state='.self::STATE)
            ->assertRedirect(self::ORIGIN.'/scholen-kiezen')->assertSessionMissing('ss_user')
            ->assertSessionMissing(Central::PENDING);
    }

    public function test_invalid_or_replayed_state_never_contacts_smartschool(): void
    {
        $this->withSession($this->pending(2))->get(self::CALLBACK.'?code=demo-code&state=wrong')
            ->assertRedirect(self::ORIGIN.'/scholen-kiezen')->assertSessionMissing('ss_user')
            ->assertSessionMissing('smartschool_oauth_state');
        Http::assertNothingSent();
    }

    public function test_different_provider_identity_does_not_keep_previous_persons_accounts(): void
    {
        $this->provider('test-b.smartschool.be','different-test-id');
        $this->withSession($this->pending(2,[Central::ACCOUNTS=>[1=>$this->identity(1)]]))
            ->get(self::CALLBACK.'?code=demo-code&state='.self::STATE)
            ->assertSessionHas('ss_user.school_id',2)->assertSessionMissing(Central::ACCOUNTS.'.1');
    }

    public function test_switch_requires_verified_membership_and_rotates_csrf(): void
    {
        $this->withSession(['ss_user'=>$this->identity(2),Central::ACCOUNTS=>[1=>$this->identity(1),2=>$this->identity(2)],'_token'=>'old-csrf-token'])
            ->post(self::ORIGIN.'/scholen-kiezen/1',['_token'=>'old-csrf-token'])
            ->assertRedirect(self::ORIGIN)->assertSessionHas('ss_user.school_id',1)
            ->assertSessionHas('ss_user.groupname','ICT-coördinator')->assertSessionMissing('portal_preview');
        self::assertNotSame('old-csrf-token',session()->token());
        Http::assertNothingSent();
    }

    public function test_matching_username_does_not_grant_access_to_unverified_school(): void
    {
        $this->withSession(['ss_user'=>$this->identity(2),Central::ACCOUNTS=>[2=>$this->identity(2)],'_token'=>'csrf'])
            ->post(self::ORIGIN.'/scholen-kiezen/1',['_token'=>'csrf'])
            ->assertRedirect(self::ORIGIN.'/login')->assertSessionMissing('ss_user')
            ->assertSessionHas(Central::PENDING,1);
        Http::assertNothingSent();
    }

    public function test_revoked_membership_cannot_be_reused(): void
    {
        DB::table('users')->where('id',11)->update(['allowed_login'=>0]);
        $this->withSession(['ss_user'=>$this->identity(2),Central::ACCOUNTS=>[1=>$this->identity(1),2=>$this->identity(2)],'_token'=>'csrf'])
            ->post(self::ORIGIN.'/scholen-kiezen/1',['_token'=>'csrf'])
            ->assertRedirect(self::ORIGIN.'/login')->assertSessionMissing('ss_user')
            ->assertSessionMissing(Central::ACCOUNTS.'.1');
    }

    public function test_stale_form_cannot_change_school(): void
    {
        $this->withSession(['ss_user'=>$this->identity(2),Central::ACCOUNTS=>[1=>$this->identity(1),2=>$this->identity(2)],'_token'=>'new-token'])
            ->post(self::ORIGIN.'/scholen-kiezen/1',['_token'=>'old-token'])
            ->assertStatus(419);
    }

    public function test_school_query_parameter_is_not_a_context_override(): void
    {
        $this->withSession(['ss_user'=>$this->identity(2),Central::ACCOUNTS=>[2=>$this->identity(2)]])
            ->get(self::ORIGIN.'/__central/context?portal_school=1')
            ->assertRedirect(self::ORIGIN.'/scholen-kiezen?school=1')
            ->assertSessionHas('ss_user.school_id',2);
    }

    public function test_school_slug_is_unique_and_reserved_fallbacks_cannot_be_claimed(): void
    {
        self::assertFalse(SchoolPortalSlug::available('testschool-a',2));
        self::assertFalse(SchoolPortalSlug::available('testschool-b',3));
        self::assertFalse(SchoolPortalSlug::available('school-2',3));
        self::assertTrue(SchoolPortalSlug::available('testschool-b',2));
        self::assertTrue(SchoolPortalSlug::available('new-school',3));
    }

    public function test_school_connections_are_isolated_and_passwords_never_render(): void
    {
        (require base_path('database/migrations/2026_12_16_190000_create_school_connections.php'))->up();
        $base=self::ORIGIN.'/platform/scholen/1/koppeling/';
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf']);
        $smtp=['_token'=>'csrf','host'=>'smtp.example.be','port'=>587,'scheme'=>'smtp',
            'username'=>'school','password'=>'synthetic-mail-password','from_name'=>'School','from_address'=>'school@example.be'];
        $this->post($base.'smtp',$smtp)->assertRedirect($base.'smtp');
        $this->get($base.'smtp')->assertOk()->assertDontSee('synthetic-mail-password')
            ->assertSeeInOrder(['Portaalbeheer','Smartschool-instellingen','E-mailinstellingen (SMTP)'])
            ->assertSee('href="'.$base.'smartschool"',false);
        $smtp['password']='';
        $this->post($base.'smtp',$smtp)->assertRedirect($base.'smtp');
        $smtp['host']='other.example.be';
        $this->post($base.'smtp',$smtp)->assertSessionHasErrors('password');
        self::assertSame('smtp.example.be',\App\Services\SchoolConnections::smtp(1)['host']);
        self::assertSame([],\App\Services\SchoolConnections::smtp(2));
        self::assertStringNotContainsString('synthetic-mail-password',DB::table('school_connections')->value('payload'));
        $this->post($base.'smartschool',['_token'=>'csrf','url'=>'https://test-a.smartschool.be',
            'redirect_uri'=>self::CALLBACK,'client_id'=>'client-a','client_secret'=>'synthetic-client-secret',
            'wsdl'=>'https://test-a.smartschool.be/Webservices/V3?wsdl','accesscode'=>'synthetic-soap','identifier'=>'username'])
            ->assertRedirect($base.'smartschool');
        $this->get($base.'smartschool')->assertOk()->assertDontSee('synthetic-client-secret')->assertDontSee('synthetic-soap');
        $this->post($base.'smartschool/test',['_token'=>'csrf','check'=>'oauth'])->assertSessionHas('success');
        $this->post($base.'smtp/test',['_token'=>'csrf','check'=>'mail'])->assertForbidden();
        DB::table('school_portal_settings')->where('school_id',2)->update(['campus'=>'Campus B']);
        $this->get(self::ORIGIN.'/platform/scholen/2/koppeling/smtp')->assertOk()
            ->assertSee('Campus B')->assertSee('Je blijft aangemeld bij Testcampus A')
            ->assertSee('aria-label="Modules"',false)
            ->assertSee('/platform/scholen/2/koppeling/smartschool')
            ->assertSee('action="'.route('platform.connections',[2,'smtp']).'"',false)
            ->assertDontSee('href="'.$base.'smartschool"',false)
            ->assertDontSee('synthetic-mail-password');
        self::assertSame('client-a',Central::oauth(1)['client_id']);
        self::assertFalse(Central::oauthReady(2));
    }

    public function test_smartschool_recipient_search_does_not_consume_the_test_message_limit(): void
    {
        $routes=Route::getRoutes();
        self::assertContains('throttle:45,1,smartschool-test-recipients:',
            $routes->getByName('beheer.smartschool-test.recipients')->middleware());
        self::assertContains('throttle:5,1,smartschool-test-send:',
            $routes->getByName('beheer.smartschool-test.send')->middleware());
    }

    public function test_test_phase_never_releases_the_school_or_enables_jobs(): void
    {
        $base=self::ORIGIN.'/platform/scholen';
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf']);
        $this->post($base.'/2/status',['_token'=>'csrf','stage'=>'test'])->assertRedirect();
        self::assertSame('test',\App\Services\SchoolReadiness::state(2));
        $this->get($base)->assertOk()->assertSee('Personeel en leerlingen tellen via SOAP');
        $this->post($base.'/2/status',['_token'=>'csrf','stage'=>'active'])->assertStatus(422);
        $this->post($base.'/1/status',['_token'=>'csrf','stage'=>'blocked'])->assertForbidden();
        self::assertFalse(SchoolContext::canRunSchool(2));
        $this->post($base.'/2/status',['_token'=>'csrf','stage'=>'blocked'])->assertRedirect();
        self::assertSame('blocked',\App\Services\SchoolReadiness::state(2));
        $this->get($base)->assertOk()->assertDontSee('Personeel en leerlingen tellen via SOAP');
    }

    public function test_admin_grants_are_reversible_and_campus_scoped(): void
    {
        (require base_path('database/migrations/2026_12_16_210000_create_campus_admin_grants.php'))->up();
        Schema::table('users',function(Blueprint $t){
            $t->timestamps();
            foreach (['email','password','gebruikersnaam'] as $field) $t->string($field)->nullable();
        });
        $this->app->instance(\App\Services\CampusAdministrators::class,new class extends \App\Services\CampusAdministrators {
            public function candidates(int $school): array {
                return collect(['collega','nieuw'])->mapWithKeys(fn($username)=>[hash('sha256',$username)=>[
                    'person'=>['username'=>$username,'first'=>'Test','last'=>'Naam','email'=>''],
                    'role'=>'leerkracht','label'=>'Naam Test ('.$username.')']])->all();
            }
        });
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf']);
        $url=self::ORIGIN.'/platform/scholen/2/ict';
        $post=['action'=>'add','confirm'=>1,'_token'=>'csrf','selection'=>hash('sha256','collega')];
        $this->post(self::ORIGIN.'/platform/scholen/1/ict',$post)->assertForbidden();
        $this->postJson($url,['action'=>'list','_token'=>'csrf'])->assertOk()->assertJsonCount(2);
        $this->post($url,$post)->assertSessionHas('ict_ok');
        $this->assertDatabaseHas('users',['id'=>22,'schoolid'=>2,'groupId'=>1,'allowed_login'=>1]);
        $this->post($url,['action'=>'remove','grant'=>1,'confirm'=>1,'_token'=>'csrf'])->assertSessionHas('ict_ok');
        $this->assertDatabaseHas('users',['id'=>22,'schoolid'=>2,'groupId'=>2,'allowed_login'=>1]);
        $this->assertDatabaseHas('users',['id'=>11,'schoolid'=>1,'groupId'=>1,'allowed_login'=>1]);
        $post['selection']=hash('sha256','nieuw');
        $this->post($url,$post)->assertSessionHas('ict_ok');
        $this->assertDatabaseHas('users',['schoolid'=>2,'smartschool_gebruikersnaam'=>'nieuw','groupId'=>1,'allowed_login'=>1]);
        $this->post($url,['action'=>'remove','grant'=>2,'confirm'=>1,'_token'=>'csrf'])->assertSessionHas('ict_ok');
        $this->assertDatabaseHas('users',['schoolid'=>2,'smartschool_gebruikersnaam'=>'nieuw','groupId'=>2,'allowed_login'=>0]);
        self::assertFalse(SchoolContext::canRunSchool(2));
    }

    public function test_primary_campus_uses_shared_form_and_school_scoped_operational_settings(): void
    {
        (require database_path('migrations/2026_12_08_050000_create_school_sync_settings.php'))->up();
        (require database_path('migrations/2026_12_08_000004_create_school_task_settings.php'))->up();
        (require database_path('migrations/2026_12_16_210000_create_campus_admin_grants.php'))->up();
        $base=self::ORIGIN.'/platform/scholen/1/';
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf']);
        $this->get($base.'instellen')->assertOk()->assertViewIs('platform.school-edit')
            ->assertSee('Synchronisatiebronnen')->assertSee('ICT-beheerders')->assertSee('Planning bewaren')
            ->assertSee('Administratie Campus Speelhof')->assertDontSee('synthetic-secret');
        $post=['_token'=>'csrf','platform_form'=>'settings','school_name'=>'Testschool A','city'=>'Teststad',
            'portal_name'=>'Testportaal A','modules'=>['lvs','bibliotheek'],'teacher_group'=>'Leerkrachten Atheneum Sint-Truiden',
            'administration_group'=>'Administratie Campus Speelhof','min_teachers'=>75,'min_administration'=>10,'min_total'=>90,
            'student_class_codes'=>'A1','service_accounts'=>'ict','student_email_domain'=>'example.be'];
        $this->post($base.'instellen',$post)->assertRedirect($base.'instellen');
        $this->assertDatabaseCount('school_sync_settings',0);
        $this->post($base.'instellen',$post+['apply_sync'=>1])->assertRedirect($base.'instellen');
        $settings=new \App\Services\SchoolPortalSettings();
        self::assertSame(75,$settings->sync()['min_teachers']);
        self::assertSame(['A1'],$settings->sync()['class_codes']);
        self::assertFalse($settings->moduleEnabled('ema'));
        self::assertTrue($settings->moduleEnabled('beheer'));
        self::assertTrue($settings->moduleEnabled('lvs'));
        $this->assertDatabaseMissing('school_sync_settings',['school_id'=>2]);
        $all=array_replace($post,['student_class_codes'=>'','apply_sync'=>1]);
        $this->post($base.'instellen',$all)->assertSessionHasErrors('student_class_codes');
        self::assertSame(['A1'],$settings->sync()['class_codes']);
        $this->post($base.'instellen',$all+['all_classes'=>1])->assertRedirect($base.'instellen');
        self::assertSame([],$settings->sync()['class_codes']);
        $this->get($base.'instellen')->assertOk()->assertSee('Automatisch alle officiële klassen');
        $this->assertDatabaseHas('school_portal_settings',['school_id'=>2,'modules'=>'["lvs","bibliotheek"]']);
        $tasks=[];
        foreach (\App\Services\SchoolTaskPlan::TASKS as $key=>$task) {
            if (!in_array($key,['ad_sync','nightly_report'],true)) $tasks[$key]=['time'=>$task['time'],'enabled'=>1];
        }
        $tasks['birthdays']['time']='02:25';
        unset($tasks['library_reminders']['enabled']);
        $this->post(route('platform.schools.tasks.update',1),['_token'=>'csrf','tasks'=>$tasks])->assertRedirect($base.'instellen');
        $plan=\App\Services\SchoolTaskPlan::forSchool(1);
        self::assertSame('02:25',$plan['birthdays']['time']);
        self::assertFalse($plan['library_reminders']['enabled']);
        $this->assertDatabaseMissing('school_task_settings',['school_id'=>2]);
        self::assertFalse(SchoolContext::canRunSchool(2));
    }

    public function test_campus_access_can_be_limited_opened_and_revoked_independently_of_jobs(): void
    {
        foreach (['2026_12_16_190000_create_school_connections','2026_12_16_220000_create_school_releases',
            '2026_12_08_000004_create_school_task_settings','2026_12_08_050000_create_school_sync_settings'] as $name) {
            (require database_path("migrations/$name.php"))->up();
        }
        $this->app->instance(CentralSchoolDirectory::class,new CentralSchoolDirectory());
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        DB::table('users')->insert(['id'=>23,'schoolid'=>2,'groupId'=>2,'smartschool_gebruikersnaam'=>'other','voornaam'=>'A','name'=>'B']);
        $teacher=array_replace($this->identity(2),['local_staff_id'=>23,'gebruikersnaam'=>'other']);
        $url=self::ORIGIN.'/platform/scholen/2/status';
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf']);
        $request=['_token'=>'csrf','stage'=>'ict','confirm_release'=>1,'sync_enabled'=>1,'jobs_enabled'=>1,'messages_enabled'=>1];
        $this->post($url,$request)->assertSessionHasErrors('stage');
        self::assertFalse(SchoolContext::canRunSchool(2));
        \App\Services\SchoolConnections::store(2,'smartschool',[
            'url'=>'https://test-b.smartschool.be','client_id'=>'client-b','client_secret'=>'test-only','redirect_uri'=>self::CALLBACK,
            'wsdl'=>'https://test-b.smartschool.be/Webservices/V3?wsdl','accesscode'=>'test-only'],11);
        \App\Services\SchoolConnections::store(2,'smtp',['host'=>'mail.example.be'],11);
        DB::table('school_sync_settings')->insert(['school_id'=>2,'teacher_group'=>'staff','administration_group'=>'office',
            'student_class_codes'=>'A1','min_teachers'=>1,'min_administration'=>1,'min_total'=>2,'service_accounts'=>'ict']);
        foreach (['staff_sync','birthdays','ad_sync'] as $key) {
            DB::table('school_task_settings')->insert(['school_id'=>2,'task_key'=>$key,'enabled'=>true,'run_at'=>'03:04']);
        }
        $this->post($url,$request)->assertSessionHas('success');
        self::assertSame([1,2],SchoolContext::releasedSchools());
        self::assertTrue(\App\Services\SchoolRelease::permits(2,'sync'));
        self::assertFalse(\App\Services\SchoolRelease::permits(2,'messages'));
        self::assertFalse(\App\Services\SchoolTaskPlan::mayExecute(2,'staff_sync'));
        self::assertNull(Central::verifiedStaff($teacher));
        self::assertNotNull(Central::verifiedStaff($this->identity(2)));
        self::assertFalse(Central::validIdentity(array_replace($teacher,['principal_type'=>'leerling'])));
        $request['stage']='active';
        $this->post($url,$request)->assertSessionHas('success');
        self::assertNotNull(Central::verifiedStaff($teacher));
        self::assertTrue(\App\Services\SchoolTaskPlan::mayExecute(2,'staff_sync'));
        self::assertTrue(\App\Services\SchoolTaskPlan::mayExecute(2,'birthdays'));
        self::assertFalse(\App\Services\SchoolTaskPlan::mayExecute(2,'ad_sync'));
        $this->post($url,['_token'=>'csrf','stage'=>'active','confirm_release'=>1])->assertSessionHas('success');
        self::assertTrue(SchoolContext::canRunSchool(2));
        self::assertFalse(\App\Services\SchoolTaskPlan::mayExecute(2,'staff_sync'));
        self::assertFalse(\App\Services\SchoolRelease::permits(2,'messages'));
        $this->post($url,['_token'=>'csrf','stage'=>'blocked'])->assertSessionHas('success');
        self::assertNull(Central::verifiedStaff($this->identity(2)));
        self::assertSame([1],SchoolContext::releasedSchools());
        self::assertTrue(\App\Services\SchoolTaskPlan::mayExecute(1,'staff_sync'));
    }

    private function prepareIctLogin(): void
    {
        (require database_path('migrations/2026_12_16_190000_create_school_connections.php'))->up();
        (require database_path('migrations/2026_12_16_220000_create_school_releases.php'))->up();
        $this->app->instance(CentralSchoolDirectory::class,new CentralSchoolDirectory());
        \App\Services\SchoolConnections::store(2,'smartschool',[
            'url'=>'https://test-b.smartschool.be','client_id'=>'client-b','client_secret'=>'test-only','redirect_uri'=>self::CALLBACK,
            'wsdl'=>'https://test-b.smartschool.be/Webservices/V3?wsdl','accesscode'=>'test-only'],11);
        DB::table('school_releases')->insert(['school_id'=>2,'mode'=>'ict','smartschool_host'=>'test-b.smartschool.be','updated_by'=>11]);
        $this->provider('test-b.smartschool.be');
    }

    public function test_ict_callback_rejects_teacher_even_when_same_username_is_admin_at_primary(): void
    {
        $this->prepareIctLogin();
        $this->withSession($this->pending(2))->get(self::CALLBACK.'?code=demo-code&state='.self::STATE)
            ->assertRedirect(self::ORIGIN.'/scholen-kiezen')->assertSessionMissing('ss_user');
        Http::assertSentCount(2);
    }

    public function test_ict_callback_accepts_local_admin_and_uses_local_client(): void
    {
        $this->prepareIctLogin();
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        $this->withSession($this->pending(2))->get(self::CALLBACK.'?code=demo-code&state='.self::STATE)
            ->assertRedirect(self::ORIGIN)->assertSessionHas('ss_user.local_staff_id',22)->assertSessionHas('ss_user.school_id',2);
        Http::assertSent(fn($request)=>$request->url()==='https://oauth.smartschool.be/OAuth/index/token' && $request['client_id']==='client-b');
    }

    public function test_platform_report_settings_are_isolated_and_require_school_release(): void
    {
        $this->prepareIctLogin();
        (require database_path('migrations/2026_12_15_150000_create_nightly_report_settings.php'))->up();
        DB::table('nightly_report_settings')->insert(['school_id'=>1,'mail_enabled'=>1,'mail_time'=>'08:30','recipients'=>'primary@example.invalid']);
        $url=self::ORIGIN.'/platform/scholen/2/rapportage';
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])
            ->post($url,['_token'=>'csrf','action'=>'save','mail_enabled'=>1,'mail_each_sync'=>1,'mail_time'=>'09:00','recipients'=>'secondary@example.invalid'])
            ->assertRedirect();
        $this->assertDatabaseHas('nightly_report_settings',['school_id'=>2,'mail_enabled'=>1,'mail_time'=>'09:00','recipients'=>'secondary@example.invalid']);
        $this->assertDatabaseHas('nightly_report_settings',['school_id'=>1,'mail_time'=>'08:30','recipients'=>'primary@example.invalid']);
        self::assertFalse(\App\Services\SchoolTaskPlan::mayExecute(2,'nightly_report'));
        $this->app->instance('env','production');
        DB::table('school_releases')->where('school_id',2)->update(['mode'=>'active','jobs_enabled'=>1,'messages_enabled'=>1]);
        self::assertTrue(\App\Services\SchoolTaskPlan::mayExecute(2,'nightly_report'));
        self::assertSame('09:00',\App\Services\SchoolTaskPlan::forSchool(2)['nightly_report']['time']);
        self::assertFalse(\App\Services\SchoolTaskPlan::mayExecute(2,'ad_sync'));
        DB::table('school_releases')->where('school_id',2)->update(['messages_enabled'=>0]);
        self::assertFalse(\App\Services\SchoolTaskPlan::mayExecute(2,'nightly_report'));
        $this->app->instance('env','testing');
        $this->app->forgetScopedInstances();
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf'])
            ->post($url,['_token'=>'csrf','action'=>'save','mail_time'=>'10:00'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_secondary_staff_list_shows_local_functions_and_rejects_foreign_edits(): void
    {
        Schema::table('users',fn(Blueprint $t)=>$t->string('gebruikersnaam')->nullable());
        Schema::create('school_staff_functions',function(Blueprint $t){
            $t->integer('school_id');$t->integer('user_id');$t->string('function_key');
        });
        DB::table('users')->where('id',22)->update(['groupId'=>1,'gebruikersnaam'=>'collega']);
        DB::table('school_staff_functions')->insert([
            ['school_id'=>1,'user_id'=>11,'function_key'=>'preventie'],
            ['school_id'=>2,'user_id'=>22,'function_key'=>'planner'],
        ]);
        $this->withSession(['ss_user'=>$this->identity(2)])->get(self::ORIGIN.'/beheer/gebruikers')
            ->assertOk()->assertSee('Planner (planning en uurroosters)')->assertDontSee('Preventieadviseur')
            ->assertSee(route('beheer.staff-functions.edit',22))->assertDontSee(route('beheer.staff-functions.edit',11));
        $this->get(self::ORIGIN.'/beheer/gebruikers/22/functies')->assertOk();
        $this->get(self::ORIGIN.'/beheer/gebruikers/11/functies')->assertNotFound();
    }

    public function test_tichelrij_ad_profile_is_prepared_once_without_copying_secrets(): void
    {
        (require database_path('migrations/2026_12_13_120000_create_ad_sync_settings.php'))->up();
        $source=['domain'=>'ad.example.invalid','server'=>'dc.ad.example.invalid',
            'student_ou'=>'OU=Leerlingen,DC=ad,DC=example,DC=invalid',
            'group_ou'=>'OU=Groepen,DC=ad,DC=example,DC=invalid',
            'upn_suffix'=>'example.invalid','years'=>[3,4,5,6,7],
            'auth_mode'=>'service','service_username'=>'test-only','service_password'=>'encrypted-test-only',
            'company'=>'Testschool','department'=>'Speelhof','class_map'=>['3A'=>['ou'=>'example','group'=>'3A']]];
        DB::table('ad_sync_settings')->insert(['school_id'=>1,'configuration'=>json_encode($source),'initial_password'=>'encrypted-template']);
        $migration=require database_path('migrations/2026_12_16_235100_prepare_tichelrij_ad_profile.php');
        $migration->up();
        $this->assertDatabaseMissing('ad_sync_settings',['school_id'=>2]);
        DB::table('school_portal_settings')->where('school_id',2)->update(['portal_slug'=>'tichelrij']);
        $migration->up();
        $row=DB::table('ad_sync_settings')->where('school_id',2)->first();
        $profile=json_decode($row->configuration,true);
        foreach (['domain','server','student_ou','group_ou','upn_suffix','company'] as $key) self::assertSame($source[$key],$profile[$key]);
        self::assertSame([1,2],$profile['years']);
        self::assertSame('Tichelrij',$profile['department']);
        self::assertSame('OU=Uitgeschreven leerlingen Tichelrij,'.$source['student_ou'],$profile['archive_ou']);
        self::assertSame('windows',$profile['auth_mode']);
        self::assertSame('',$profile['service_username']);
        self::assertArrayNotHasKey('service_password',$profile);
        self::assertSame([],$profile['class_map']);
        self::assertNull($row->initial_password);
        $profile['department']='Aangepast';
        DB::table('ad_sync_settings')->where('school_id',2)->update(['configuration'=>json_encode($profile)]);
        $migration->up();
        self::assertSame($profile,json_decode(DB::table('ad_sync_settings')->where('school_id',2)->value('configuration'),true));
        self::assertSame($source,json_decode(DB::table('ad_sync_settings')->where('school_id',1)->value('configuration'),true));
        $this->assertDatabaseHas('ad_sync_settings',['school_id'=>1,'initial_password'=>'encrypted-template']);
    }

    public function test_ad_service_account_is_reused_only_for_same_domain_and_server(): void
    {
        (require database_path('migrations/2026_12_13_120000_create_ad_sync_settings.php'))->up();
        $source=['domain'=>'ad.example.invalid','server'=>'dc.ad.example.invalid',
            'student_ou'=>'OU=Leerlingen,DC=ad,DC=example,DC=invalid',
            'group_ou'=>'OU=Groepen,DC=ad,DC=example,DC=invalid',
            'upn_suffix'=>'example.invalid','years'=>[3,4,5,6,7],
            'auth_mode'=>'service','service_username'=>'test-only','service_password'=>'encrypted-test-only'];
        DB::table('ad_sync_settings')->insert(['school_id'=>1,'configuration'=>json_encode($source),'initial_password'=>'encrypted-student-template']);
        $target=array_replace($source,['years'=>[1,2],'auth_mode'=>'windows','service_username'=>'','server'=>'different.example.invalid']);
        unset($target['service_password']);
        DB::table('ad_sync_settings')->insert(['school_id'=>2,'configuration'=>json_encode($target)]);
        DB::table('school_portal_settings')->where('school_id',2)->update(['portal_slug'=>'tichelrij']);
        $migration=require database_path('migrations/2026_12_16_235200_copy_tichelrij_ad_service_account.php');
        $migration->up();
        self::assertSame($target,json_decode(DB::table('ad_sync_settings')->where('school_id',2)->value('configuration'),true));
        $target['server']=$source['server'];
        DB::table('ad_sync_settings')->where('school_id',2)->update(['configuration'=>json_encode($target)]);
        $migration->up();
        $row=DB::table('ad_sync_settings')->where('school_id',2)->first();
        $profile=json_decode($row->configuration,true);
        self::assertSame('service',$profile['auth_mode']);
        self::assertSame($source['service_username'],$profile['service_username']);
        self::assertSame($source['service_password'],$profile['service_password']);
        self::assertSame([1,2],$profile['years']);
        self::assertNull($row->initial_password);
        $profile['service_password']='different-encrypted-test-only';
        DB::table('ad_sync_settings')->where('school_id',2)->update(['configuration'=>json_encode($profile)]);
        $migration->up();
        self::assertSame($profile,json_decode(DB::table('ad_sync_settings')->where('school_id',2)->value('configuration'),true));
        self::assertSame($source,json_decode(DB::table('ad_sync_settings')->where('school_id',1)->value('configuration'),true));
    }

    public function test_ad_student_queries_use_bound_school_even_with_same_year_elsewhere(): void
    {
        DB::table('klassen')->insert([
            ['id'=>201,'schoolid'=>1,'klasnaam'=>'1A'],
            ['id'=>202,'schoolid'=>2,'klasnaam'=>'1B'],
        ]);
        DB::table('leerlingen')->insert([
            ['id'=>301,'schoolid'=>1,'klasid'=>201,'voornaam'=>'Primary','naam'=>'Student','gebruikersnaam'=>'primary.test','geboortedatum'=>'2012-01-01','active'=>1],
            ['id'=>302,'schoolid'=>2,'klasid'=>202,'voornaam'=>'Secondary','naam'=>'Student','gebruikersnaam'=>'secondary.test','geboortedatum'=>'2013-01-01','active'=>1],
            ['id'=>303,'schoolid'=>2,'klasid'=>201,'voornaam'=>'Cross','naam'=>'Student','gebruikersnaam'=>'cross.test','geboortedatum'=>'2013-01-01','active'=>1],
        ]);
        $this->app->forgetScopedInstances();
        app(SchoolContext::class)->bind(2);
        $manual=\App\Services\AdManualStudent::students(['years'=>[1,2]]);
        self::assertSame([302],$manual->pluck('id')->values()->all());
        $preview=\App\Services\AdStudentPreview::students();
        self::assertSame([302,303],$preview->pluck('id')->values()->all());
        self::assertNull($preview->firstWhere('id',303)->klasnaam);
    }

    public function test_unlinked_ad_reset_rejects_truncated_and_active_cross_campus_collisions(): void
    {
        $base=['voornaam'=>'Test','naam'=>'Student','geboortedatum'=>'2012-01-01','active'=>1,'klasid'=>1];
        DB::table('leerlingen')->insert([
            $base+['id'=>301,'schoolid'=>1,'gebruikersnaam'=>'longfirstname.surnameone'],
            $base+['id'=>302,'schoolid'=>2,'gebruikersnaam'=>'longfirstname.surnametwo'],
        ]);
        $this->app->forgetScopedInstances();
        app(SchoolContext::class)->bind(2);
        $check=fn()=>\App\Services\AdManualStudent::hasUnlinkedResetCollision(302,'longfirstname.surnametwo');
        self::assertTrue($check());
        DB::table('leerlingen')->where('id',301)->update(['active'=>0]);
        self::assertFalse($check());
        DB::table('leerlingen')->where('id',301)->update(['schoolid'=>2]);
        self::assertTrue($check());
        DB::table('leerlingen')->where('id',301)->update(['gebruikersnaam'=>'unrelated.student']);
        self::assertFalse($check());
        self::assertTrue(\App\Services\AdPasswordTemplate::validCustom('Synthetic-Example!9',12));
        self::assertFalse(\App\Services\AdPasswordTemplate::validCustom('short',12));
        self::assertFalse(\App\Services\AdPasswordTemplate::validCustom("invalid\npassword"));
        self::assertFalse(\App\Services\AdPasswordTemplate::validCustom(str_repeat('x',129)));
    }

    public function test_ad_manual_reset_keeps_selected_student_after_redirect_in_each_campus(): void
    {
        $this->prepareIctLogin();
        (require database_path('migrations/2026_12_13_120000_create_ad_sync_settings.php'))->up();
        $primary=['domain'=>'ad.example.invalid','server'=>'dc.ad.example.invalid','student_ou'=>'OU=Leerlingen,DC=ad,DC=example,DC=invalid','group_ou'=>'OU=Groepen,DC=ad,DC=example,DC=invalid','years'=>[3,4,5,6,7],'upn_suffix'=>'example.invalid','auth_mode'=>'service'];
        DB::table('ad_sync_settings')->insert([
            ['school_id'=>1,'configuration'=>json_encode($primary)],
            ['school_id'=>2,'configuration'=>json_encode(array_replace($primary,['years'=>[1,2]]))],
        ]);
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        DB::table('klassen')->insert([['id'=>201,'schoolid'=>1,'klasnaam'=>'3A'],['id'=>202,'schoolid'=>2,'klasnaam'=>'1A']]);
        $base=['voornaam'=>'Test','naam'=>'Student','geboortedatum'=>'2012-01-01','active'=>1];
        DB::table('leerlingen')->insert([
            $base+['id'=>301,'schoolid'=>1,'klasid'=>201,'gebruikersnaam'=>'primary.test'],
            $base+['id'=>302,'schoolid'=>2,'klasid'=>202,'gebruikersnaam'=>'secondary.test'],
        ]);
        foreach ([1=>301,2=>302] as $school=>$id) {
            $this->app->forgetScopedInstances();
            $this->withSession(['ss_user'=>$this->identity($school),'_token'=>'csrf'])
                ->post(self::ORIGIN.'/beheer/active-directory/handmatig',['_token'=>'csrf','student_id'=>$id,'operation'=>'reset_password','confirm'=>1])
                ->assertRedirect(route('beheer.ad.index'))->assertSessionHasErrors('ad')
                ->assertSessionHas('ad_manual_student.'.$school,$id);
            $this->get(self::ORIGIN.'/beheer/active-directory')->assertOk()
                ->assertSee('value="'.$id.'" selected',false)
                ->assertDontSee('value="'.($school===1?302:301).'" selected',false);
            // Simulate a busy AD worker without invoking PowerShell or contacting AD.
            $lock=\Illuminate\Support\Facades\Cache::lock(\App\Services\AdSchoolScope::lockKey(),180);
            self::assertTrue($lock->get());
            try {
                $this->post(self::ORIGIN.'/beheer/active-directory/handmatig',['_token'=>'csrf','student_id'=>$id,'operation'=>'reset_password'])
                    ->assertRedirect(route('beheer.ad.index'))->assertSessionHasErrors(['ad'=>'Er loopt al een AD-actie.']);
            } finally { $lock->release(); }
            $this->get(self::ORIGIN.'/beheer/active-directory')->assertOk()->assertSee('value="'.$id.'" selected',false);
        }
        Http::assertNothingSent();
    }

    public function test_secondary_ad_settings_are_scoped_and_legacy_writes_remain_blocked(): void
    {
        $this->prepareIctLogin();
        (require database_path('migrations/2026_12_13_120000_create_ad_sync_settings.php'))->up();
        $primary=['domain'=>'ad.example.invalid','server'=>'dc.ad.example.invalid','student_ou'=>'OU=Leerlingen,DC=ad,DC=example,DC=invalid','group_ou'=>'OU=Groepen,DC=ad,DC=example,DC=invalid','years'=>[3,4,5,6,7]];
        DB::table('ad_sync_settings')->insert(['school_id'=>1,'configuration'=>json_encode($primary)]);
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf']);
        $url=self::ORIGIN.'/beheer/active-directory/campus/instellingen';
        $data=array_replace($primary,['years'=>[1,2],'auth_mode'=>'windows','upn_suffix'=>'example.invalid','_token'=>'csrf']);
        $this->post($url,$data)->assertRedirect(route('beheer.ad.index'));
        self::assertSame([1,2],json_decode(DB::table('ad_sync_settings')->where('school_id',2)->value('configuration'),true)['years']);
        DB::table('klassen')->insert([['id'=>201,'schoolid'=>1,'klasnaam'=>'3A'],['id'=>202,'schoolid'=>2,'klasnaam'=>'1A']]);
        DB::table('leerlingen')->insert([
            ['id'=>301,'schoolid'=>1,'klasid'=>201,'voornaam'=>'PrivatePrimary','naam'=>'Student','gebruikersnaam'=>'primary.test','geboortedatum'=>'2012-01-01','active'=>1],
            ['id'=>302,'schoolid'=>2,'klasid'=>202,'voornaam'=>'LocalSecondary','naam'=>'Student','gebruikersnaam'=>'secondary.test','geboortedatum'=>'2013-01-01','active'=>1],
        ]);
        $this->get(self::ORIGIN.'/beheer/active-directory')->assertOk()->assertSee('Verbindingsinstellingen')->assertSee('Handmatig beheer')->assertSee('LocalSecondary')->assertDontSee('PrivatePrimary');
        $this->post($url,array_replace($data,['archive_ou'=>'OU=Uitgeschreven leerlingen,'.$primary['student_ou']]))->assertSessionHasErrors('ad');
        self::assertSame($primary,json_decode(DB::table('ad_sync_settings')->where('school_id',1)->value('configuration'),true));
        $this->post($url,array_replace($data,['years'=>[2,3]]))->assertSessionHasErrors('ad');
        $this->post(self::ORIGIN.'/beheer/active-directory/handmatig',['_token'=>'csrf'])->assertForbidden();
    }

    public function test_staff_sync_rate_limit_is_ten_per_minute_per_campus(): void
    {
        $this->prepareIctLogin();
        DB::table('school_releases')->where('school_id',2)->update(['sync_enabled'=>1]);
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        $url=self::ORIGIN.'/beheer/personeelssync';
        $post=['_token'=>'csrf','confirm_sync'=>1];
        // No sync tables are installed: no job or Smartschool request can be started.
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf']);
        for ($i=0;$i<10;$i++) {
            $this->from($url)->post($url,$post)->assertSessionHasErrors(['sync'=>'Voer eerst de migratie voor personeelssynchronisatie uit.']);
        }
        $this->post($url,$post)->assertRedirect($url)->assertSessionHasErrors('sync');
        self::assertStringContainsString('Te veel aanvragen',session('errors')->first('sync'));
        // Laravel feature tests reuse the container; production uses a fresh request scope.
        $this->app->forgetScopedInstances();
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf']);
        $this->from($url)->post($url,$post)->assertSessionHasErrors(['sync'=>'Voer eerst de migratie voor personeelssynchronisatie uit.']);
        $this->travel(61)->seconds();
        $this->app->forgetScopedInstances();
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf']);
        $this->from($url)->post($url,$post)->assertSessionHasErrors(['sync'=>'Voer eerst de migratie voor personeelssynchronisatie uit.']);
        $this->travelBack();
        Http::assertNothingSent();
    }

    public function test_queued_sync_rechecks_opt_in_before_reading_any_run(): void
    {
        $this->prepareIctLogin();
        foreach ([new \App\Jobs\RunSmartschoolStudentSync(1,2),new \App\Jobs\RunSmartschoolStaffSync(1,2)] as $job) {
            try {
                $job->handle();
                self::fail('Een synchronisatie zonder toestemming is gestart.');
            } catch (\RuntimeException $e) {
                self::assertSame('School niet vrijgegeven voor synchronisatie.',$e->getMessage());
            }
        }
        Http::assertNothingSent();
    }

    public function test_cross_campus_login_never_embeds_the_current_dashboard_or_switches_the_session(): void
    {
        $this->withSession(['ss_user'=>$this->identity(1)])
            ->get(self::ORIGIN.'/s/testschool-b/login')->assertOk()
            ->assertSee('portal-public')->assertSee('Testschool B')->assertSee('Aanmelden via Smartschool')
            ->assertSee('Terug naar mijn dashboard')->assertDontSee('Testportaal A')
            ->assertDontSee('portal-sidebar')->assertDontSee('portal-topbar')
            ->assertSessionHas('ss_user.school_id',1)->assertSessionMissing(Central::PENDING);
        $this->get(self::ORIGIN.'/scholen-kiezen')->assertOk()->assertSee('Kies je school')
            ->assertDontSee('portal-sidebar')->assertDontSee('portal-topbar')->assertSessionHas('ss_user.school_id',1);
        Http::assertNothingSent();
    }

    private function installLinks(): array
    {
        (require database_path('migrations/2026_12_16_230000_create_staff_school_links.php'))->up();
        $values=[];
        foreach (DB::table('users')->get() as $user) {
            $values[$user->schoolid]=$user->id.':'.\App\Services\StaffSchoolLinks::fingerprint($user);
        }
        return $values;
    }

    public function test_admin_can_link_and_revoke_accounts(): void
    {
        $values=$this->installLinks();
        $url=self::ORIGIN.'/platform/scholen/accounts';
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])->get($url)->assertOk()->assertSee('Nieuwe koppeling');
        $this->post($url,['_token'=>'csrf','confirmed'=>'1','accounts'=>$values])->assertRedirect();
        $this->assertDatabaseCount('staff_school_links',2);
        $uuid=DB::table('staff_school_links')->value('person_uuid');
        $this->post($url,['_token'=>'csrf','confirmed'=>'1','remove'=>$uuid])->assertRedirect();
        $this->assertDatabaseCount('staff_school_links',0);
    }

    public function test_linked_switch_uses_local_role_and_checks_revocation(): void
    {
        DB::table('users')->where('id',22)->update(['smartschool_gebruikersnaam'=>'different']);
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])
            ->post(self::ORIGIN.'/scholen-kiezen/2',['_token'=>'csrf','linked_switch'=>1])
            ->assertRedirect(self::ORIGIN)->assertSessionHas('ss_user.school_id',2)
            ->assertSessionHas('ss_user.local_staff_id',22)->assertSessionHas('ss_user.groupname','leerkracht')
            ->assertSessionHas('ss_user.gebruikersnaam','different');
        self::assertNotSame('csrf',session()->token());
        $this->assertDatabaseHas('school_portal_audit',['event'=>'school_switch','actor_id'=>11,'school_id'=>2]);
        $identity=session('ss_user');
        self::assertSame(11,Central::account(request(),1)['local_staff_id']);
        DB::table('users')->where('id',11)->update(['allowed_login'=>0]);
        self::assertNull(Central::verifiedStaff($identity));
        DB::table('users')->where('id',11)->update(['allowed_login'=>1]);
        \App\Services\StaffSchoolLinks::unlink($identity['link_uuid'],11);
        self::assertNull(Central::verifiedStaff($identity));
        Http::assertNothingSent();
    }

    public function test_identical_names_and_old_bank_do_not_create_a_link(): void
    {
        $this->installLinks();
        $this->withSession(['ss_user'=>$this->identity(1),Central::ACCOUNTS=>[2=>$this->identity(2)],'_token'=>'csrf'])
            ->post(self::ORIGIN.'/scholen-kiezen/2',['_token'=>'csrf','linked_switch'=>1])->assertForbidden();
    }

    public function test_teacher_cannot_link_accounts(): void
    {
        $values=$this->installLinks();
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf'])
            ->post(self::ORIGIN.'/platform/scholen/accounts',['_token'=>'csrf','confirmed'=>'1','accounts'=>$values])->assertForbidden();
        $this->assertDatabaseCount('staff_school_links',0);
    }

    public function test_switch_back_restores_the_original_login_and_discards_transient_state(): void
    {
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $root=$this->identity(1);
        $linked=\App\Services\StaffSchoolLinks::resolve($root,2);
        $this->withSession(['ss_user'=>$linked,'previous_school_filter'=>'test','_token'=>'csrf'])
            ->post(self::ORIGIN.'/scholen-kiezen/1',['_token'=>'csrf','linked_switch'=>1])
            ->assertRedirect(self::ORIGIN)->assertSessionHas('ss_user.local_staff_id',11)
            ->assertSessionHas('ss_user.central_verified_at',$root['central_verified_at'])
            ->assertSessionMissing('ss_user.link_uuid')->assertSessionMissing('previous_school_filter');
        Http::assertNothingSent();
    }

    public function test_dashboard_prefers_the_school_logo_to_the_portal_mark(): void
    {
        config(['portal_tenancy.logo'=>'images/logo.jpg']);
        $this->withSession(['ss_user'=>$this->identity(1)])
            ->get(self::ORIGIN.'/__central/dashboard')->assertOk()
            ->assertSee('src="'.asset('images/logo.jpg').'" alt="" class="portal-dashboard-brand-image"',false);
    }

    public function test_platform_shortcut_returns_to_directly_authenticated_primary_admin(): void
    {
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $linked=\App\Services\StaffSchoolLinks::resolve($this->identity(1),2);
        $this->withSession(['ss_user'=>$linked,'_token'=>'csrf'])
            ->get(self::ORIGIN.'/__central/dashboard')->assertOk()
            ->assertSee('name="platform_management"',false);
        $this->get(self::ORIGIN.'/platform/scholen')->assertForbidden();
        $this->post(self::ORIGIN.'/scholen-kiezen/1',['_token'=>'csrf','platform_management'=>1])
            ->assertRedirect(self::ORIGIN.'/platform/scholen')
            ->assertSessionHas('ss_user.local_staff_id',11)->assertSessionMissing('ss_user.link_uuid');
        // Simulate the new request scope after the browser follows the redirect.
        $this->app->forgetScopedInstances();
        $this->get(self::ORIGIN.'/platform/scholen')->assertOk();
    }

    public function test_platform_shortcut_cannot_elevate_a_secondary_login_or_revoked_admin(): void
    {
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf'])
            ->get(self::ORIGIN.'/__central/dashboard')->assertOk()
            ->assertDontSee('name="platform_management"',false);
        $this->post(self::ORIGIN.'/scholen-kiezen/1',['_token'=>'csrf','platform_management'=>1])->assertForbidden();
        $linked=\App\Services\StaffSchoolLinks::resolve($this->identity(1),2);
        config(['portal_tenancy.platform_admin_ids'=>'']);
        $this->withSession(['ss_user'=>$linked,'_token'=>'csrf'])
            ->post(self::ORIGIN.'/scholen-kiezen/1',['_token'=>'csrf','platform_management'=>1])->assertForbidden();
    }

    public function test_linked_primary_admin_manages_connections_without_switching(): void
    {
        $this->assertCampusConnections(false);
    }

    public function test_direct_linked_platform_admin_manages_connections_without_switching(): void
    {
        $this->assertCampusConnections(true);
    }

    private function assertCampusConnections(bool $direct): void
    {
        (require database_path('migrations/2026_12_16_190000_create_school_connections.php'))->up();
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $linked=$direct ? $this->identity(2) : \App\Services\StaffSchoolLinks::resolve($this->identity(1),2);
        $base=self::ORIGIN.'/platform/scholen/2/koppeling/';
        $this->withSession(['ss_user'=>$linked,'_token'=>'csrf'])->get(self::ORIGIN.'/beheer')->assertOk()
            ->assertSee('href="'.$base.'smartschool"',false)->assertSee('href="'.$base.'smtp"',false)
            ->assertDontSee('name="platform_destination"',false);
        foreach (['smartschool','smtp'] as $kind) {
            $this->get($base.$kind)->assertOk()->assertSee('Terug naar scholen')
                ->assertSee('action="'.$base.$kind.'"',false)->assertSessionHas('ss_user.school_id',2);
            $foreign=self::ORIGIN.'/platform/scholen/1/koppeling/'.$kind;
            $this->get($foreign)->assertOk()->assertSessionHas('ss_user.school_id',2);
        }
        $this->post($base.'smtp',['_token'=>'csrf','host'=>'smtp.example.be','port'=>587,'scheme'=>'smtp',
            'username'=>'school','password'=>'synthetic-mail-password','from_name'=>'School','from_address'=>'school@example.be'])
            ->assertRedirect($base.'smtp')->assertSessionHas('ss_user.school_id',2);
        $this->post($base.'smartschool',['_token'=>'csrf','url'=>'https://test-b.smartschool.be',
            'redirect_uri'=>self::CALLBACK,'client_id'=>'client-b','client_secret'=>'synthetic-client-secret',
            'wsdl'=>'https://test-b.smartschool.be/Webservices/V3?wsdl','accesscode'=>'synthetic-soap','identifier'=>'username'])
            ->assertRedirect($base.'smartschool')->assertSessionHas('ss_user.school_id',2);
        self::assertSame(2,DB::table('school_connections')->where('school_id',2)->where('updated_by',11)->count());
        self::assertSame(0,DB::table('school_connections')->where('school_id',1)->count());
        config(['portal_tenancy.platform_admin_ids'=>'']);
        $this->get($base.'smtp')->assertForbidden();
    }

    public function test_direct_campus_connections_require_current_link_and_both_ict_roles(): void
    {
        (require database_path('migrations/2026_12_16_190000_create_school_connections.php'))->up();
        $values=$this->installLinks();
        $base=self::ORIGIN.'/platform/scholen/2/koppeling/';
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf']);
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        $this->get($base.'smtp')->assertForbidden();
        \App\Services\StaffSchoolLinks::link($values,11);
        $this->get($base.'smtp')->assertOk();
        $this->get(self::ORIGIN.'/platform/scholen')->assertOk();
        foreach ([11,22] as $id) {
            DB::table('users')->where('id',$id)->update(['groupId'=>2]);
            $this->get($base.'smartschool')->assertForbidden();
            DB::table('users')->where('id',$id)->update(['groupId'=>1]);
        }
        $this->get($base.'smartschool')->assertOk();
        \App\Services\StaffSchoolLinks::unlink(DB::table('staff_school_links')->value('person_uuid'),11);
        foreach (['smartschool','smtp'] as $kind) {
            $this->get($base.$kind)->assertForbidden();
            $this->post($base.$kind,['_token'=>'csrf'])->assertForbidden();
            $this->post($base.$kind.'/test',['_token'=>'csrf'])->assertForbidden();
        }
    }

    public function test_linked_primary_platform_admin_can_view_shared_server_status_from_secondary_ict(): void
    {
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $linked=\App\Services\StaffSchoolLinks::resolve($this->identity(1),2);
        config(['lvs_performance.status_directory'=>null]);
        $this->withSession(['ss_user'=>$linked])
            ->get(self::ORIGIN.'/beheer/back-ups')->assertOk()->assertViewIs('beheer.backups')
            ->assertSee(route('beheer.performance.index'))->assertSee(route('beheer.backups.index'));
        $this->get(self::ORIGIN.'/beheer/systeemprestaties')->assertOk()->assertViewIs('beheer.performance');
        $this->get(self::ORIGIN.'/beheer')->assertOk()->assertSee('Systeemprestaties')->assertSee('Back-ups');
        $this->get(self::ORIGIN.'/platform/scholen')->assertOk();
        self::assertSame(2,session('ss_user.school_id'));
        self::assertFalse(SchoolContext::mayViewPlatformOperations(22));
    }

    public function test_platform_management_keeps_linked_ict_campus_and_audits_primary_actor(): void
    {
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $linked=\App\Services\StaffSchoolLinks::resolve($this->identity(1),2);
        $this->withSession(['ss_user'=>$linked,'_token'=>'csrf'])
            ->get(self::ORIGIN.'/__central/dashboard')->assertOk()
            ->assertSee('href="'.self::ORIGIN.'/platform/scholen"',false)
            ->assertDontSee('name="platform_management"',false);
        foreach (['/platform/scholen','/platform/scholen/accounts','/platform/scholen/1/instellen'] as $path) {
            $this->get(self::ORIGIN.$path)->assertOk()
                ->assertSessionHas('ss_user.school_id',2)->assertSessionHas('ss_user.local_staff_id',22)
                ->assertSessionHas('ss_user.link_uuid',$linked['link_uuid']);
        }
        // An older cached navigation form must not silently switch the active campus either.
        $this->post(self::ORIGIN.'/scholen-kiezen/1',['_token'=>'csrf','platform_management'=>1])
            ->assertRedirect(self::ORIGIN.'/platform/scholen')->assertSessionHas('ss_user.school_id',2);
        $this->post(self::ORIGIN.'/platform/scholen/1/instellen',[
            '_token'=>'csrf','school_name'=>'Nieuwe testschool','portal_name'=>'Nieuw portaal',
            'campus'=>'Nieuwe campus','city'=>'Teststad','school_id'=>2,
        ])->assertRedirect(self::ORIGIN.'/platform/scholen/1/instellen')
            ->assertSessionHas('ss_user.school_id',2)->assertSessionHas('ss_user.local_staff_id',22);
        $this->assertDatabaseHas('school_portal_settings',['school_id'=>1,'school_name'=>'Nieuwe testschool','updated_by'=>11]);
        $this->assertDatabaseHas('school_portal_settings',['school_id'=>2,'school_name'=>'Testschool B']);
        $this->assertDatabaseHas('school_portal_audit',['school_id'=>1,'event'=>'branding_saved','actor_id'=>11]);
        (require database_path('migrations/2026_12_16_220000_create_school_releases.php'))->up();
        $this->post(self::ORIGIN.'/platform/scholen/1/status',[
            '_token'=>'csrf','stage'=>'active','confirm_release'=>'1','sync_enabled'=>1,
            'jobs_enabled'=>1,'messages_enabled'=>1,
        ])->assertRedirect(self::ORIGIN.'/platform/scholen#school-1')->assertSessionHas('ss_user.school_id',2);
        $this->assertDatabaseHas('school_releases',['school_id'=>1,'mode'=>'active','updated_by'=>11]);
        $this->assertDatabaseHas('school_portal_audit',['school_id'=>1,'event'=>'stage_active','actor_id'=>11]);
        $this->get(self::ORIGIN.'/__central/context')->assertJsonPath('school',2)->assertJsonPath('identity.local_staff_id',22);
        self::assertFalse(SchoolContext::mayManagePlatform(11));
        self::assertFalse(SchoolContext::mayActForPlatform(11));
        Http::assertNothingSent();
    }

    public function test_platform_primary_settings_use_explicit_target_not_active_campus(): void
    {
        (require database_path('migrations/2026_12_08_050000_create_school_sync_settings.php'))->up();
        foreach ([1=>'Alpha',2=>'Beta'] as $id=>$name) {
            DB::table('school_sync_settings')->insert(['school_id'=>$id,'teacher_group'=>$name.' teachers',
                'administration_group'=>$name.' admin','min_teachers'=>10,'min_administration'=>2,'min_total'=>12,
                'student_class_codes'=>$name.' class','student_email_domain'=>'example.be','service_accounts'=>'test-service']);
        }
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $linked=\App\Services\StaffSchoolLinks::resolve($this->identity(1),2);
        $this->withSession(['ss_user'=>$linked,'_token'=>'csrf'])
            ->get(self::ORIGIN.'/platform/scholen/1/instellen')->assertOk()
            ->assertSee('Alpha teachers')->assertDontSee('Beta teachers')
            ->assertSee('Wissel via de campuskeuze naar deze school om het lokale synchronisatiebeheer te openen.')
            ->assertSessionHas('ss_user.school_id',2);
        self::assertSame(['Beta teachers'=>'leerkracht','Beta admin'=>'administratie'],app(\App\Services\SchoolPortalSettings::class)->sync()['groups']);
        self::assertSame(['Alpha teachers'=>'leerkracht','Alpha admin'=>'administratie'],app(\App\Services\SchoolPortalSettings::class)->syncForSchool(1)['groups']);
        Http::assertNothingSent();
    }

    public function test_platform_management_from_linked_campus_requires_current_allowlist_and_ict_role(): void
    {
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $linked=\App\Services\StaffSchoolLinks::resolve($this->identity(1),2);
        $url=self::ORIGIN.'/platform/scholen/1/instellen';
        $this->withSession(['ss_user'=>$linked,'_token'=>'csrf'])->get($url)->assertOk();
        config(['portal_tenancy.platform_admin_ids'=>'22']);
        $this->get($url)->assertForbidden();
        $this->post($url,['_token'=>'csrf','school_name'=>'Wrong'])->assertForbidden();
        config(['portal_tenancy.platform_admin_ids'=>'11']);
        DB::table('users')->where('id',22)->update(['groupId'=>2]);
        $this->get($url)->assertForbidden();
        $this->post($url,['_token'=>'csrf','school_name'=>'Wrong'])->assertForbidden();
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        config(['portal_tenancy.platform_admin_ids'=>'22']);
        $this->withSession(['ss_user'=>$this->identity(2)])->get($url)->assertForbidden();
        $this->post($url,['_token'=>'csrf','school_name'=>'Wrong'])->assertForbidden();
        $this->assertDatabaseMissing('school_portal_settings',['school_id'=>1]);
        Http::assertNothingSent();
    }

    private function platformAdminFixtures(): array
    {
        (require database_path('migrations/2026_12_21_220000_create_platform_admin_grants.php'))->up();
        DB::table('users')->insert([
            ['id'=>33,'schoolid'=>1,'groupId'=>1,'smartschool_gebruikersnaam'=>'beheerder.test','voornaam'=>'Beheerder','name'=>'Test'],
            ['id'=>44,'schoolid'=>2,'groupId'=>1,'smartschool_gebruikersnaam'=>'beheerder.b','voornaam'=>'Beheerder','name'=>'Test'],
            ['id'=>55,'schoolid'=>1,'groupId'=>2,'smartschool_gebruikersnaam'=>'leerkracht.test','voornaam'=>'Leerkracht','name'=>'Test'],
        ]);
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $selected=[];
        foreach ([1=>33,2=>44] as $school=>$id) {
            $user=\App\Services\StaffSchoolLinks::candidates()->where('u.id',$id)->first();
            $selected[$school]=$id.':'.\App\Services\StaffSchoolLinks::fingerprint($user);
        }
        \App\Services\StaffSchoolLinks::link($selected,11);
        return [
            'primary'=>array_replace($this->identity(1,'synthetic-other-id'),['local_staff_id'=>33,'gebruikersnaam'=>'beheerder.test']),
            'secondary'=>array_replace($this->identity(2,'synthetic-other-b-id'),['local_staff_id'=>44,'gebruikersnaam'=>'beheerder.b']),
            'selection'=>'33:'.hash('sha256',json_encode([1,33,'beheerder.test'],JSON_THROW_ON_ERROR)),
        ];
    }

    public function test_platform_admin_grants_work_across_campuses_and_revoke_immediately(): void
    {
        $f=$this->platformAdminFixtures();
        $url=self::ORIGIN.'/platform/beheerders';
        $this->withSession(['ss_user'=>$f['secondary'],'_token'=>'csrf'])->get($url)->assertForbidden();
        $this->get(self::ORIGIN.'/beheer/back-ups')->assertForbidden();
        // Grant from a direct login on the secondary campus, auditing the primary administrator.
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf'])
            ->get($url)->assertOk()->assertSee('Beschermd noodaccount')->assertSee('beheerder.test')
            ->assertViewHas('candidates',fn($candidates)=>$candidates->count()===1 && $candidates->first()['selection']===$f['selection'])
            ->assertSessionHas('ss_user.school_id',2);
        $grant=['operation'=>'grant','selection'=>$f['selection'],'confirmed'=>1];
        $this->post($url,$grant)->assertStatus(419);
        $this->assertDatabaseCount('platform_admin_grants',0);
        $this->post($url,['_token'=>'csrf']+$grant)->assertRedirect($url)->assertSessionHas('ss_user.school_id',2);
        $this->assertDatabaseHas('platform_admin_grants',['staff_id'=>33,'granted_by'=>11]);
        $this->assertDatabaseHas('school_portal_audit',['school_id'=>1,'actor_id'=>11,'event'=>'platform_admin_granted','changed_fields'=>'{"staff_id":33}']);
        $this->get($url)->assertOk()->assertSee('beheerder.b')->assertSee('Toegekend');
        $this->withSession(['ss_user'=>$f['secondary'],'_token'=>'csrf'])->get($url)->assertOk()->assertSessionHas('ss_user.school_id',2);
        $this->get(self::ORIGIN.'/platform/scholen')->assertOk();
        $this->get(self::ORIGIN.'/beheer/back-ups')->assertOk();
        $this->post($url,['_token'=>'csrf','operation'=>'revoke','staff_id'=>11,'confirmed'=>1])->assertForbidden();
        $this->post($url,['_token'=>'csrf','operation'=>'revoke','staff_id'=>33,'confirmed'=>1])->assertForbidden();
        $this->app->forgetScopedInstances();
        $this->withSession(['ss_user'=>$f['primary'],'_token'=>'csrf'])->get($url)->assertOk();
        $this->app->forgetScopedInstances();
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf'])
            ->post($url,['_token'=>'csrf','operation'=>'revoke','staff_id'=>33,'confirmed'=>1])->assertRedirect($url);
        $this->assertDatabaseCount('platform_admin_grants',0);
        $this->assertDatabaseHas('school_portal_audit',['school_id'=>1,'actor_id'=>11,'event'=>'platform_admin_revoked','changed_fields'=>'{"staff_id":33}']);
        $this->withSession(['ss_user'=>$f['secondary'],'_token'=>'csrf'])->get($url)->assertForbidden();
        $this->get(self::ORIGIN.'/beheer/back-ups')->assertForbidden();
        $this->get(self::ORIGIN.'/beheer/systeemprestaties')->assertForbidden();
        $this->get(self::ORIGIN.'/platform/scholen')->assertForbidden();
        $this->post($url,['_token'=>'csrf']+$grant)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_platform_admin_grants_require_confirmation_and_current_valid_ict_identity(): void
    {
        $f=$this->platformAdminFixtures();
        $url=self::ORIGIN.'/platform/beheerders';
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf']);
        $grant=['_token'=>'csrf','operation'=>'grant','selection'=>$f['selection']];
        $this->postJson($url,$grant)->assertUnprocessable();
        $this->postJson($url,array_replace($grant,['confirmed'=>1,'selection'=>'55:'.hash('sha256',json_encode([1,55,'leerkracht.test']))]))->assertUnprocessable();
        $this->postJson($url,array_replace($grant,['confirmed'=>1,'selection'=>'44:'.hash('sha256',json_encode([2,44,'beheerder.b']))]))->assertUnprocessable();
        $this->postJson($url,array_replace($grant,['confirmed'=>1,'selection'=>'33:'.str_repeat('0',64)]))->assertUnprocessable();
        DB::table('users')->where('id',33)->update(['allowed_login'=>0]);
        $this->postJson($url,$grant+['confirmed'=>1])->assertUnprocessable();
        DB::table('users')->where('id',33)->update(['allowed_login'=>1]);
        $this->assertDatabaseCount('platform_admin_grants',0);
        $this->post($url,$grant+['confirmed'=>1])->assertRedirect($url);
        $this->postJson($url,$grant+['confirmed'=>1])->assertConflict();
        foreach (['groupId'=>2,'allowed_login'=>0,'smartschool_active'=>0,'smartschool_gebruikersnaam'=>'renamed.test'] as $field=>$value) {
            $old=DB::table('users')->where('id',33)->value($field);
            DB::table('users')->where('id',33)->update([$field=>$value]);
            self::assertFalse(SchoolContext::isPlatformAdminId(33));
            DB::table('users')->where('id',33)->update([$field=>$old]);
        }
        self::assertTrue(SchoolContext::isPlatformAdminId(33));
        // Even if server configuration is temporarily empty, the current admin cannot revoke itself.
        config(['portal_tenancy.platform_admin_ids'=>'']);
        $this->withSession(['ss_user'=>$f['primary'],'_token'=>'csrf'])
            ->post($url,['_token'=>'csrf','operation'=>'revoke','staff_id'=>33,'confirmed'=>1])->assertForbidden();
        $this->assertDatabaseHas('platform_admin_grants',['staff_id'=>33]);
        Http::assertNothingSent();
    }

    public function test_platform_admin_recovery_account_works_before_migration(): void
    {
        $url=self::ORIGIN.'/platform/beheerders';
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])->get($url)->assertOk()
            ->assertSee('pas beschikbaar na de migratie');
        $this->get(self::ORIGIN.'/platform/scholen')->assertOk();
        $this->post($url,['_token'=>'csrf','operation'=>'revoke','staff_id'=>11,'confirmed'=>1])->assertConflict();
        self::assertTrue(SchoolContext::isPlatformAdminId(11));
    }

    public function test_direct_secondary_platform_admin_retains_campus_and_primary_audit_identity(): void
    {
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $base=self::ORIGIN.'/platform/scholen';
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf'])
            ->get(self::ORIGIN.'/__central/dashboard')->assertOk()
            ->assertSee('href="'.$base.'"',false)->assertDontSee('name="platform_management"',false);
        foreach (['','/accounts','/1/instellen'] as $path) {
            $this->get($base.$path)->assertOk()->assertSessionHas('ss_user.school_id',2)
                ->assertSessionHas('ss_user.local_staff_id',22)->assertSessionMissing('ss_user.link_uuid');
        }
        $this->post($base.'/standaard',['default_school_id'=>1])->assertStatus(419);
        $this->assertDatabaseCount('platform_login_settings',0);
        $this->post($base.'/standaard',['_token'=>'csrf','default_school_id'=>1])
            ->assertRedirect($base)->assertSessionHas('ss_user.school_id',2);
        $this->assertDatabaseHas('platform_login_settings',['id'=>1,'default_school_id'=>1,'updated_by'=>11]);
        $this->assertDatabaseHas('school_portal_audit',['school_id'=>1,'event'=>'default_school_saved','actor_id'=>11]);
        $this->get(self::ORIGIN.'/__central/context')->assertJsonPath('school',2)->assertJsonPath('identity.local_staff_id',22);
        self::assertFalse(SchoolContext::mayManagePlatform(11));
        self::assertFalse(SchoolContext::mayActForPlatform(11));
        // A deliberate switch to the linked primary ICT account also retains platform access,
        // without granting the old implicit school-1-only operations.
        $this->post(self::ORIGIN.'/scholen-kiezen/1',['_token'=>'csrf','linked_switch'=>1])
            ->assertRedirect()->assertSessionHas('ss_user.school_id',1)->assertSessionHas('ss_user.local_staff_id',11);
        $this->app->forgetScopedInstances();
        $this->get($base)->assertOk()->assertSessionHas('ss_user.link_uuid');
        self::assertFalse(SchoolContext::mayManagePlatform(11));
        Http::assertNothingSent();
    }

    public function test_direct_secondary_platform_admin_access_is_revoked_on_every_request(): void
    {
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        $values=$this->installLinks();
        $base=self::ORIGIN.'/platform/scholen';
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf']);
        $this->get($base)->assertForbidden();
        \App\Services\StaffSchoolLinks::link($values,11);
        $this->get($base)->assertOk();
        $reject=function()use($base){
            $this->get($base)->assertForbidden();
            $this->post($base.'/standaard',['_token'=>'csrf','default_school_id'=>1])->assertForbidden();
            $this->get(self::ORIGIN.'/beheer/back-ups')->assertForbidden();
            $this->get(self::ORIGIN.'/beheer/systeemprestaties')->assertForbidden();
        };
        config(['portal_tenancy.platform_admin_ids'=>'22']);
        $reject();
        config(['portal_tenancy.platform_admin_ids'=>'11']);
        foreach ([11,22] as $id) {
            DB::table('users')->where('id',$id)->update(['groupId'=>2]);
            $reject();
            DB::table('users')->where('id',$id)->update(['groupId'=>1]);
        }
        foreach (['allowed_login','smartschool_active'] as $field) {
            DB::table('users')->where('id',11)->update([$field=>0]);
            $reject();
            DB::table('users')->where('id',11)->update([$field=>1]);
        }
        DB::table('staff_school_links')->where('school_id',1)->update(['fingerprint'=>str_repeat('0',64)]);
        $reject();
        \App\Services\StaffSchoolLinks::unlink(DB::table('staff_school_links')->value('person_uuid'),11);
        $reject();
        $this->assertDatabaseCount('platform_login_settings',0);
        Http::assertNothingSent();
    }

    public function test_direct_secondary_ict_without_primary_allowlist_cannot_view_shared_server_status_or_see_links(): void
    {
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        config(['portal_tenancy.platform_admin_ids'=>'22']);
        $this->withSession(['ss_user'=>$this->identity(2)])->get(self::ORIGIN.'/beheer/back-ups')->assertForbidden();
        $this->get(self::ORIGIN.'/beheer/systeemprestaties')->assertForbidden();
        $this->get(self::ORIGIN.'/beheer')->assertOk()
            ->assertDontSee(route('beheer.performance.index'))->assertDontSee(route('beheer.backups.index'));
    }

    public function test_direct_secondary_platform_admin_can_view_shared_server_status_without_switching(): void
    {
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        config(['lvs_performance.status_directory'=>null]);
        $this->withSession(['ss_user'=>$this->identity(2),'_token'=>'csrf']);
        $this->get(self::ORIGIN.'/beheer/back-ups')->assertForbidden();
        $this->get(self::ORIGIN.'/beheer/systeemprestaties')->assertForbidden();
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        foreach (['back-ups'=>'beheer.backups','systeemprestaties'=>'beheer.performance'] as $path=>$view) {
            $this->get(self::ORIGIN.'/beheer/'.$path)->assertOk()->assertViewIs($view)
                ->assertHeader('Cache-Control','no-store, private')
                ->assertSessionHas('ss_user.school_id',2)->assertSessionHas('ss_user.local_staff_id',22);
        }
        $this->get(self::ORIGIN.'/beheer')->assertOk()
            ->assertSee(route('beheer.performance.index'))->assertSee(route('beheer.backups.index'));
        self::assertFalse(SchoolContext::mayViewPlatformOperations(22));
        $this->post(self::ORIGIN.'/scholen-kiezen/1',['_token'=>'csrf','linked_switch'=>1])
            ->assertRedirect()->assertSessionHas('ss_user.school_id',1);
        $this->app->forgetScopedInstances();
        $this->get(self::ORIGIN.'/beheer/back-ups')->assertOk()->assertSessionHas('ss_user.link_uuid');
        $this->get(self::ORIGIN.'/beheer/systeemprestaties')->assertOk();
        self::assertFalse(SchoolContext::mayViewPlatformOperations(11));
        Http::assertNothingSent();
    }

    public function test_linked_server_status_requires_current_primary_admin_allowlist_and_local_ict_role(): void
    {
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $linked=\App\Services\StaffSchoolLinks::resolve($this->identity(1),2);
        $this->withSession(['ss_user'=>$linked])->get(self::ORIGIN.'/beheer/back-ups')->assertForbidden();
        DB::table('users')->where('id',22)->update(['groupId'=>1]);
        config(['portal_tenancy.platform_admin_ids'=>'']);
        $this->get(self::ORIGIN.'/beheer/systeemprestaties')->assertForbidden();
        $this->get(self::ORIGIN.'/beheer/back-ups')->assertForbidden();
    }

    public function test_a_link_does_not_confer_platform_management_from_a_secondary_login(): void
    {
        \App\Services\StaffSchoolLinks::link($this->installLinks(),11);
        $linked=\App\Services\StaffSchoolLinks::resolve($this->identity(2),1);
        $this->withSession(['ss_user'=>$linked])->get(self::ORIGIN.'/platform/scholen/accounts')->assertForbidden();
    }

    public function test_switcher_hidden_until_explicitly_linked_and_target_must_remain_active(): void
    {
        $values=$this->installLinks();
        $this->withSession(['ss_user'=>$this->identity(1)]);
        $this->get(self::ORIGIN.'/platform/scholen/accounts')->assertOk()->assertDontSee('name="linked_switch"',false);
        \App\Services\StaffSchoolLinks::link($values,11);
        $this->get(self::ORIGIN.'/platform/scholen/accounts')->assertOk()->assertSee('name="linked_switch"',false);
        DB::table('users')->where('id',22)->update(['smartschool_active'=>0]);
        self::assertNull(Central::account(request(),2));
    }

    public function test_direct_staff_search_and_add_without_group_membership(): void
    {
        $this->installLinks();
        (require database_path('migrations/2026_12_16_234000_create_staff_direct_imports.php'))->up();
        Schema::table('users',function(Blueprint $t){
            $t->string('gebruikersnaam')->nullable()->unique();$t->string('email')->nullable();
            $t->string('password')->nullable();$t->timestamps();
        });
        $person=['username'=>'extra.collega','first'=>'Test','last'=>'Medewerker','email'=>'extra@example.invalid'];
        $service=\Mockery::mock(\App\Services\StaffDirectImports::class)->makePartial();
        $service->shouldReceive('lookup')->twice()->with(2,'extra.collega')->andReturn($person);
        $this->app->instance(\App\Services\StaffDirectImports::class,$service);
        $url=self::ORIGIN.'/platform/scholen/accounts';
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])
            ->post($url,['_token'=>'csrf','staff_lookup_action'=>'search','school'=>2,'username'=>'extra.collega'])
            ->assertRedirect($url.'#smartschool-zoeken')->assertSessionHas('staff_lookup.person.username','extra.collega');
        $this->assertDatabaseMissing('users',['smartschool_gebruikersnaam'=>'extra.collega']);
        $this->post($url,['_token'=>'csrf','staff_lookup_action'=>'import','school'=>2,'username'=>'extra.collega',
            'role'=>'ict_coordinator','confirm_import'=>'1','proof'=>$service->proof(2,$person)])->assertRedirect($url);
        $this->assertDatabaseHas('users',['schoolid'=>2,'smartschool_gebruikersnaam'=>'extra.collega','groupId'=>1,'allowed_login'=>1]);
        $this->assertDatabaseHas('staff_direct_imports',['school_id'=>2,'username'=>'extra.collega','host'=>'test-b.smartschool.be']);
        $id=(int)DB::table('users')->where('smartschool_gebruikersnaam','extra.collega')->value('id');
        self::assertTrue(\App\Services\StaffDirectImports::fresh(2,$id,'extra.collega','test-b.smartschool.be'));
        DB::table('staff_direct_imports')->update(['last_verified_at'=>now()->subHours(37)]);
        self::assertFalse(\App\Services\StaffDirectImports::fresh(2,$id,'extra.collega','test-b.smartschool.be'));
        Http::assertNothingSent();
    }

    public function test_direct_lookup_requires_positive_staff_role_and_active_status(): void
    {
        $service=new \App\Services\StaffDirectImports;
        $row=['gebruikersnaam'=>'extra','voornaam'=>'Test','naam'=>'Persoon','basisrol'=>'leerkracht','status'=>'actief'];
        self::assertSame('extra',$service->parse(json_encode($row),'extra')['username']);
        self::assertNull($service->parse(array_replace($row,['basisrol'=>'leerling']),'extra'));
        self::assertNull($service->parse(array_replace($row,['status'=>'niet actief']),'extra'));
        self::assertNull($service->parse($row,'extra',['extra']));
        $this->expectException(\RuntimeException::class);
        $service->parse(array_replace($row,['basisrol'=>'onbekend']),'extra');
    }

    public function test_direct_import_cannot_override_an_existing_role_or_manual_login_block(): void
    {
        $this->installLinks();
        (require database_path('migrations/2026_12_16_234000_create_staff_direct_imports.php'))->up();
        Schema::table('users',fn(Blueprint $t)=>$t->timestamps());
        DB::table('users')->where('id',22)->update(['allowed_login'=>0,'smartschool_active'=>0]);
        $person=['username'=>'collega','first'=>'Alex','last'=>'Test','email'=>''];
        $service=\Mockery::mock(\App\Services\StaffDirectImports::class)->makePartial();
        $service->shouldReceive('lookup')->once()->with(2,'collega')->andReturn($person);
        $this->app->instance(\App\Services\StaffDirectImports::class,$service);
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])
            ->post(self::ORIGIN.'/platform/scholen/accounts',['_token'=>'csrf','staff_lookup_action'=>'import','school'=>2,
                'username'=>'collega','role'=>'ict_coordinator','confirm_import'=>'1','proof'=>$service->proof(2,$person)])->assertRedirect();
        $this->assertDatabaseHas('users',['id'=>22,'groupId'=>2,'allowed_login'=>0,'smartschool_active'=>1]);
        $this->assertDatabaseHas('staff_direct_imports',['user_id'=>22,'school_id'=>2]);
    }

    public function test_staff_account_page_uses_configured_campus_names_even_when_school_is_not_released(): void
    {
        $this->installLinks();
        (require database_path('migrations/2026_12_16_234000_create_staff_direct_imports.php'))->up();
        DB::table('scholen')->where('id',2)->update(['schoolnaam'=>'Testschool']);
        DB::table('school_portal_settings')->where('school_id',2)->update(['school_name'=>'Testschool','campus'=>'Campus B']);
        DB::table('scholen')->insert(['id'=>3,'schoolnaam'=>'Testschool']);
        DB::table('school_portal_settings')->insert(['school_id'=>3,'school_name'=>'Testschool','campus'=>'Campus C',
            'portal_slug'=>'testschool-c','smartschool_host'=>'test-c.smartschool.be','modules'=>'[]']);
        $this->withSession(['ss_user'=>$this->identity(1)])
            ->get(self::ORIGIN.'/platform/scholen/accounts')->assertOk()
            ->assertViewHas('schools',fn($schools)=>$schools->get(2)==='Testschool Campus B' && $schools->get(3)==='Testschool Campus C')
            ->assertSee('Testschool Campus B')->assertSee('Testschool Campus C');
    }

    public function test_username_lookup_prefers_specific_operation_and_has_a_legacy_fallback(): void
    {
        $service=new \App\Services\StaffDirectImports;
        $client=new class {
            public array $calls=[];
            public function getUserDetailsByUsername($code,$username) { $this->calls[]='username'; return 3; }
            public function getUserDetails($code,$username) {
                $this->calls[]='legacy';
                return json_encode(['gebruikersnaam'=>$username,'voornaam'=>'Test','naam'=>'Medewerker','basisrol'=>'leerkracht','status'=>'actief']);
            }
        };
        self::assertSame('extra',$service->lookupWithClient($client,'synthetic','extra')['username']);
        self::assertSame(['username','legacy'],$client->calls);
    }

    public function test_lookup_failure_keeps_school_and_username_and_displays_safe_feedback(): void
    {
        $this->installLinks();
        (require database_path('migrations/2026_12_16_234000_create_staff_direct_imports.php'))->up();
        $service=\Mockery::mock(\App\Services\StaffDirectImports::class)->makePartial();
        $service->shouldReceive('lookup')->once()->with(2,'missing.test')
            ->andThrow(new \App\Services\StaffLookupException('Smartschool antwoordde met foutcode 3.'));
        $this->app->instance(\App\Services\StaffDirectImports::class,$service);
        $url=self::ORIGIN.'/platform/scholen/accounts';
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])
            ->post($url,['_token'=>'csrf','staff_lookup_action'=>'search','school'=>2,'username'=>'missing.test'])
            ->assertRedirect($url.'#smartschool-zoeken')->assertSessionHas('staff_lookup_error','Smartschool antwoordde met foutcode 3.')
            ->assertSessionHas('_old_input.username','missing.test')->assertSessionHas('_old_input.school',2);
        $this->get($url)->assertOk()->assertSee('Zoekactie niet gelukt')->assertSee('Smartschool antwoordde met foutcode 3.')->assertSee('missing.test');
        $this->assertDatabaseCount('staff_direct_imports',0);
    }

    public function test_platform_admin_can_add_and_activate_school_two_staff_sources_without_switching(): void
    {
        (require database_path('migrations/2026_12_11_160000_create_school_staff_sync_sources.php'))->up();
        (require database_path('migrations/2026_12_08_050000_create_school_sync_settings.php'))->up();
        DB::table('school_sync_settings')->insert(['school_id'=>2,'teacher_group'=>'staff','administration_group'=>'office',
            'student_class_codes'=>'A1','min_teachers'=>1,'min_administration'=>1,'min_total'=>2,'service_accounts'=>'ict']);
        $primary=['Teachers A'=>'leerkracht','Office A'=>'administratie'];
        \App\Services\StaffSyncSources::stage($primary,1);
        \App\Services\StaffSyncSources::recordPreview($primary,'ok',1);
        self::assertTrue(\App\Services\StaffSyncSources::activate(1));
        $proposed=['staff'=>'leerkracht','office'=>'administratie','Campus Speelhof'=>'administratie'];
        $service=\Mockery::mock(\App\Services\PlatformStaffGroups::class)->makePartial();
        $service->shouldReceive('preview')->once()->with(2,$proposed)->andReturn('3 unieke accounts');
        $this->app->instance(\App\Services\PlatformStaffGroups::class,$service);
        $url=self::ORIGIN.'/platform/scholen/2/personeelsgroepen';
        $this->withSession(['ss_user'=>$this->identity(1),'_token'=>'csrf'])
            ->get($url)->assertOk()->assertSee('Personeelsgroepen beheren');
        $rows=collect($proposed)->map(fn($role,$name)=>compact('name','role'))->values()->all();
        $this->post($url,['_token'=>'csrf','action'=>'stage','groups'=>$rows])->assertRedirect($url);
        self::assertSame($proposed,\App\Services\StaffSyncSources::pending(2));
        self::assertSame(['staff'=>'leerkracht','office'=>'administratie'],$service->groups(2));
        $activate=['_token'=>'csrf','action'=>'activate','confirm'=>'1','hash'=>\App\Services\StaffSyncSources::hash($proposed)];
        $this->post($url,$activate)->assertStatus(409);
        $this->post($url,['_token'=>'csrf','action'=>'preview'])->assertRedirect($url);
        $this->post($url,$activate)->assertRedirect($url);
        self::assertSame($proposed,$service->groups(2));
        self::assertSame($primary,\App\Services\StaffSyncSources::active([],1));
        $this->assertDatabaseHas('school_portal_audit',['school_id'=>2,'event'=>'staff_groups_activated']);
        $this->assertDatabaseCount('users',2);
        Http::assertNothingSent();
    }

    public function test_platform_group_preview_counts_unique_members_and_rejects_student_groups(): void
    {
        $service=new \App\Services\PlatformStaffGroups;
        $client=new class {
            public function getAllAccountsExtended($code,$group,$recursive) {
                return [['gebruikersnaam'=>$group==='extra'?'office':$group,'basisrol'=>$group==='students'?'leerling':'leerkracht']];
            }
        };
        $sync=(object)['min_teachers'=>1,'min_administration'=>1,'min_total'=>2];
        self::assertStringContainsString('Totaal: 2 unieke accounts',$service->check($client,'synthetic',$sync,['staff'=>'leerkracht','office'=>'administratie','extra'=>'administratie']));
        $this->expectException(\RuntimeException::class);
        $service->check($client,'synthetic',$sync,['staff'=>'leerkracht','students'=>'administratie']);
    }
}
