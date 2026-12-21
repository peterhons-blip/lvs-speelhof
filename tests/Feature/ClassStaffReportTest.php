<?php

namespace Tests\Feature;

use App\Console\Commands\SmartschoolSyncClassStaff;
use App\Services\{ClassStaffLinks,NightlyReport,NightlyReportDetails,SchoolContext};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Http,Mail,Schema};
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

final class ClassStaffReportTest extends TestCase
{
    private string $year;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null,'cache.default'=>'array','mail.default'=>'array',
            'portal_tenancy.enabled'=>true,'portal_tenancy.central'=>true,'portal_tenancy.local_demo'=>false]);
        DB::purge('sqlite');
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        self::assertTrue(app()->environment('testing'));
        Http::preventStrayRequests();Mail::fake();
        app(SchoolContext::class)->bind(2);
        $this->year=ClassStaffLinks::year();
        Schema::create('scholen',fn(Blueprint $t)=>$t->id());
        Schema::create('school_releases',function(Blueprint $t){
            $t->integer('school_id');$t->string('smartschool_host');$t->string('mode');
            $t->boolean('sync_enabled');$t->boolean('jobs_enabled');$t->boolean('messages_enabled');
        });
        Schema::create('school_portal_settings',function(Blueprint $t){
            $t->integer('school_id');$t->string('smartschool_host');
        });
        Schema::create('school_sync_settings',function(Blueprint $t){
            $t->integer('school_id');$t->string('teacher_group');$t->string('administration_group');
            $t->string('student_class_codes');$t->string('student_email_domain')->nullable();
            $t->string('service_accounts')->nullable();
            foreach (['min_teachers','min_administration','min_total'] as $field) $t->integer($field)->default(1);
        });
        Schema::create('klassen',function(Blueprint $t){$t->id();$t->integer('schoolid');$t->string('klasnaam');});
        Schema::create('leerlingen',function(Blueprint $t){
            $t->id();$t->integer('schoolid');$t->integer('klasid');$t->boolean('active');$t->string('gebruikersnaam');
        });
        Schema::create('users',function(Blueprint $t){
            $t->id();$t->integer('schoolid');$t->string('smartschool_gebruikersnaam');$t->string('voornaam');$t->string('name');$t->boolean('smartschool_active');
        });
        foreach (['2026_11_27_070000_create_class_staff_links','2026_11_27_080000_add_courses_to_class_staff_links',
            '2026_11_27_100000_create_skore_student_teacher_links'] as $migration) (require database_path('migrations/'.$migration.'.php'))->up();
        DB::table('scholen')->insert(['id'=>2]);
        DB::table('school_portal_settings')->insert(['school_id'=>2,'smartschool_host'=>'fixture.smartschool.be']);
        DB::table('school_releases')->insert(['school_id'=>2,'smartschool_host'=>'fixture.smartschool.be','mode'=>'active','sync_enabled'=>1,'jobs_enabled'=>0,'messages_enabled'=>0]);
        DB::table('school_sync_settings')->insert(['school_id'=>2,'teacher_group'=>'staff','administration_group'=>'admin','student_class_codes'=>'A,B']);
        foreach ([10=>'1A',20=>'1B',30=>'AndereCampus'] as $id=>$name) DB::table('klassen')->insert(['id'=>$id,'schoolid'=>$id===30?1:2,'klasnaam'=>$name]);
        foreach ([11=>10,12=>10,13=>10,21=>20,31=>30] as $id=>$class) DB::table('leerlingen')->insert(['id'=>$id,'schoolid'=>$class===30?1:2,'klasid'=>$class,'active'=>1,'gebruikersnaam'=>'pupil-private-'.$id]);
        foreach ([1=>'Gewijzigd',2=>'Verdwenen',3=>'Nieuw',4=>'Gelijk',5=>'Onbedekt',6=>'AndereCampus'] as $id=>$name) DB::table('users')->insert(['id'=>$id,'schoolid'=>$id===6?1:2,'smartschool_gebruikersnaam'=>'staff.'.$id,'voornaam'=>$name,'name'=>'Test','smartschool_active'=>1]);
        $this->oldLink(10,1,'teacher',['Wiskunde','Nederlands']);
        $this->oldLink(10,2,'teacher',['Engels']);
        $this->oldLink(10,4,'teacher',['Wetenschappen','Muziek']);
        $this->oldLink(20,5,'teacher',['OnbedektVak']);
        $this->oldLink(30,6,'teacher',['AndereCampusVak'],1);
        $this->oldLink(10,2,'mentor',null);
        $this->oldLink(20,5,'mentor',null);
        foreach ([[1,11,['Wiskunde']],[1,12,['Nederlands']],[2,11,['Engels']],[4,11,['Muziek','Wetenschappen']],[4,12,['Wetenschappen']]] as [$uid,$student,$courses]) {
            $this->oldStudent(10,$uid,$student,$courses);
        }
        $this->oldStudent(20,5,21,['OnbedektVak']);
        $this->oldStudent(30,6,31,['AndereCampusVak'],1);
    }

    private function oldLink(int $class,int $user,string $kind,?array $courses,int $school=2): void
    {
        DB::table('class_staff_links')->insert(['school_id'=>$school,'school_year'=>$this->year,'class_id'=>$class,'user_id'=>$user,
            'kind'=>$kind,'source'=>'smartschool','courses'=>$courses===null?null:json_encode($courses)]);
    }

    private function oldStudent(int $class,int $user,int $student,array $courses,int $school=2): void
    {
        DB::table('skore_student_teacher_links')->insert(['school_id'=>$school,'school_year'=>$this->year,'class_id'=>$class,'user_id'=>$user,
            'student_id'=>$student,'courses'=>json_encode($courses)]);
    }

    private function previews(): array
    {
        $row=fn($user,$courses)=>['class_id'=>10,'user_id'=>$user,'courses'=>$courses];
        $student=fn($user,$id,$courses)=>$row($user,$courses)+['student_id'=>$id];
        $teacher=['rows'=>[$row(1,['Nederlands','Frans']),$row(3,['Engels']),$row(4,['Muziek','Wetenschappen'])],
            'errors'=>[],'covered'=>[10],'source'=>'skore','student_rows'=>[
                $student(1,11,['Frans']),$student(1,13,['Nederlands']),$student(3,11,['Engels']),
                $student(4,11,['Wetenschappen','Muziek']),$student(4,12,['Wetenschappen']),
            ]];
        $mentor=['rows'=>[['class_id'=>10,'user_id'=>3]],'errors'=>[],'covered'=>[10]];
        return [$teacher,$mentor];
    }

    private function runSync(bool $apply,?array $teacherOverride=null,int $exit=0): string
    {
        [$teacher,$mentor]=$this->previews();
        $links=new class($teacherOverride??$teacher,$mentor) extends ClassStaffLinks {
            public function __construct(private array $teacher,private array $mentor) {}
            public function teacherPreview(): array {return $this->teacher;}
            public function smartschoolMentorPreview(): array {return $this->mentor;}
        };
        $this->app->instance(ClassStaffLinks::class,$links);
        $command=new SmartschoolSyncClassStaff();
        $command->setLaravel($this->app);
        $tester=new CommandTester($command);
        self::assertSame($exit,$tester->execute(['--schoolid'=>2,'--apply'=>$apply]),$tester->getDisplay());
        Mail::assertNothingSent();Http::assertNothingSent();
        return $tester->getDisplay();
    }

    public function test_report_distinguishes_real_class_course_and_individual_changes_from_rewrites(): void
    {
        self::assertStringNotContainsString('CLASS_LINK_REPORT:',$this->runSync(false));
        $this->assertDatabaseHas('class_staff_links',['school_id'=>2,'class_id'=>10,'user_id'=>2,'kind'=>'teacher']);
        $output=$this->runSync(true);
        $detail=NightlyReportDetails::classLinks($output);
        foreach (['Vakleerkrachten · toegevoegd: 1','Vakleerkrachten · verwijderd: 1','Vakleerkrachten · gewijzigd: 1',
            'Klastitularissen · toegevoegd: 1','Klastitularissen · verwijderd: 1',
            'Gewijzigd Test (staff.1) — 1A · vakken toegevoegd: Frans; vakken verwijderd: Wiskunde; individuele lesrelaties: 1 toegevoegd, 1 verwijderd, vakken gewijzigd bij 1 leerling(en)',
            'Verdwenen Test (staff.2) — 1A · vakken: Engels','Nieuw Test (staff.3) — 1A · vakken: Engels',
            "Klastitularissen toegevoegd:\n• Nieuw Test (staff.3) — 1A",
            "Klastitularissen verwijderd:\n• Verdwenen Test (staff.2) — 1A"] as $expected) self::assertStringContainsString($expected,$detail);
        foreach (['Onbedekt','AndereCampus','Gelijk Test','pupil-private','student_id'] as $private) self::assertStringNotContainsString($private,$detail);
        self::assertStringNotContainsString('pupil-private',$output);
        $this->assertDatabaseHas('class_staff_links',['school_id'=>2,'class_id'=>20,'user_id'=>5,'kind'=>'teacher']);
        $this->assertDatabaseHas('class_staff_links',['school_id'=>1,'class_id'=>30,'user_id'=>6,'kind'=>'teacher']);
        $this->assertDatabaseHas('skore_student_teacher_links',['school_id'=>2,'class_id'=>20,'student_id'=>21]);
        $this->assertDatabaseHas('skore_student_teacher_links',['school_id'=>1,'class_id'=>30,'student_id'=>31]);
        $repeat=NightlyReportDetails::classLinks($this->runSync(true));
        self::assertStringContainsString('Vakleerkrachten: geen wijzigingen binnen de gecontroleerde klassen.',$repeat);
        self::assertStringContainsString('Klastitularissen: geen wijzigingen binnen de gecontroleerde klassen.',$repeat);
        self::assertStringNotContainsString('• ',$repeat);
        $formatted=NightlyReport::formatSyncDetail('class_staff_sync',"Leerkrachten: 3 koppelingen; Klastitularissen: 1 koppelingen.\n".$detail);
        $html=view('emails.nightly-report',['title'=>'Klaskoppelingen','items'=>[['title'=>'Klaskoppelingen','label'=>'Gelukt','timing'=>'Start 05:00','group'=>'ok','detail'=>$formatted]],
            'counts'=>['ok'=>1,'attention'=>0,'waiting'=>0],'stamp'=>'21/12/2026','url'=>'https://example.test'])->render();
        self::assertStringContainsString('Vakleerkrachten gewijzigd (1)',$html);
        self::assertStringContainsString('vakken toegevoegd: Frans',$html);
    }

    public function test_individual_subject_changes_are_visible_even_when_class_subjects_are_unchanged(): void
    {
        $this->runSync(true);
        [$teacher]=$this->previews();
        $teacher['student_rows'][0]['courses']=['Nederlands'];
        $teacher['student_rows'][1]['courses']=['Frans'];
        $detail=NightlyReportDetails::classLinks($this->runSync(true,$teacher));
        self::assertStringContainsString('Vakleerkrachten · gewijzigd: 1',$detail);
        self::assertStringContainsString('Gewijzigd Test (staff.1) — 1A · individuele lesrelaties: vakken gewijzigd bij 2 leerling(en)',$detail);
        self::assertStringContainsString('individuele vakken toegevoegd:', $detail);
        self::assertStringContainsString('individuele vakken verwijderd:', $detail);
        self::assertStringNotContainsString('pupil-private',$detail);
    }

    public function test_failed_teacher_snapshot_does_not_report_unapplied_changes(): void
    {
        [$teacher]=$this->previews();
        $teacher['student_rows']=array_slice($teacher['student_rows'],0,1);
        $output=$this->runSync(true,$teacher,1);
        $detail=NightlyReportDetails::classLinks($output);
        self::assertStringNotContainsString('Vakleerkrachten',$detail);
        self::assertStringContainsString('Klastitularissen toegevoegd',$detail);
        $this->assertDatabaseHas('class_staff_links',['school_id'=>2,'class_id'=>10,'user_id'=>2,'kind'=>'teacher']);
        $this->assertDatabaseHas('skore_student_teacher_links',['school_id'=>2,'class_id'=>10,'user_id'=>2,'student_id'=>11]);
    }
}
