<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class RunScheduledTask extends Command
{
    protected $signature = 'monitor:scheduled {task : Configured scheduled task key} {--schoolid=1 : School ID} {--retry-id= : Previous run for confirmed AD recovery}';
    protected $description = 'Execute a registered nightly task and persist its real status';

    private const TASKS = [
        'ad_sync'=>['command'=>'ad:nightly-preview'],
        'nightly_report'=>['command'=>'portal:nightly-report'],
        'secretariat_reminders' => ['command'=>'leerlingen:secretariaat-herinneringen'],
        'becoming_18' => ['command' => 'leerlingen:check-18'],
        'birthdays' => ['command' => 'verjaardagen:check'],
        'student_sync' => ['command' => 'smartschool:sync-leerlingen'],
        'class_staff_sync' => ['command' => 'smartschool:sync-klaskoppelingen', 'parameters' => ['--apply' => true]],
        'staff_sync' => ['command' => 'smartschool:sync-personeel', 'parameters' => ['--apply' => true]],
        'library_reminders' => ['command' => 'bibliotheek:herinneringen'],
    ];

    public function handle(): int
    {
        $schoolId=(int)$this->option('schoolid');
        if (!\App\Services\SchoolContext::canRunSchool($schoolId)) {
            $this->error('Deze school is nog niet vrijgegeven voor geplande taken.');
            return self::FAILURE;
        }
        app(\App\Services\SchoolContext::class)->bind($schoolId);
        $key = (string) $this->argument('task');
        if (! array_key_exists($key, self::TASKS)) {
            $this->error('Onbekende geplande taak.');
            return self::FAILURE;
        }

        if (!\App\Services\SchoolTaskPlan::mayExecute($schoolId,$key)) {
            $this->error('Deze taak is niet ingeschakeld voor deze school.');
            return self::FAILURE;
        }

        $lock = \Illuminate\Support\Facades\Cache::lock("daily-task:$schoolId:$key", 3600);
        if (!$lock->get()) return self::FAILURE;
        try {
            $retry = $this->option('retry-id');
            if ($retry !== null) {
                if ($schoolId !== 1 || !app()->environment('production') || !Schema::hasTable('scheduled_task_runs')
                    || !ctype_digit((string)$retry) || (int)$retry < 1
                    || (\App\Services\AdRetry::next()[$key] ?? null) !== (int)$retry) {
                    $this->warn('Herstart niet langer beschikbaar.');
                    return self::FAILURE;
                }
            } elseif (Schema::hasTable('scheduled_task_runs')) {
                $day = now('Europe/Brussels')->startOfDay();
                if (\App\Services\SchoolAudit::table('scheduled_task_runs')->where('task_key',$key)
                    ->where('started_at','>=',$day->copy()->setTimezone(config('app.timezone')))
                    ->where('started_at','<',$day->copy()->addDay()->setTimezone(config('app.timezone')))->exists()) {
                    $this->warn('Vandaag al geregistreerd. Controleer de historiek.');
                    return self::FAILURE;
                }
            }
            return $this->executeTask($key,$schoolId);
        } finally {
            $lock->release();
        }
    }

    private function executeTask(string $key, int $schoolId): int
    {
        if (! Schema::hasTable('scheduled_task_runs')) {
            // Monitoring must never stop the underlying pupil/privacy jobs.
            // Keep scheduled commands running even when a new migration is pending.
            $this->warn('Monitoring nog niet geïnstalleerd; taak wordt zonder registratie uitgevoerd.');
            try {
                $task = self::TASKS[$key];
                $code = Artisan::call($task['command'], array_replace($task['parameters'] ?? [],['--schoolid'=>$schoolId]));
                $output = trim(Artisan::output());
                if ($output !== '') $this->line($output);
                return $code === 0 ? self::SUCCESS : self::FAILURE;
            } catch (\Throwable $e) {
                Log::error('Geplande taak mislukt zonder monitoring', [
                    'task' => $key, 'school_id'=>$schoolId, 'exception'=>get_class($e),
                ]);
                return self::FAILURE;
            }
        }

        $runId = \App\Services\SchoolAudit::insertGetId('scheduled_task_runs',[
            'task_key' => $key, 'status' => 'running', 'started_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        try {
            $task = self::TASKS[$key];
            $code = Artisan::call($task['command'], array_replace($task['parameters'] ?? [],['--schoolid'=>$schoolId]));
            $output = trim(Artisan::output());
            if ($output !== '') $this->line($output);

            $summary = $this->summary($key, $output);
            $warning = $this->hasWarning($key, $output);
            $status = $code === 0 ? ($warning ? 'warning' : 'completed') : 'failed';
            if ($key==='student_sync' && $status==='warning') \App\Support\StudentSyncSafety::bindMoves($schoolId,(int)$runId,$output);

            \App\Services\SchoolAudit::table('scheduled_task_runs')->where('id', $runId)->update([
                'status' => $status,
                'summary' => $summary,
                'finished_at' => now(), 'updated_at' => now(),
            ]);
            $this->mailSync($schoolId,$key,$runId);
            return $code === 0 ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable $e) {
            \App\Services\SchoolAudit::table('scheduled_task_runs')->where('id', $runId)->update([
                'status' => 'failed', 'summary' => 'Technische fout; raadpleeg het Laravel-log.',
                'finished_at' => now(), 'updated_at' => now(),
            ]);
            Log::error('Nachtelijke taak mislukt', ['task' => $key, 'school_id'=>$schoolId, 'exception'=>get_class($e)]);
            $this->mailSync($schoolId,$key,$runId);
            $this->error('Nachtelijke taak mislukt. Raadpleeg het Laravel-log.');
            return self::FAILURE;
        }
    }

    private function mailSync(int $school,string $key,int $runId): void
    {
        if (!in_array($key,\App\Services\NightlyReport::SYNCS,true)) return;
        try {\App\Services\NightlyReport::send($school,$runId);}
        catch (\Throwable $e) {Log::warning('Synchronisatierapport niet verzonden',['task'=>$key,'school_id'=>$school,'run_id'=>$runId]);}
    }

    private function hasWarning(string $key, string $output): bool
    {
        if ($key === 'ad_sync') {
            if (preg_match('/WAARSCHUWING:|AD_STOP=|\b(?:mislukt|overgeslagen|aandacht)=[1-9]\d*/i', $output)) {
                return true;
            }
            // Ignore only a zero-valued failure counter, retaining separate diagnostic lines.
            $output = preg_replace('/\bmislukt=0(?=\s|$)/i', '', $output);
        }
        if ($key === 'student_sync') {
            return \App\Support\StudentSyncSafety::hasWarning($output);
        }
        if ($key==='becoming_18' && preg_match('/^AGE18_REPORT=\d+ [a-z_]+ (?:unconfirmed|skipped)\r?$/m',$output)) return true;
        if ($key==='becoming_18' && preg_match('/Controle co-accounts vereist|Handmatige opvolging vereist|niet bevestigd|SS-overzicht crash|Ongeldig overzichtsmailadres|Geen Smartschool gebruikersnaam/i',$output)) return true;
        if ($key === 'library_reminders' && preg_match('/Klaar:\s*(\d+)\s+van\s+(\d+)\s+herinneringen/', $output, $m)) {
            return (int) $m[1] < (int) $m[2];
        }
        return preg_match('/(?:^|\n).*?(?:FOUT|mislukt|CO-ACCOUNTS NIET UITGESCHAKELD|mist geldig|E-mail uitgeschakeld: configureer|Schoolkalender ontbreekt|uitleentabellen ontbreken)/mi', $output) === 1;
    }

    private function accountChangeDetails(string $output): string
    {
        return \App\Services\NightlyReportDetails::sync($output);
    }

    private function adChangeDetails(string $output): string
    {
        try {
            $detail=\App\Services\NightlyReportDetails::ad($output,\App\Services\SchoolContext::id());
            return $detail!==''?"\n".$detail:'';
        } catch (\Throwable) {
            // Diagnostics must not change the execution status of an AD operation.
            Log::warning('AD-rapportdetails niet beschikbaar',['school_id'=>\App\Services\SchoolContext::id()]);
            return "\nNaamdetails niet beschikbaar; raadpleeg de AD-historiek.";
        }
    }

    private function celebrationDetails(string $key,string $output): string
    {
        try {
            $detail=\App\Services\NightlyReportDetails::celebrations($key,$output,\App\Services\SchoolContext::id());
            return $detail!==''?"\n".$detail:'';
        } catch (\Throwable) {
            Log::warning('Naamdetails verjaardagsrapport niet beschikbaar',['school_id'=>\App\Services\SchoolContext::id()]);
            return "\nNaamdetails niet beschikbaar; raadpleeg de historiek.";
        }
    }

    private function summary(string $key, string $output): string
    {
        $stop = '';
        if ($key==='ad_sync' && preg_match('/AD_STOP=([a-z]+)/',$output,$reason)) {
            $stop = match ($reason[1]) {
                'config'=>'Controleer het AD-serviceaccount en de vereiste tabellen en velden.',
                'sync'=>'Vandaag ontbreekt een afgeronde leerlingensync met status Gelukt.',
                'incomplete'=>'Leerlingensync onvolledig of lege klassen nog niet gecontroleerd.',
                'reserved'=>'Er was vandaag al een schrijfpoging.',
                'limit'=>'Klasstructuur geblokkeerd of actielimiet overschreden.',
                'structure'=>'Wijziging van de AD-klasstructuur mislukt.',
                'changed'=>'De instellingen zijn tijdens de uitvoering gewijzigd.',
                default=>'Technische fout tijdens de AD-controle.',
            };
            $stop .= ' ';
        }
        $departureSummary='';
        $transferSummary='';
        if ($key==='ad_sync' && preg_match('/AD_TRANSFERS overgezet=(\d+)/',$output,$t)) $transferSummary=" Campusovergangen: {$t[1]} uitgevoerd.";
        if ($key==='ad_sync' && preg_match('/AD_DEPARTURES wachtend=(\d+) geblokkeerd=(\d+)/',$output,$d)) $departureSummary=" Uitgeschreven: {$d[1]} in opvolging, {$d[2]} geblokkeerd en gearchiveerd.";
        if ($key==='ad_sync' && preg_match('/AD_RETURNS geregistreerd=(\d+) heractiveerd=(\d+)/',$output,$r)) $departureSummary=($departureSummary??'')." Nieuwe uitstroomregistraties: {$r[1]}. Heractiveerd: {$r[2]}.";
        if ($key==='ad_sync' && str_contains($output,'AD_RESTRICTED_MOVES=1')) $stop.='Beperkte verwerking: alleen veilige klascorrecties; overige acties uitgesteld. ';
        if ($key==='ad_sync' && preg_match('/AD_APPLY aangemaakt=(\d+) klas=(\d+) opties=(\d+) structuur=(\d+) mislukt=(\d+) overgeslagen=(\d+)/',$output,$m)) return $stop."AD: {$m[1]} accounts aangemaakt, {$m[2]} klascorrecties, {$m[3]} wachtwoordopties, {$m[4]} structuuronderdelen, {$m[5]} fouten of veiligheidsstops, {$m[6]} overgeslagen. Controleer historiek bij problemen.".$departureSummary.$transferSummary.$this->adChangeDetails($output);
        if ($key==='ad_sync' && preg_match('/AD_PREVIEW leerlingen=(\d+) aandacht=(\d+) accounts=(\d+) wijzigingen=0/',$output,$m)) return "Testsynchronisatie: {$m[1]} leerlingen, {$m[2]} aandachtspunten, {$m[3]} AD-accounts in bereik. Geen AD-wijzigingen.".$departureSummary;
        if ($key==='ad_sync') return 'AD-testsynchronisatie niet bevestigd.';
        if ($key==='nightly_report') return str_contains($output,'Dagrapport verzonden.')?'Dagrapport verzonden.':'Dagrapport niet bevestigd.';
        // Never expose unfiltered Smartschool log lines containing pupil names or usernames.
        if ($key === 'student_sync') {
            if (preg_match('/Klaar\.\s*Processed=(\d+),\s*created=(\d+),\s*updated=(\d+),\s*classes_created=(\d+),\s*deactivated=(\d+),(?:\s*reactivated=\d+,\s*pending_missing=\d+,)?\s*scancodes_updated=(\d+),\s*scancodes_missing=(\d+),\s*scancodes_conflicts=(\d+),(?:\s*stamnummers_received=\d+,\s*informatnummers_received=\d+,\s*identifier_conflicts=\d+,)?\s*failed_classes=(\d+),\s*empty_classes=(\d+)/', $output, $m)) {
                preg_match('/\\bidentifier_conflicts=(\\d+)/',$output,$identifiers);
                $identityCount=(int)($identifiers[1]??0);
                preg_match('/\bpending_missing=(\d+)/',$output,$pending);
                $pendingCount=(int)($pending[1]??0);
                $summary="Verwerkt: {$m[1]}; nieuw: {$m[2]}; bijgewerkt: {$m[3]}; nieuwe klassen: {$m[4]}; gedeactiveerd: {$m[5]}; uitgestelde uitschrijvingen: {$pendingCount}; QR-codes bijgewerkt: {$m[6]}; ontbrekende QR-codes: {$m[7]}; QR-codeconflicten: {$m[8]}; identificatieconflicten: {$identityCount}; mislukte klassen: {$m[9]}; lege klassen: {$m[10]}.".($m[10]>0 && preg_match('/^EMPTY_VERIFIED='.$m[10].'\s*$/m',$output) ? ' Lege klassen gecontroleerd.' : (str_contains($output,'EMPTY_UNVERIFIED') ? ' Lege klas met actieve leerlingen of ontbrekende koppeling. Deactivering geblokkeerd.' : ''));
                $accounts=$this->accountChangeDetails($output);
                $letterSummary='';
                if (preg_match('/^Aanmeldbrieven: (\d+) automatisch verzonden, (\d+) in wachtlijst, (\d+) pogingen ter controle\.$/m',$output,$letters))
                    $letterSummary="\nAanmeldbrieven: {$letters[1]} verzonden, {$letters[2]} in wachtlijst, {$letters[3]} ter controle.";
                $renameSummary='';
                if (preg_match('/\\brenamed=([1-9]\\d*)/',$output,$renames))
                    $renameSummary="\nGebruikersnamen automatisch hersteld: {$renames[1]}.";
                return $summary.$renameSummary.$letterSummary.($accounts?"\n".$accounts:'');
            }
            return 'Leerlingensync uitgevoerd; resultaat controleren in serverlog.';
        }
        if ($key === 'class_staff_sync') {
            $summary=[];
            if(preg_match_all('/^(Leerkrachten|Klastitularissen): (\d+) koppelingen opgeslagen\./m',$output,$matches,PREG_SET_ORDER)) foreach($matches as $m) $summary[]=$m[1].': '.$m[2].' koppelingen';
            $details=\App\Services\NightlyReportDetails::classLinks($output);
            return $summary ? implode('; ',$summary).'. Controleer het log bij waarschuwingen.'.($details!==''?"\n".$details:'') : 'Geen bevestigde koppelingen opgeslagen; controleer het serverlog.';
        }
        if ($key === 'staff_sync') {
            if (preg_match('/Nieuw:\s*(\d+).*?Bijwerken:\s*(\d+).*?Uitschakelen:\s*(\d+)/u', $output, $m)) {
                $summary="Synchronisatie: {$m[1]} nieuw, {$m[2]} bij te werken, {$m[3]} inactief te markeren.";
                $accounts=$this->accountChangeDetails($output);
                return $summary.($accounts?"\n".$accounts:'');
            }
            return 'Personeelssync uitgevoerd; controleer de beveiligde serverlog.';
        }
        if ($key === 'library_reminders') {
            if (str_contains($output, 'Smartschool-herinneringen staan uit')) return 'Geen berichten verzonden: herinneringen staan uit.';
            if (preg_match('/Klaar:\s*(\d+)\s+van\s+(\d+)\s+herinneringen verzonden/', $output, $m)) {
                return "{$m[1]} van {$m[2]} geplande herinneringen verzonden.";
            }
            return 'Herinneringen gecontroleerd; zie serverlog voor details.';
        }
        if ($key === 'birthdays') {
            $pupils = preg_match_all('/^Leerling: verstuurd naar /m', $output);
            $staff = preg_match_all('/^User: verstuurd naar /m', $output);
            if (str_contains($output,'Verjaardagsberichten zijn uitgeschakeld in het beheer.')) return 'Verjaardagsberichten staan uit.';
            return "{$pupils} leerling- en {$staff} personeelsverjaardagsberichten gemeld als verzonden.".$this->celebrationDetails($key,$output);
        }
        if ($key === 'secretariat_reminders') {
            if (preg_match('/Klaar:\s*(\d+) van (\d+) secretariaatsherinneringen/', $output,$m)) return "{$m[1]} van {$m[2]} secretariaatsherinneringen verzonden.";
            if (str_contains($output,'Geen secretariaatsherinneringen:')) return trim($output);
            if (str_contains($output,'Secretariaatsherinneringen staan uit.')) return 'Secretariaatsherinneringen staan uit.';
            return 'Secretariaatsherinneringen gecontroleerd; zie serverlog.';
        }
        if ($key === 'becoming_18') {
            if ($this->hasWarning($key,$output)) return 'Niet alle privacyacties of berichten zijn bevestigd. Controleer de actiehistoriek van de 18-jarigen.'.$this->celebrationDetails($key,$output);
            return '18-jarigen en waarschuwingen gecontroleerd; details in beveiligd serverlog.'.$this->celebrationDetails($key,$output);
        }
        return 'Taak uitgevoerd.';
    }
}
