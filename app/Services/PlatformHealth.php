<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class PlatformHealth
{
    private function item(string $label,string $state,string $status,string $detail=''): array
    {
        return compact('label','state','status','detail');
    }

    public function shared(WindowsOperationsStatus $windows): array
    {
        $items=[];
        try { $pulse=SchedulerHealth::status(); } catch (\Throwable) { $pulse=[]; }
        foreach ([['Laravel-planning','last','healthy'],['Schedulerbewaking','watch','watching']] as [$label,$last,$ok]) {
            $items[]=empty($pulse[$last]) ? $this->item($label,'warn','Geen signaal')
                : $this->item($label,$pulse[$ok]?'ok':'bad',$pulse[$ok]?'Actief':'Signaal ouder dan 5 min',$pulse[$last]);
        }
        try { $backup=$windows->backup(); } catch (\Throwable) { $backup=null; }
        foreach (['local'=>'Lokale back-up','external'=>'Azure-back-up'] as $key=>$label) {
            if (!$backup) { $items[]=$this->item($label,'warn','Geen status'); continue; }
            $age=floor($backup['age']/60).' min geleden';
            $items[]=match ($backup[$key]) {
                'ok'=>$backup['bytes']<=0 ? $this->item($label,'bad','Lege back-up',$age)
                    : ($backup['age']>7200 ? $this->item($label,'warn','Ouder dan 2 uur',$age) : $this->item($label,'ok','Geslaagd',$age)),
                'failed'=>$this->item($label,'bad','Mislukt',$age),
                default=>$this->item($label,'warn','Niet ingesteld'),
            };
        }
        foreach (['smartschool-sync'=>'Smartschool-wachtrij','bibliotheek'=>'Bibliotheekwachtrij'] as $queue=>$label) {
            try {
                $now=now()->timestamp;
                $jobs=DB::table('jobs')->where('queue',$queue)
                    ->selectRaw('count(*) as total, min(case when reserved_at is null and available_at <= ? then available_at end) as oldest, min(reserved_at) as reserved',[$now])->first();
                $failed=Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->where('queue',$queue)->where('failed_at','>=',now()->subDay())->count() : null;
                $slow=($jobs->oldest!==null && $now-$jobs->oldest>600) || ($jobs->reserved!==null && $now-$jobs->reserved>1800);
                $detail=$failed===null?'Fouthistoriek onbekend':$failed.' mislukt in 24 uur';
                if ($jobs->oldest!==null) $detail.=' · oudste wacht '.floor(($now-$jobs->oldest)/60).' min';
                $items[]=$this->item($label,($slow || $failed || $failed===null)?'warn':'neutral',
                    $jobs->total ? $jobs->total.' opdrachten'.($slow?' · vertraagd':'') : 'Leeg',$detail);
            } catch (\Throwable) { $items[]=$this->item($label,'warn','Geen status'); }
        }
        return $items;
    }

    public function daily(array $task,?object $run): array
    {
        $label=$task['label'];
        if (!$task['enabled']) return $this->item($label,'neutral','Uit');
        if (!$task['released']) return $this->item($label,'warn','Niet vrijgegeven');
        if ($task['key']==='ema_outbox') return $this->item($label,'neutral','Elke minuut','Geen aparte registratie');
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',(string)$task['time'])) return $this->item($label,'warn','Ongeldig tijdstip');
        $now=now('Europe/Brussels');
        $due=$now->copy()->setTimeFromTimeString($task['time'].':00')->addMinutes(15);
        if ($now->lt($due)) $due->subDay();
        if (!$run || !$run->started_at) return $this->item($label,'warn','Geen registratie');
        $start=Carbon::parse($run->started_at,config('app.timezone'))->timezone('Europe/Brussels');
        $detail=$start->format('d/m H:i');
        if ($run->status==='failed') return $this->item($label,'bad','Mislukt',$detail);
        if ($start->isAfter($now)) return $this->item($label,'warn','Controleer klok',$detail);
        if ($start->toDateString()<$due->toDateString()) return $this->item($label,'warn','Uitvoering ontbreekt',$detail);
        return match($run->status) {
            'completed'=>$this->item($label,'ok','Voltooid',$detail),
            'running'=>$start->lt($now->copy()->subHour()) ? $this->item($label,'warn','Langer dan 1 uur bezig',$detail) : $this->item($label,'neutral','Bezig',$detail),
            'warning'=>$this->item($label,'warn','Waarschuwing',$detail),
            default=>$this->item($label,'warn','Onbekend',$detail),
        };
    }

    public function campuses(): array
    {
        $schools=DB::table('scholen')->orderBy('schoolnaam')->get(['id','schoolnaam']);
        $settings=Schema::hasTable('school_portal_settings')
            ? DB::table('school_portal_settings')->get(['school_id','school_name','campus'])->keyBy('school_id')
            : collect();
        $runs=collect();
        if (Schema::hasTable('scheduled_task_runs')) {
            $latest=DB::table('scheduled_task_runs')->whereNotNull('school_id')
                ->selectRaw('max(id) as last_id')->groupBy('school_id','task_key');
            $runs=DB::table('scheduled_task_runs')->whereIn('id',$latest)
                ->get(['school_id','task_key','started_at','status'])->groupBy('school_id');
        }
        $result=[];
        foreach ($schools as $school) {
            $rows=[];
            $history=$runs->get($school->id,collect())->keyBy('task_key');
            try {
                $tasks=collect(SchoolTaskPlan::forSchool((int)$school->id))->sortBy(fn($t)=>$t['time']??'99:99');
                foreach ($tasks as $key=>$task) {
                    $rows[]=$this->daily($task,$history->get($key))+['time'=>$task['time']??'—'];
                }
            } catch (\Throwable) {
                $rows=[$this->item('Taakplanning','warn','Niet beschikbaar')+['time'=>'—']];
            }
            $branding=$settings->get($school->id);
            $name=SchoolPortalSettings::displayName(
                $branding?->school_name ?: $school->schoolnaam,
                $branding?->campus ?? ((int)$school->id===1 ? config('portal_tenancy.campus') : null)
            );
            $result[]=['name'=>$name,'id'=>$school->id,'rows'=>$rows];
        }
        return $result;
    }
}
