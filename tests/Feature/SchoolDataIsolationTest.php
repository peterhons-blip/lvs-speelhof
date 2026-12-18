<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveSchoolContext;
use App\Http\Middleware\VerifySchoolSession;
use App\Models\LibraryBook;
use App\Models\LibraryCopy;
use App\Services\SchoolContext;
use App\Services\SchoolData;
use App\Services\SchoolPortalSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class SchoolDataIsolationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Never reuse the configured application database, even if a local .env exists.
        config([
            'database.default'=>'sqlite',
            'database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null,
            'portal_tenancy.enabled'=>true,
            'portal_tenancy.hosts_json'=>'{"a.example.be":1,"b.example.be":2}',
            'session.driver'=>'array',
            'mail.default'=>'array',
        ]);
        DB::purge('sqlite');
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('library_books',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->string('isbn');
            $t->string('title');
            $t->timestamps();
            $t->unique(['school_id','isbn']);
        });
        Schema::create('library_copies',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('book_id');
            $t->string('barcode');
            $t->timestamps();
            $t->unique(['school_id','barcode']);
        });
        Schema::create('library_settings',function(Blueprint $t){
            $t->unsignedBigInteger('school_id');
            $t->string('key');
            $t->string('value');
            $t->primary(['school_id','key']);
        });
        Schema::create('library_import_batches',function(Blueprint $t){
            $t->id(); // Deliberately incomplete legacy schema.
        });
        $this->school(1);
    }

    private function school(int $id): void
    {
        $context=new SchoolContext();
        $context->bind($id);
        $this->app->instance(SchoolContext::class,$context);
        $this->app->forgetInstance(SchoolData::class);
        $this->app->forgetInstance(SchoolPortalSettings::class);
    }

    private function externalStudents(): \App\Services\ExternalPortalAccess
    {
        Schema::create('leerlingen',function(Blueprint $t){
            $t->id();$t->integer('schoolid');$t->boolean('active');$t->string('gebruikersnaam');
            $t->string('geboortedatum')->nullable();
        });
        foreach ([1,2] as $school) DB::table('leerlingen')->insert(['id'=>$school,'schoolid'=>$school,
            'active'=>1,'gebruikersnaam'=>'pupil.test','geboortedatum'=>'2008-12-18']);
        return app(\App\Services\ExternalPortalAccess::class);
    }

    public function test_coaccount_access_ends_at_brussels_midnight_and_student_access_remains(): void
    {
        $access=$this->externalStudents();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-17 23:59:59','Europe/Brussels'));
        self::assertNotNull($access->student('pupil.test','coaccount',1));
        $this->travelTo(\Carbon\Carbon::parse('2026-12-18 00:00:00','Europe/Brussels'));
        self::assertNull($access->student('pupil.test','coaccount',1));
        self::assertNotNull($access->student('pupil.test','leerling',1));
    }

    public function test_coaccount_requires_a_real_past_birth_date(): void
    {
        $access=$this->externalStudents();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-18 10:00','Europe/Brussels'));
        foreach ([null,'','2015-02-29','2016-04-31','yesterday','2026-12-19'] as $date) {
            DB::table('leerlingen')->where('id',1)->update(['geboortedatum'=>$date]);
            $this->app->instance('request',Request::create('/','POST'));
            self::assertNull($access->student('pupil.test','coaccount',1));
        }
    }

    public function test_external_session_and_student_must_belong_to_same_active_school(): void
    {
        $access=$this->externalStudents();
        $request=Request::create('/','POST');
        $request->setLaravelSession(app('session')->driver());
        $this->app->instance('request',$request);
        $request->session()->put('ss_user',['school_id'=>2,'leerling_id'=>1,
            'gebruikersnaam'=>'pupil.test','principal_type'=>'leerling']);
        self::assertNull($access->current($request));
        self::assertNull($access->student('pupil.test','leerling',2));
        $this->school(2);
        $request->session()->put('ss_user.leerling_id',2);
        self::assertSame(2,$access->current($request)->id);
        DB::table('leerlingen')->where('id',2)->update(['active'=>0]);
        self::assertNull($access->current($request));
    }

    public function test_same_isbn_and_barcode_are_independent_per_school(): void
    {
        $first=LibraryBook::create(['isbn'=>'9780000000002','title'=>'School A']);
        $copyA=$first->copies()->create(['barcode'=>'TEST-001']);
        $this->school(2);
        $second=LibraryBook::create(['isbn'=>'9780000000002','title'=>'School B']);
        $copyB=$second->copies()->create(['barcode'=>'TEST-001']);
        self::assertNotSame($first->id,$second->id);
        self::assertNotSame($copyA->id,$copyB->id);
        self::assertSame(2,(int)$second->school_id);
        self::assertSame(2,(int)$copyB->school_id);
        self::assertNull(LibraryBook::find($first->id));
        self::assertNull(LibraryCopy::find($copyA->id));
        self::assertSame('School B',LibraryBook::firstOrFail()->title);
        self::assertSame($second->id,$copyB->book()->firstOrFail()->id);
        $this->school(1);
        self::assertNull(LibraryBook::find($second->id));
        self::assertNull(LibraryCopy::find($copyB->id));
        self::assertSame('School A',LibraryBook::firstOrFail()->title);
    }

    public function test_query_builder_and_validation_do_not_find_other_school_records(): void
    {
        $a=SchoolData::insertGetId('library_books',['isbn'=>'ISBN-A','title'=>'School A']);
        $this->school(2);
        self::assertFalse(SchoolData::table('library_books')->where('id',$a)->exists());
        self::assertFalse(Validator::make(['book'=>$a],['book'=>[SchoolData::exists('library_books','id')]])->passes());
        self::assertTrue(Validator::make(['isbn'=>'ISBN-A'],['isbn'=>[SchoolData::unique('library_books','isbn')]])->passes());
        $b=SchoolData::insertGetId('library_books',['isbn'=>'ISBN-A','title'=>'School B']);
        self::assertSame(2,(int)DB::table('library_books')->where('id',$b)->value('school_id'));
        self::assertSame(0,SchoolData::table('library_books')->where('id',$a)->update(['title'=>'Changed']));
        self::assertSame(0,SchoolData::table('library_books')->where('id',$a)->delete());
        self::assertSame('School A',DB::table('library_books')->where('id',$a)->value('title'));
        self::assertFalse(Validator::make(['isbn'=>'ISBN-A'],['isbn'=>[SchoolData::unique('library_books','isbn')]])->passes());
        $this->school(1);
        self::assertSame([$a],SchoolData::table('library_books as b')->pluck('b.id')->all());
    }

    public function test_settings_with_same_key_remain_separate(): void
    {
        SchoolData::updateOrInsert('library_settings',['key'=>'loan_days'],['value'=>'14']);
        $this->school(2);
        SchoolData::updateOrInsert('library_settings',['key'=>'loan_days'],['value'=>'21']);
        SchoolData::updateOrInsert('library_settings',['key'=>'loan_days'],['value'=>'28']);
        self::assertSame('28',SchoolData::table('library_settings')->where('key','loan_days')->value('value'));
        $this->school(1);
        self::assertSame('14',SchoolData::table('library_settings')->where('key','loan_days')->value('value'));
        self::assertSame(2,DB::table('library_settings')->count());
    }

    public function test_forged_school_id_is_rejected(): void
    {
        $this->school(2);
        $this->expectException(LogicException::class);
        SchoolData::insert('library_books',['school_id'=>1,'isbn'=>'FAKE','title'=>'Not allowed']);
    }

    public function test_cross_school_parent_is_rejected(): void
    {
        $a=LibraryBook::create(['isbn'=>'ISBN-A','title'=>'School A']);
        $this->school(2);
        $copy=new LibraryCopy(['barcode'=>'INVALID']);
        $copy->book_id=$a->id;
        $this->expectException(LogicException::class);
        $copy->save();
    }

    public function test_previously_loaded_model_cannot_be_saved_in_another_school_context(): void
    {
        $a=LibraryBook::create(['isbn'=>'ISBN-A','title'=>'School A']);
        $this->school(2);
        $a->title='Not allowed';
        $this->expectException(LogicException::class);
        $a->save();
    }

    public function test_incomplete_schema_fails_closed(): void
    {
        $this->school(2);
        $this->expectException(LogicException::class);
        SchoolData::table('library_import_batches')->count();
    }

    public function test_unknown_and_unreleased_hosts_cannot_reach_the_application(): void
    {
        foreach (['unknown.example.be'=>404,'b.example.be'=>503] as $host=>$status) {
            $this->app->instance(SchoolContext::class,new SchoolContext());
            try {
                (new ResolveSchoolContext())->handle(Request::create('https://'.$host),function(){
                    self::fail('Unreleased host reached application.');
                });
                self::fail('Unreleased host was not blocked.');
            } catch (HttpException $exception) {
                self::assertSame($status,$exception->getStatusCode());
            }
        }
    }

    public function test_external_messages_remain_blocked_for_unreleased_schools(): void
    {
        $this->school(2);
        self::assertFalse(app(SchoolPortalSettings::class)->externalMessagesAllowed());
    }

    public function test_session_from_another_school_is_invalidated(): void
    {
        $this->school(2);
        $request=Request::create('https://b.example.be');
        $session=$this->app['session']->driver('array');
        $session->start();
        $session->put('ss_user',['school_id'=>1,'username'=>'same.username']);
        $request->setLaravelSession($session);
        $response=(new VerifySchoolSession())->handle($request,function(){
            self::fail('Cross-school session reached application.');
        });
        self::assertSame(302,$response->getStatusCode());
        self::assertFalse($session->has('ss_user'));
    }

    public function test_smartschool_configuration_rejects_non_smartschool_hosts_and_full_wsdl_urls(): void
    {
        self::assertTrue(SchoolPortalSettings::validSmartschoolHost('school.smartschool.be'));
        self::assertFalse(SchoolPortalSettings::validSmartschoolHost('school.smartschool.be.example.org'));
        self::assertFalse(SchoolPortalSettings::validSmartschoolHost('127.0.0.1'));
        self::assertTrue(SchoolPortalSettings::validSoapPath('/Webservices/V3?wsdl'));
        self::assertFalse(SchoolPortalSettings::validSoapPath('https://example.org/Webservices/V3?wsdl'));
    }
}
