<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SchoolTaskPlan
{
    public const TASKS=[
        'becoming_18'=>['label'=>'18-jarigen en privacy','time'=>'01:00'],
        'birthdays'=>['label'=>'Verjaardagen','time'=>'02:00'],
        'student_sync'=>['label'=>'Leerlingensynchronisatie','time'=>'03:00'],
        'staff_sync'=>['label'=>'Personeelssynchronisatie','time'=>'04:00'],
        'class_staff_sync'=>['label'=>'Klas- en vakleerkrachtkoppelingen','time'=>'05:00'],
        'library_reminders'=>['label'=>'Bibliotheekherinneringen','time'=>'08:00'],
        'secretariat_reminders'=>['label'=>'Secretariaatsherinneringen','time'=>'08:15'],
        'ad_sync'=>['label'=>'Active Directory (testsynchronisatie)','time'=>'06:00'],
        'nightly_report'=>['label'=>'Dagelijks taakrapport','time'=>'08:30'],
        'ema_outbox'=>['label'=>'EMA Smartschool-wachtrij','time'=>null],
    ];

    /** Read planned settings; a configured task does not imply permission to execute. */
    public static function forSchool(int $school): array
    {
        if ($school<1) throw new \LogicException('Invalid school ID.');
        $rows=$school!==1 && Schema::hasTable('school_task_settings')?DB::table('school_task_settings')->where('school_id',$school)->get()->keyBy('task_key'):collect();
        $result=[];
        foreach (self::TASKS as $key=>$task) {
            $row=$rows->get($key);
            $result[$key]=$task+['key'=>$key];
            $result[$key]['time']=$school===1?$task['time']:($row?->run_at??$task['time']);
            $result[$key]['enabled']=$school===1 || (bool)($row?->enabled??false);
            $result[$key]['released']=SchoolContext::canRunSchool($school);
        }
        $night=NightlyReport::settings($school);
        foreach (['ad_sync'=>['ad_enabled','ad_time'],'nightly_report'=>['mail_enabled','mail_time']] as $key=>[$enabled,$time]) {
            $result[$key]['enabled']=$school===1 && app()->environment('production') && (bool)$night[$enabled];
            $result[$key]['time']=$night[$time];
        }
        return $result;
    }

    /** Return only enabled and released tasks with valid, fixed-format times. */
    public static function schedules(): array
    {
        $scheduled=[];
        foreach (SchoolContext::releasedSchools() as $school) {
            foreach (self::forSchool($school) as $key=>$task) {
                if (!$task['enabled'] || !$task['released']) continue;
                if ($key!=='ema_outbox' && !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/D',(string)$task['time'])) continue;
                $scheduled[]=['school_id'=>$school,'task_key'=>$key,'time'=>$task['time']];
            }
        }
        return $scheduled;
    }

    public static function mayExecute(int $school,string $key): bool
    {
        if (!isset(self::TASKS[$key]) || !SchoolContext::canRunSchool($school)) return false;
        return self::forSchool($school)[$key]['enabled'];
    }
}
