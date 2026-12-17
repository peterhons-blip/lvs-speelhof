<?php

namespace Tests\Feature;

use App\Http\Controllers\MyClassesController;
use App\Services\ClassStaffLinks;
use App\Services\SchoolContext;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MyClassesPerformanceTest extends TestCase
{
    public function test_overview_counts_only_visible_pupils_in_two_queries(): void
    {
        config(['database.default'=>'overview_test','database.connections.overview_test'=>[
            'driver'=>'sqlite','database'=>':memory:','prefix'=>'',
        ]]);
        $db=DB::connection();
        self::assertSame(':memory:',$db->getDatabaseName());
        app(SchoolContext::class)->bind(2);
        $year=ClassStaffLinks::year();
        $db->statement('create table klassen (id integer, schoolid integer, klasnaam text)');
        $db->statement('create table class_staff_links (school_id integer, school_year text, user_id integer, class_id integer, kind text, courses text)');
        $db->statement('create table leerlingen (id integer, schoolid integer, klasid integer, active integer)');
        $db->statement('create table skore_student_teacher_links (school_id integer, school_year text, user_id integer, class_id integer, student_id integer)');
        for ($i=1;$i<=20;$i++) {
            $db->insert('insert into klassen values (?,2,?)',[$i,'K'.$i]);
            $db->insert('insert into class_staff_links values (2,?,7,?,?,?)',[$year,$i,'teacher','["Taal"]']);
        }
        $db->insert('insert into class_staff_links values (2,?,7,1,?,null)',[$year,'mentor']);
        $db->insert('insert into class_staff_links values (1,?,7,2,?,null)',[$year,'mentor']);
        $db->insert('insert into leerlingen values (1,2,1,1),(2,2,1,1),(3,2,1,0),(4,1,1,1),(5,2,2,1),(6,2,2,1)');
        foreach ([[2,$year,7,2,5],[2,$year,7,2,5],[1,$year,7,2,6],[2,$year,8,2,6],[2,'old',7,2,6],[2,$year,7,3,6]] as $row) {
            $db->insert('insert into skore_student_teacher_links values (?,?,?,?,?)',$row);
        }
        $method=new \ReflectionMethod(MyClassesController::class,'classOverview');
        $controller=new MyClassesController();
        $db->flushQueryLog();
        $db->enableQueryLog();
        $classes=$method->invoke($controller,7)->keyBy('id');
        self::assertCount(2,$db->getQueryLog());
        self::assertCount(20,$classes);
        self::assertTrue($classes[1]['mentor']);
        self::assertSame(2,$classes[1]['count']);
        self::assertSame(1,$classes[2]['count']);
        self::assertSame(0,$classes[3]['count']);
        self::assertSame(3,$classes->sum('count'));
        self::assertTrue($method->invoke($controller,99)->isEmpty());
    }
}
