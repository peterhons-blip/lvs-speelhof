<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;
use App\Services\{SchoolContext,SchoolTaskPlan,AdStudentPreview,AdManualStudent,AdClassStructure,AdNightlyCandidates,NightlyReport,SchoolAudit,AdDeparture};
final class AdNightlyPreview extends Command {
    protected $signature='ad:nightly-preview {--schoolid=1}';
    protected $description='Nightly AD comparison and explicitly enabled bounded reconciliation';
    public static function completeImport(string $summary): bool
    {
        $summary=explode("\n",$summary,2)[0];
        return preg_match('/^Verwerkt: [1-9]\\d*;[^\\r\\n]*; (?:conflicten: 0|QR-codeconflicten: 0; identificatieconflicten: 0); mislukte klassen: 0; lege klassen: (?:0\\.|[1-9]\\d*\\. Lege klassen gecontroleerd\\.)$/Du', $summary) === 1;
    }

    /** Restricted runs can never create, transfer, reset or archive an account. */
    public static function restrictedMoveAllowed(int $school,int $id,?string $operation,array $safeMoves,string $domain): bool
    {
        if ($operation!=='move' || !in_array($id,$safeMoves,true)) return false;
        $link=DB::table('ad_student_links')->where('school_id',$school)->where('student_id',$id)->first();
        return $link && strcasecmp((string)$link->domain,$domain)===0
            && DB::table('ad_student_links')->where('domain',$link->domain)->where('object_guid',$link->object_guid)->count()===1;
    }

    public function handle(): int {
        $school=(int)$this->option('schoolid');
        if (!app()->environment('production') || !SchoolTaskPlan::mayExecute($school,'ad_sync') || !Schema::hasTable('ad_student_links') || !Schema::hasTable('ad_identity_exclusions')) return self::FAILURE;
        app(SchoolContext::class)->bind($school);
        $settings=NightlyReport::settings($school);
        $lock=Cache::lock(\App\Services\AdSchoolScope::lockKey(),1800);
        if (!$lock->get()) {$this->error('AD-controle mislukt: andere actie actief.');return self::FAILURE;}
        $disabled=0;$registered=0;$reactivated=0;$departurePending=0;$created=0;$moved=0;$transferred=0;$passwords=0;$structures=0;$failed=0;$skipped=0;
        $deadline=microtime(true)+1200;
        $restricted=false;$safeMoves=[];$studentLock=null;
        try {
            $row=DB::table('ad_sync_settings')->where('school_id',$school)->first();
            if (!$row) return self::FAILURE;
            $cfg=array_replace(\App\Services\AdSchoolScope::defaults($school),json_decode($row->configuration,true,512,JSON_THROW_ON_ERROR));
            $report=AdStudentPreview::compare($cfg);
            $issues=collect($report['rows'])->filter(fn($r)=>!empty($r['actions']))->count();
            $departures=[];
            if (Schema::hasTable('ad_departure_tracking') && Schema::hasTable('scheduled_task_runs')) {
                $day=now('Europe/Brussels')->startOfDay()->setTimezone(config('app.timezone'));
                $sync=SchoolAudit::table('scheduled_task_runs')->where('task_key','student_sync')->where('started_at','>=',$day)->orderByDesc('id')->first();
                if ($sync && $sync->status==='completed' && $sync->finished_at && self::completeImport((string)$sync->summary)) {
                    $directory=AdStudentPreview::readDirectory($cfg,false);
                    $departures=DB::transaction(function() use ($cfg,$directory,$settings,&$registered) {
                        if ($settings['ad_enabled'] && $settings['ad_apply'] && $settings['ad_departure_disable']) $registered=AdDeparture::registerInactive($cfg,$directory,0);
                        return AdDeparture::observe($cfg,$directory,now('Europe/Brussels')->format('Y-m-d'));
                    });
                    $departurePending=count($departures);
                }
            }
            if (!$settings['ad_apply']) {
                foreach ($report['rows'] as $candidate) {
                    if (in_array('Account niet gevonden in AD-domein',$candidate['actions']??[],true))
                        \App\Services\PortalActivityLog::newAccount((int)$candidate['id'],'AD-account ontbreekt; enkel testsynchronisatie, geen aanmaak','Active Directory',409);
                }
                $this->line("AD_DEPARTURES wachtend=$departurePending geblokkeerd=0");
                $this->line('AD_PREVIEW leerlingen='.count($report['rows']).' aandacht='.$issues.' accounts='.(int)$report['ad_count'].' wijzigingen=0');
                if ($issues) $this->warn('WAARSCHUWING: AD-aandachtspunten aanwezig.');
                return self::SUCCESS;
            }
            if (($cfg['auth_mode']??'')!=='service' || !Schema::hasTable('scheduled_task_runs') || !Schema::hasTable('ad_batch_history') || !Schema::hasTable('nightly_report_settings') || !\App\Support\LegacyDatabaseSchema::hasColumn('nightly_report_settings','ad_apply')) throw new \RuntimeException('write gate');
            // Refuse to write without a successful current-day Smartschool student import.
            $day=now('Europe/Brussels')->startOfDay()->setTimezone(config('app.timezone'));
            $last=SchoolAudit::table('scheduled_task_runs')->where('task_key','student_sync')->where('started_at','>=',$day)->orderByDesc('id')->first();
            if (!$last || !$last->finished_at) throw new \RuntimeException('student sync prerequisite');
            if ($last->status==='warning') {
                $studentLock=Cache::lock('smartschool:sync-leerlingen:school:'.$school,1800);
                if (!$studentLock->get()) { $studentLock=null; throw new \RuntimeException('student sync prerequisite'); }
                $safeMoves=\App\Support\StudentSyncSafety::movesForRun($school,(int)$last->id);
                if ($safeMoves===null) throw new \RuntimeException('student sync prerequisite');
                $restricted=true;
                $this->warn('WAARSCHUWING: Beperkte AD-verwerking: uitsluitend klascorrecties van onafhankelijk bevestigde, gekoppelde leerlingen; geen aanmaak, campusovergang of uitstroom.');
                $this->line('AD_RESTRICTED_MOVES=1');
            } elseif ($last->status!=='completed') throw new \RuntimeException('student sync prerequisite');
            elseif (!self::completeImport((string)$last->summary)) throw new \RuntimeException('student sync incomplete');
            $limit=max(1,min(100,(int)$settings['ad_limit']));
            // Persist a daily write reservation so repeated manual scheduler calls cannot exceed the limit.
            $today=now('Europe/Brussels')->format('Y-m-d');
            $reservation='ad-nightly-write:'.$school.':'.$today;
            if (!Cache::add($reservation,true,now()->addDays(2))) throw new \RuntimeException('already attempted today');
            $cfg['check_password_options']=!$restricted && !empty($cfg['check_password_options']) && !empty($settings['ad_password_options']);
            if (!$restricted && $settings['ad_structure']) {
                $plan=AdClassStructure::run($cfg);
                if ($plan['status']!=='preview' || !empty($plan['blocked']) || count($plan['plan'])>min(10,$limit)) throw new \RuntimeException('structure limit');
                if ($plan['plan']) {
                    $result=AdClassStructure::run($cfg,true,$plan['hash']);
                    $structures=count($result['done']??[]);
                    if ($result['status']!=='success') throw new \RuntimeException('structure failed');
                }
                $report=AdStudentPreview::compare($cfg);
            }
            if (!$restricted && $settings['ad_reactivate'] && Schema::hasTable('ad_departure_tracking')) {
                $returns=DB::table('ad_departure_tracking')->where('school_id',$school)->where('status','returned')->orderBy('id')->get();
                foreach ($returns as $return) {
                    if ($reactivated+$structures >= $limit || microtime(true)>=$deadline) break;
                    $fresh=NightlyReport::settings($school);
                    if (!$fresh['ad_enabled'] || !$fresh['ad_apply'] || !$fresh['ad_reactivate'] || (int)$fresh['ad_limit']!==$limit) throw new \RuntimeException('return settings changed');
                    try {$plan=AdManualStudent::run($cfg,(int)$return->student_id,'reactivate');} catch (\Throwable $e) {$skipped++;continue;}
                    if ($plan['status']!=='preview') {$skipped++;continue;}
                    $audit=DB::table('ad_batch_history')->insertGetId(['school_id'=>$school,'actor_id'=>0,'student_id'=>$return->student_id,'operation'=>'reactivate','status'=>'started','created_at'=>now(),'updated_at'=>now()]);
                    $this->line('AD_REPORT_AUDIT='.$audit);
                    try {$result=AdManualStudent::run($cfg,(int)$return->student_id,'reactivate',true,$plan['hash']);} catch (\Throwable $e) {$result=['status'=>'unconfirmed','stage'=>'exception'];}
                    DB::table('ad_batch_history')->where('id',$audit)->update(['status'=>$result['status'],'stage'=>substr((string)($result['stage']??''),0,100),'updated_at'=>now()]);
                    DB::table('ad_departure_tracking')->where('id',$return->id)->update(['status'=>$result['status']==='success'?'reactivated':'unconfirmed','updated_at'=>now()]);
                    if ($result['status']!=='success') {$failed++;break;}
                    $reactivated++;
                }
                if ($reactivated) $report=AdStudentPreview::compare($cfg);
            }
            foreach ($report['rows'] as $candidate) {
                if ($failed) break;
                if (!$candidate['actions']) continue;
                $operation=AdNightlyCandidates::operation($candidate['actions'],$settings);
                $needsAccount=in_array('Account niet gevonden in AD-domein',$candidate['actions'],true);
                if ($restricted && !self::restrictedMoveAllowed($school,(int)$candidate['id'],$operation,$safeMoves,(string)$cfg['domain'])) {
                    $skipped++;continue;
                }
                if (!$operation || $created+$moved+$transferred+$passwords+$structures+$reactivated >= $limit || microtime(true)>=$deadline) {
                    if ($needsAccount) \App\Services\PortalActivityLog::newAccount((int)$candidate['id'],
                        !$operation?'AD-aanmaak niet toegestaan of identiteit vereist controle':'AD-aanmaak overgeslagen: nachtlimiet of tijdslimiet bereikt','Active Directory',409);
                    $skipped++;continue;
                }
                $fresh=NightlyReport::settings($school);
                if (!$fresh['ad_enabled'] || !$fresh['ad_apply'] || AdNightlyCandidates::operation($candidate['actions'],$fresh)!==$operation || (int)$fresh['ad_limit']!==$limit) throw new \RuntimeException('settings changed');
                try {
                    $plan=AdManualStudent::run($cfg,(int)$candidate['id'],$operation);
                } catch (\Throwable $e) {
                    if ($operation==='transfer' && in_array($e->getMessage(),[\App\Services\AdCampusTransfer::BLOCKED,'Leerling nog actief in andere school.'],true)) {
                        $skipped++;
                        continue;
                    }
                    if ($operation==='create') \App\Services\PortalActivityLog::newAccount((int)$candidate['id'],'AD-aanmaak gestopt tijdens voorafgaande controle','Active Directory',409);
                    throw $e;
                }
                if ($plan['status']!=='preview' || ($operation==='transfer'
                    && !empty($plan['restore_transfer'])!==($candidate['actions']===[AdNightlyCandidates::ARCHIVE_TRANSFER]))) {
                    if ($operation==='create') \App\Services\PortalActivityLog::newAccount((int)$candidate['id'],'AD-aanmaak niet goedgekeurd bij voorafgaande controle','Active Directory',409);
                    $skipped++;continue;
                }
                $audit=DB::table('ad_batch_history')->insertGetId(['school_id'=>$school,'actor_id'=>0,'student_id'=>$candidate['id'],'operation'=>$operation,'status'=>'started','created_at'=>now(),'updated_at'=>now()]);
                $this->line('AD_REPORT_AUDIT='.$audit);
                try {$result=AdManualStudent::run($cfg,(int)$candidate['id'],$operation,true,$plan['hash']);}
                catch (\Throwable $e) {$result=['status'=>'unconfirmed','stage'=>'exception'];}
                DB::table('ad_batch_history')->where('id',$audit)->update(['status'=>$result['status'],'stage'=>substr((string)($result['stage']??''),0,100),'updated_at'=>now()]);
                if ($result['status']!=='success') {$failed++;break;}
                if ($operation==='move') {
                    // Report only after confirmed apply; preview hash binds the original AD state.
                    // Detail collection must not stop successful synchronisation.
                    try {
                        $classes=DB::table('klassen')->where('schoolid',$school)->pluck('klasnaam')->all();
                        $transition=\App\Services\NightlyReportDetails::adClassChange($plan,$cfg,$classes);
                        $this->line('AD_REPORT_CLASS='.$audit.' '.json_encode($transition,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
                    } catch (\Throwable) {}
                }
                if ($operation==='create') $created++;
                elseif ($operation==='move') $moved++;
                elseif ($operation==='transfer') $transferred++;
                else $passwords++;
            }
            if (!$restricted && !$failed && $settings['ad_departure_disable']) {
                $days=max(0,min(90,(int)$settings['ad_departure_days']));
                $cutoff=now('Europe/Brussels')->subDays($days)->format('Y-m-d');
                foreach ($departures as $departure) {
                    if (!AdDeparture::waitingPeriodPassed($departure,$cutoff,$days) || $disabled>=5 || $created+$moved+$transferred+$passwords+$structures+$disabled+$reactivated >= $limit || microtime(true)>=$deadline) continue;
                    $fresh=NightlyReport::settings($school);
                    if (!$fresh['ad_enabled'] || !$fresh['ad_apply'] || !$fresh['ad_departure_disable'] || (int)$fresh['ad_departure_days']!==$days || (int)$fresh['ad_limit']!==$limit) throw new \RuntimeException('departure settings changed');
                    $audit=DB::table('ad_batch_history')->insertGetId(['school_id'=>$school,'actor_id'=>0,'student_id'=>$departure->student_id,'operation'=>'archive','status'=>'started','created_at'=>now(),'updated_at'=>now()]);
                    $this->line('AD_REPORT_AUDIT='.$audit);
                    DB::table('ad_departure_tracking')->where('id',$departure->id)->update(['status'=>'unconfirmed','updated_at'=>now()]);
                    try {$result=AdDeparture::disable($cfg,$departure);} catch (\Throwable $e) {$result=['status'=>'unconfirmed','stage'=>'exception'];}
                    DB::table('ad_batch_history')->where('id',$audit)->update(['status'=>$result['status'],'stage'=>substr((string)($result['stage']??''),0,100),'updated_at'=>now()]);
                    if ($result['status']!=='success') {$failed++;break;}
                    DB::table('ad_departure_tracking')->where('id',$departure->id)->update(['status'=>'archived','updated_at'=>now()]);
                    $disabled++;
                }
            }
            $this->line("AD_DEPARTURES wachtend=$departurePending geblokkeerd=$disabled");
            $this->line("AD_RETURNS geregistreerd=$registered heractiveerd=$reactivated");
            $this->line("AD_TRANSFERS overgezet=$transferred");
            $this->line("AD_APPLY aangemaakt=$created klas=$moved opties=$passwords structuur=$structures mislukt=$failed overgeslagen=$skipped");
            if ($failed || $skipped) $this->warn('WAARSCHUWING: AD-acties vereisen opvolging.');
            return $failed?self::FAILURE:self::SUCCESS;
        } catch (\Throwable $e) {
            $reason = match ($e->getMessage()) {
                'write gate'=>'config',
                'student sync prerequisite'=>'sync',
                'student sync incomplete'=>'incomplete',
                'already attempted today'=>'reserved',
                'structure limit'=>'limit',
                'structure failed'=>'structure',
                'settings changed','return settings changed','departure settings changed'=>'changed',
                default=>'technical',
            };
            $this->line("AD_STOP=$reason");
            $this->line("AD_DEPARTURES wachtend=$departurePending geblokkeerd=$disabled");
            $this->line("AD_RETURNS geregistreerd=$registered heractiveerd=$reactivated");
            $this->line("AD_TRANSFERS overgezet=$transferred");
            $this->line("AD_APPLY aangemaakt=$created klas=$moved opties=$passwords structuur=$structures mislukt=".($failed+1)." overgeslagen=$skipped");
            $this->error('AD-controle mislukt of veiligheidsstop; controleer instellingen, Smartschool-historiek en AD.');
            return self::FAILURE;
        }
        finally {if ($studentLock) $studentLock->release();$lock->release();}
    }
}
