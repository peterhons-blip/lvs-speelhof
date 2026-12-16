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
        $rows=$query->orderBy('started_at')->orderBy('id')->get()->keyBy('task_key');
        if ($runId!==null && $rows->isEmpty()) return false;
        $now=now('Europe/Brussels');
        $items=[];
        $counts=['ok'=>0,'attention'=>0,'waiting'=>0];
        $plan=SchoolTaskPlan::forSchool($school);
        uasort($plan,fn($a,$b)=>strcmp((string)$a['time'],(string)$b['time']));
        foreach ($plan as $taskKey=>$task) {
            $row=$rows->get($taskKey);
            if (!$task['time'] || $taskKey==='nightly_report' || (!$row && ($runId!==null || !$task['enabled']))) continue;
            $start=$row ? \Illuminate\Support\Carbon::parse($row->started_at,config('app.timezone'))->timezone('Europe/Brussels') : null;
            $end=$row?->finished_at ? \Illuminate\Support\Carbon::parse($row->finished_at,config('app.timezone'))->timezone('Europe/Brussels') : null;
            $status=$row?->status ?? ($now->lt($day->copy()->setTimeFromTimeString($task['time'])->addMinutes(5))?'planned':'missing');
            [$label,$group]=match($status) {
                'completed'=>['Gelukt','ok'], 'failed'=>['Mislukt','attention'],
                'warning'=>['Aandacht nodig','attention'], 'running'=>['Gestart','waiting'],
                'planned'=>['Nog gepland','waiting'], default=>['Geen registratie','attention'],
            };
            $counts[$group]++;
            $detail='';
            if ($row) {
                $summary=(string)$row->summary;
                // Never include raw command logs, names or calendar notes.
                if (in_array($taskKey,self::SYNCS,true)) $detail=$summary;
                elseif ($taskKey==='birthdays' && preg_match('/^(\d+) leerling- en (\d+) personeelsverjaardagsberichten/',$summary,$m)) $detail="Verzonden volgens de taak: {$m[1]} leerlingen, {$m[2]} personeelsleden.";
                elseif (preg_match('/^(\d+) van (\d+) (?:geplande |secretariaats)herinneringen verzonden/',$summary,$m)) $detail="{$m[1]} van {$m[2]} herinneringen verzonden.";
                elseif ($taskKey==='becoming_18' && $status==='completed') $detail='Controle van 18-jarigen en co-accounts afgerond.';
                elseif ($group==='attention') $detail='Bekijk de taakdetails in het portaal.';
            } elseif ($status==='missing') $detail='Controleer de scheduler en de uitvoeringshistoriek.';
            $timing='Gepland '.$task['time'];
            if ($start) $timing.=' · Start '.$start->format('H:i:s');
            if ($end && $start) $timing.=' · Einde '.$end->format('H:i:s').' · '.max(0,$end->timestamp-$start->timestamp).' s';
            $items[]=['title'=>$task['label']]+compact('label','group','detail','timing');
        }
        $title=$runId===null?'Dagelijks taakrapport':($items[0]['title']??'Synchronisatierapport');
        $stamp=$now->format('d/m/Y · H:i');
        $url=route('beheer.scheduled-tasks.index',['date'=>$day->toDateString()]);
        $html=view('emails.nightly-report',compact('title','items','counts','stamp','url'))->render();
        $lines=[$title.' · '.$stamp];
        foreach ($items as $item) $lines[]=implode("\n",[$item['title'].' – '.$item['label'],$item['timing'],$item['detail']]);
        $lines[]=$url;
        $subject='LVS · '.$title.' · '.($counts['attention']?'Controle nodig':($runId===null?$counts['ok'].' gelukt':$items[0]['label'])).' · '.$day->format('d/m/Y');
        $key='nightly-report:'.$school.':'.($runId??$day->format('Y-m-d'));
        $lock=Cache::lock($key.':lock',120);
        if (!$lock->get()) return false;
        try {
            if (Cache::has($key)) return true;
            \App\Services\SchoolConnections::mailer()->html($html,function($message) use ($recipients,$subject,$lines) {
                $message->bcc($recipients)->subject($subject);
                $message->getSymfonyMessage()->text(implode("\n\n",$lines));
            });
            Cache::put($key,true,now()->addDays(2));
            return true;
        } finally {$lock->release();}
    }
}
