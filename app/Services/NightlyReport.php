<?php
namespace App\Services;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Cache;

final class NightlyReport
{
    public const SYNCS=['student_sync','staff_sync','class_staff_sync','ad_sync'];
    public static function settings(int $school): array
    {
        $defaults=['ad_enabled'=>false,'ad_transfer'=>false,'ad_reactivate'=>false,'ad_departure_disable'=>false,'ad_departure_days'=>7,'ad_apply'=>false,'ad_limit'=>25,'ad_create'=>false,'ad_move'=>false,'ad_password_options'=>false,'ad_structure'=>false,'ad_time'=>'06:00','mail_enabled'=>false,'mail_time'=>'08:30','recipients'=>'','mail_each_sync'=>false];
        if (!Schema::hasTable('nightly_report_settings')) return $defaults;
        $row=DB::table('nightly_report_settings')->where('school_id',$school)->first();
        return array_replace($defaults,(array)$row);
    }
    public static function send(int $school,?int $runId=null): bool
    {
        if ($school!==1 || !SchoolContext::canRunSchool($school) || !app()->environment('production')) return false;
        $settings=self::settings($school);
        if (!$settings['mail_enabled'] || ($runId!==null && !$settings['mail_each_sync'])) return false;
        $recipients=array_values(array_unique(array_filter(array_map('trim',explode(',',(string)$settings['recipients'])),fn($v)=>filter_var($v,FILTER_VALIDATE_EMAIL))));
        if (!$recipients || !Schema::hasTable('scheduled_task_runs')) return false;
        $day=now('Europe/Brussels')->startOfDay();
        $query=SchoolAudit::table('scheduled_task_runs');
        if ($runId!==null) $query->where('id',$runId)->whereIn('task_key',self::SYNCS);
        else $query->where('started_at','>=',$day->copy()->setTimezone(config('app.timezone')))->where('task_key','<>','nightly_report');
        $rows=$query->orderBy('id')->get();
        $lines=['LVS — '.($runId===null?'Dagelijks taakrapport':'Synchronisatierapport').' · '.$day->format('d/m/Y'),''];
        foreach ($rows as $row) {
            $lines[]=(SchoolTaskPlan::TASKS[$row->task_key]['label']??$row->task_key).' — '.$row->status;
            // Only pre-existing privacy-safe summaries for known sync tasks, plus strict AD counts.
            if (in_array($row->task_key,self::SYNCS,true)) $lines[]=(string)$row->summary;
            $lines[]='';
        }
        if ($runId===null) foreach (SchoolTaskPlan::forSchool($school) as $key=>$task) {
            if ($task['enabled'] && $task['time'] && $key!=='nightly_report' && !$rows->contains('task_key',$key)) $lines[]=$task['label'].' — Geen uitvoering geregistreerd vandaag.';
        }
        $lines[]='Details en technische logs: Beheer > Geplande taken.';
        $key='nightly-report:'.$school.':'.($runId??$day->format('Y-m-d'));
        $lock=Cache::lock($key.':lock',120);
        if (!$lock->get()) return false;
        try {
            if (Cache::has($key)) return true;
            Mail::raw(implode("\n",$lines),function($m) use ($recipients,$runId,$day){$m->bcc($recipients)->subject('LVS – '.($runId===null?'Dagelijks taakrapport':'Synchronisatierapport').' '.$day->format('d/m/Y'));});
            Cache::put($key,true,now()->addDays(2));
            return true;
        } finally {$lock->release();}
    }
}
