<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** Logical diff of the actual persisted, covered class/teacher relationships.
 * IDs and student-level detail stay in memory, never in the report. */
final class ClassStaffReport
{
    private static function courses(mixed $raw): array
    {
        if ($raw===null || $raw==='') return [];
        $decoded=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) throw new \RuntimeException('Ongeldige vakkenregistratie.');
        $courses=array_values(array_unique(array_filter(array_map(fn($v)=>is_string($v)?trim($v):'',$decoded),fn($v)=>$v!=='')));
        sort($courses,SORT_STRING);
        return $courses;
    }

    public static function snapshot(int $school,string $year,string $kind,array $covered,bool $individual): array
    {
        if ($school!==SchoolContext::id()) throw new \RuntimeException('Onjuiste schoolcontext.');
        $pairs=[];
        $scope=fn($table)=>DB::table($table)->where('school_id',$school)->where('school_year',$year)->whereIn('class_id',$covered);
        foreach ($scope('class_staff_links')->where('kind',$kind)->get(['class_id','user_id','courses']) as $row) {
            $pairs[$row->class_id.':'.$row->user_id]=['linked'=>true,'courses'=>self::courses($row->courses),'students'=>[]];
        }
        if ($individual) foreach ($scope('skore_student_teacher_links')->get(['class_id','user_id','student_id','courses']) as $row) {
            $key=$row->class_id.':'.$row->user_id;
            $pairs[$key]??=['linked'=>false,'courses'=>[],'students'=>[]];
            $pairs[$key]['students'][$row->student_id]=self::courses($row->courses);
        }
        return $pairs;
    }

    public static function diff(int $school,array $before,array $after): array
    {
        if ($school!==SchoolContext::id()) throw new \RuntimeException('Onjuiste schoolcontext.');
        $keys=array_values(array_unique(array_merge(array_keys($before),array_keys($after))));
        $classIds=[];$userIds=[];
        foreach ($keys as $key) {
            [$class,$user]=array_map('intval',explode(':',$key));
            $classIds[$class]=$class;$userIds[$user]=$user;
        }
        $classes=DB::table('klassen')->where('schoolid',$school)->whereIn('id',$classIds)->pluck('klasnaam','id');
        $staff=DB::table('users')->where('schoolid',$school)->whereIn('id',$userIds)->get(['id','voornaam','name','smartschool_gebruikersnaam'])->keyBy('id');
        $counts=['added'=>0,'removed'=>0,'changed'=>0];
        $groups=['added'=>[],'removed'=>[],'changed'=>[]];
        $empty=['linked'=>false,'courses'=>[],'students'=>[]];
        foreach ($keys as $key) {
            $old=$before[$key]??$empty;$new=$after[$key]??$empty;
            $added=array_diff($new['courses'],$old['courses']);
            $removed=array_diff($old['courses'],$new['courses']);
            $studentAdded=array_diff_key($new['students'],$old['students']);
            $studentRemoved=array_diff_key($old['students'],$new['students']);
            $studentChanged=0;$studentCoursesAdded=[];$studentCoursesRemoved=[];
            foreach (array_intersect_key($new['students'],$old['students']) as $id=>$courses) {
                if ($courses===$old['students'][$id]) continue;
                $studentChanged++;
                foreach (array_diff($courses,$old['students'][$id]) as $course) $studentCoursesAdded[$course]=($studentCoursesAdded[$course]??0)+1;
                foreach (array_diff($old['students'][$id],$courses) as $course) $studentCoursesRemoved[$course]=($studentCoursesRemoved[$course]??0)+1;
            }
            $action=match(true) {
                !$old['linked'] && $new['linked']=>'added',
                $old['linked'] && !$new['linked']=>'removed',
                (bool)($added||$removed||$studentAdded||$studentRemoved||$studentChanged)=>'changed',
                default=>null,
            };
            if (!$action) continue;
            $counts[$action]++;
            if (count($groups[$action])>=75) continue;
            [$class,$user]=array_map('intval',explode(':',$key));
            $person=$staff->get($user);
            $name=$person?(trim($person->voornaam.' '.$person->name)?:$person->smartschool_gebruikersnaam):'Onbekende leerkracht';
            $label=NightlyReportDetails::label((string)$name).($person && $person->smartschool_gebruikersnaam?' ('.NightlyReportDetails::label($person->smartschool_gebruikersnaam).')':'').' — '.NightlyReportDetails::label((string)($classes->get($class)??'Onbekende klas'));
            $details=[];
            if ($action==='added' && $new['courses']) $details[]='vakken: '.NightlyReportDetails::label(implode(', ',$new['courses']));
            if ($action==='removed' && $old['courses']) $details[]='vakken: '.NightlyReportDetails::label(implode(', ',$old['courses']));
            if ($action==='changed') {
                if ($added) $details[]='vakken toegevoegd: '.NightlyReportDetails::label(implode(', ',$added));
                if ($removed) $details[]='vakken verwijderd: '.NightlyReportDetails::label(implode(', ',$removed));
            }
            if ($studentAdded||$studentRemoved||$studentChanged) {
                $parts=[];
                if ($studentAdded) $parts[]=count($studentAdded).' toegevoegd';
                if ($studentRemoved) $parts[]=count($studentRemoved).' verwijderd';
                if ($studentChanged) $parts[]='vakken gewijzigd bij '.$studentChanged.' leerling(en)';
                $details[]='individuele lesrelaties: '.implode(', ',$parts);
                foreach (['toegevoegd'=>$studentCoursesAdded,'verwijderd'=>$studentCoursesRemoved] as $verb=>$courses) {
                    if ($courses) $details[]='individuele vakken '.$verb.': '.NightlyReportDetails::label(implode(', ',array_map(fn($name,$count)=>$name.' ('.$count.')',array_keys($courses),array_values($courses))));
                }
            }
            $groups[$action][]=$label.($details?' · '.implode('; ',$details):'');
        }
        return compact('counts','groups');
    }
}
