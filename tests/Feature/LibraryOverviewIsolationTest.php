<?php

namespace Tests\Feature;

use App\Services\LibraryAccess;
use App\Services\LibraryOverview;
use App\Services\SchoolContext;
use App\Services\SchoolData;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class LibraryOverviewIsolationTest extends TestCase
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
        Schema::create('library_loans',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('school_id');$t->date('due_date');$t->timestamp('returned_at')->nullable();
        });
        Schema::create('library_copies',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('school_id');$t->string('condition');$t->timestamp('qr_printed_at')->nullable();
        });
        Schema::create('external_library_requests',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('school_id');$t->unsignedBigInteger('leerling_id')->nullable();$t->unsignedBigInteger('staff_user_id')->nullable();$t->string('request_type');$t->string('status');$t->date('reserved_until')->nullable();
        });
        Schema::create('library_import_items',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('school_id');$t->string('status');
        });
        foreach (['leerlingen','users'] as $name) Schema::create($name,function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('schoolid');
        });
        foreach ([1,2] as $school) {
            DB::table('users')->insert(['id'=>$school,'schoolid'=>$school]);
            for ($n=0;$n<$school;$n++) {
                DB::table('library_loans')->insert(['school_id'=>$school,'due_date'=>'2000-01-01']);
                DB::table('library_copies')->insert(['school_id'=>$school,'condition'=>'beschadigd']);
                DB::table('external_library_requests')->insert(['school_id'=>$school,'staff_user_id'=>$school,'request_type'=>'reserve','status'=>'pending']);
                DB::table('library_import_items')->insert(['school_id'=>$school,'status'=>'wachten']);
            }
        }
        // Incorrect legacy ownership must not expose another school's borrower.
        DB::table('external_library_requests')->insert(['school_id'=>1,'staff_user_id'=>2,'request_type'=>'reserve','status'=>'pending']);
    }

    private function school(int $school): void
    {
        $context=new SchoolContext();
        $context->bind($school);
        $this->app->instance(SchoolContext::class,$context);
        $this->app->forgetInstance(SchoolData::class);
    }

    public function test_followup_counts_are_isolated_by_school(): void
    {
        $this->mock(LibraryAccess::class,fn($mock)=>$mock->shouldReceive('has')->andReturn(true));
        foreach ([1,2] as $school) {
            $this->school($school);
            $actions=collect(app(LibraryOverview::class)->followup(Request::create('/bibliotheek')))->keyBy('label');
            foreach (['Achterstallige uitleningen','Reserveringen te behandelen','Beschadigde exemplaren','QR-etiketten nog te bevestigen','ISBN-imports in wachtrij'] as $label) {
                self::assertSame($school,$actions->get($label)['count'],$label);
            }
            self::assertSame(0,$actions->get('Verlengingen te behandelen')['count']);
        }
    }

    public function test_followup_only_contains_authorized_actions(): void
    {
        $this->school(1);
        $this->mock(LibraryAccess::class,fn($mock)=>$mock->shouldReceive('has')->andReturnUsing(fn($request,$permission)=>in_array($permission,['bibliotheek.view','bibliotheek.loans.view'],true)));
        $actions=app(LibraryOverview::class)->followup(Request::create('/bibliotheek'));
        self::assertCount(1,$actions);
        self::assertSame('Achterstallige uitleningen',$actions[0]['label']);
    }
}
