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
    public static function schoolName(int $school): string
    {
        $row=Schema::hasTable('school_portal_settings')?DB::table('school_portal_settings')->where('school_id',$school)->first(['school_name','campus']):null;
        $name=$row?->school_name??($school===1?config('portal_tenancy.school_name'):DB::table('scholen')->where('id',$school)->value('schoolnaam'));
        return SchoolPortalSettings::displayName($name?:'School '.$school,$row?->campus??($school===1?config('portal_tenancy.campus'):null));
    }

    /** Normalize saved recipient lists, without accepting invalid or excessive addresses. */
    public static function recipients(?string $value): array
    {
        $addresses=array_values(array_unique(array_filter(array_map('trim',preg_split('/[,;\r\n]+/',(string)$value)))));
        if (count($addresses)>10 || array_filter($addresses,fn($address)=>!filter_var($address,FILTER_VALIDATE_EMAIL))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['recipients'=>'Geef maximaal tien geldige e-mailadressen op.']);
        }
        return $addresses;
    }

    private static function formatSyncDetail(string $task,string $summary): string
    {
        $sections=preg_split('/\r\n|\r|\n/',trim($summary));
        $headline=array_shift($sections)??'';
        $details=[];
        if ($task==='student_sync') {
            $sentences=preg_split('/(?<=\.)\s+/u',$headline);
            $metrics=array_shift($sentences)??$headline;
            foreach (explode(';',$metrics) as $metric) $details[]=ucfirst(trim(rtrim($metric,'.')));
            foreach ($sentences as $sentence) if (trim($sentence)!=='') $details[]=trim($sentence);
        } elseif ($task==='staff_sync' && preg_match('/^Synchronisatie: (\d+) nieuw, (\d+) bij te werken, (\d+) inactief te markeren\.$/u',$headline,$m)) {
            $details=["Nieuw: {$m[1]}","Bijgewerkt: {$m[2]}","Inactief te markeren: {$m[3]}"];
        } elseif ($task==='ad_sync' && preg_match('/^AD: (\d+) accounts aangemaakt, (\d+) klascorrecties, (\d+) wachtwoordopties, (\d+) structuuronderdelen, (\d+) fouten of veiligheidsstops, (\d+) overgeslagen\.(.*)$/u',$headline,$m)) {
            $details=[
                "Accounts aangemaakt: {$m[1]}",
                "Klasgroepcorrecties: {$m[2]}",
                "Wachtwoordopties: {$m[3]}",
                "Structuuronderdelen: {$m[4]}",
                "Fouten of veiligheidsstops: {$m[5]}",
                "Overgeslagen: {$m[6]}",
            ];
            $suffix=trim($m[7]);
            if ($suffix!=='') foreach (preg_split('/(?<=\.)\s+/u',$suffix) as $sentence) if (trim($sentence)!=='') $details[]=trim($sentence);
        } elseif ($task==='ad_sync' && preg_match('/^Testsynchronisatie: (\d+) leerlingen, (\d+) aandachtspunten, (\d+) AD-accounts in bereik\. (.*)$/u',$headline,$m)) {
            $details=["Leerlingen: {$m[1]}","Aandachtspunten: {$m[2]}","AD-accounts in bereik: {$m[3]}",trim($m[4])];
        } elseif ($task==='class_staff_sync') {
            $details=preg_split('/;\s*/',$headline);
        } else {
            $details=[$headline];
        }
        foreach ($sections as $section) if (trim($section)!=='') $details[]=$section;
        return implode("\n",array_values(array_filter(array_map('trim',$details),fn($line)=>$line!=='')));
    }

    public static function send(int $school,?int $runId=null): bool
    {
        if (SchoolContext::id()!==$school || !SchoolContext::canRunSchool($school)
            || !SchoolRelease::permits($school,'jobs') || !SchoolRelease::permits($school,'messages')
            || !app()->environment('production')) return false;
        $settings=self::settings($school);
        if (!$settings['mail_enabled'] || ($runId!==null && !$settings['mail_each_sync'])) return false;
        $recipients=self::recipients($settings['recipients']);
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
            if (!$task['time'] || $taskKey==='nightly_report' || (!$row && ($runId!==null || !$task['enabled'] || !$task['released']))) continue;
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
                if (in_array($taskKey,self::SYNCS,true)) $detail=self::formatSyncDetail($taskKey,$summary);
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
        $schoolName=self::schoolName($school);
        $url=CentralSchoolSession::enabled() && ($directorySchool=CentralSchoolSession::school($school))
            ?route('central.school.login',$directorySchool->slug)
            :route('beheer.scheduled-tasks.index',['date'=>$day->toDateString()]);
        $html=view('emails.nightly-report',compact('title','items','counts','stamp','url','schoolName'))->render();
        $lines=[$schoolName,$title.' · '.$stamp];
        foreach ($items as $item) $lines[]=implode("\n",[$item['title'].' – '.$item['label'],$item['timing'],$item['detail']]);
        $lines[]=$url;
        $subject=$schoolName.' · '.$title.' · '.($counts['attention']?'Controle nodig':($runId===null?$counts['ok'].' gelukt':$items[0]['label'])).' · '.$day->format('d/m/Y');
        $key='nightly-report:'.$school.':'.($runId??$day->format('Y-m-d'));
        $lock=Cache::lock($key.':lock',120);
        if (!$lock->get()) return false;
        try {
            if (Cache::has($key)) return true;
            $sent=\App\Services\SchoolConnections::mailer()->html($html,function($message) use ($recipients,$subject,$lines) {
                $message->bcc($recipients)->subject($subject);
                $message->getSymfonyMessage()->text(implode("\n\n",$lines));
            });
            if (!$sent) return false;
            Cache::put($key,true,now()->addDays(2));
            return true;
        } finally {$lock->release();}
    }
}
