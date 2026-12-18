<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RunSmartschoolStaffSync implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 1800;

    public int $schoolId=1;
    public bool $pendingPreview=false;

    public function __construct(public int $runId,int $schoolId=1,bool $pendingPreview=false)
    {
        $this->schoolId=$schoolId;
        $this->pendingPreview=$pendingPreview;
        $this->onConnection('smartschool_sync');
        $this->onQueue('smartschool-sync');
    }

    public function handle(): void
    {
        if (!\App\Services\SchoolRelease::permits($this->schoolId,'sync')) throw new \RuntimeException('School niet vrijgegeven voor synchronisatie.');
        app(\App\Services\SchoolContext::class)->bind($this->schoolId);
        $run = DB::table('smartschool_staff_sync_runs')->where('school_id',$this->schoolId)->where('id', $this->runId)->first();
        if (! $run || $run->status !== 'waiting') return;

        $claimed = DB::table('smartschool_staff_sync_runs')
            ->where('school_id',$this->schoolId)->where('id', $this->runId)->where('status', 'waiting')
            ->update(['status' => 'running', 'started_at' => now(), 'updated_at' => now()]);
        if (! $claimed) return;

        try {
            $args = ['--schoolid' => (int) $run->school_id];
            if ($this->pendingPreview) $args['--pending']=true;
            elseif ($run->apply_changes) $args['--apply'] = true;
            $code = Artisan::call('smartschool:sync-personeel', $args);
            $output = trim(Artisan::output());
            $lines = preg_split('/\R/', $output) ?: [];
            $counts = collect($lines)->first(fn ($line) => str_contains($line, 'Nieuw:'));
            $sources=collect($lines)->filter(fn($line)=>str_starts_with($line,'Brongroep: '))->implode("\n");
            $failure=collect($lines)->reverse()->first(fn($line)=>preg_match('/^(Smartschool-groep kon niet worden opgehaald:|Onverwacht |Leerlingenaccount |Ongeldig accountrecord |Een personeelsaccount |Er loopt al |Geen voorgestelde |Dubbele lokale |De laatste actieve |Groep leerkracht |School niet vrijgegeven |De Smartschool-configuratie )/u',trim($line)));
            $summary = $code!==0 ? ($failure ?: 'Synchronisatie niet geslaagd; controleer Laravel-log.') : ($counts ?: 'Preview uitgevoerd.');
            DB::table('smartschool_staff_sync_runs')->where('school_id',$this->schoolId)->where('id', $this->runId)->where('status','running')->update([
                'status' => $code === 0 ? 'completed' : 'failed',
                'summary' => mb_substr(($sources?$sources."\n":'').$summary, 0, 4000),
                'finished_at' => now(), 'updated_at' => now(),
            ]);
            if ($code !== 0) Log::warning('Smartschool personeelssync niet geslaagd', [
                'run_id' => $this->runId, 'code' => $code, 'school_id'=>$this->schoolId,
            ]);
        } catch (\Throwable $exception) {
            $this->failed($exception);
            throw $exception;
        }
    }

    public function failed(?\Throwable $exception): void
    {
        $changed=DB::table('smartschool_staff_sync_runs')->where('school_id',$this->schoolId)->where('id', $this->runId)
            ->whereIn('status',['waiting','running'])->update([
            'status' => 'failed',
            'summary' => 'Technische fout. Controleer het Laravel-log.',
            'finished_at' => now(), 'updated_at' => now(),
        ]);
        if (!$changed) return;
        Log::error('Smartschool personeelssync mislukt', [
            'run_id' => $this->runId, 'school_id'=>$this->schoolId, 'exception'=>$exception ? get_class($exception) : null,
        ]);
    }
}
