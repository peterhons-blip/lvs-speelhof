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
        'ad_sync'=>['label'=>'Active Directory','time'=>'06:00'],
        'nightly_report'=>['label'=>'Dagelijks taakrapport','time'=>'08:30'],
        'ema_outbox'=>['label'=>'EMA Smartschool-wachtrij','time'=>null],
    ];

    /** Read planned settings; a configured task does not imply permission to execute. */
    public static function forSchool(int $school): array
    {
        if ($school<1) throw new \LogicException('Invalid school ID.');
        $rows=Schema::hasTable('school_task_settings')?DB::table('school_task_settings')->where('school_id',$school)->get()->keyBy('task_key'):collect();
        $result=[];
        $release=SchoolRelease::policy($school);
         $jobs=($school===1 && !$release)?SchoolContext::canRunSchool(1):($release && $release->mode==='active' && $release->jobs_enabled);
        foreach (self::TASKS as $key=>$task) {
            $row=$rows->get($key);
            $result[$key]=$task+['key'=>$key];
            $result[$key]['time']=$row?->run_at??$task['time'];
            $result[$key]['enabled']=$row?(bool)$row->enabled:$school===1;
            $result[$key]['released']=$jobs && (($school===1 && !$release) || match($key) {
                'ad_sync'=>(bool)$release->sync_enabled,
                'student_sync','staff_sync','class_staff_sync'=>(bool)$release->sync_enabled,
                default=>(bool)$release->messages_enabled,
            });
        }
        $night=NightlyReport::settings($school);
        $result['ad_sync']['enabled']=app()->environment('production') && (bool)$night['ad_enabled'];
        $result['ad_sync']['time']=$night['ad_time'];
        $result['nightly_report']['enabled']=app()->environment('production') && (bool)$night['mail_enabled'];
        $result['nightly_report']['time']=$night['mail_time'];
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
        $task=self::forSchool($school)[$key];
        return $task['enabled'] && $task['released'];
    }
}
