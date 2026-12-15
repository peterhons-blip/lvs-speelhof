<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Cache;
use App\Services\{SchoolContext,SchoolTaskPlan,AdStudentPreview};
final class AdNightlyPreview extends Command {
    protected $signature='ad:nightly-preview {--schoolid=1}';
    protected $description='Read-only nightly AD comparison; no account changes';
    public function handle(): int {
        $school=(int)$this->option('schoolid');
        if ($school!==1 || !app()->environment('production') || !SchoolTaskPlan::mayExecute($school,'ad_sync') || !Schema::hasTable('ad_student_links') || !Schema::hasTable('ad_identity_exclusions')) return self::FAILURE;
        app(SchoolContext::class)->bind($school);
        $lock=Cache::lock('ad-manual-school-1',1800);
        if (!$lock->get()) {$this->error('AD-controle mislukt: andere actie actief.');return self::FAILURE;}
        try {
            $row=DB::table('ad_sync_settings')->where('school_id',$school)->first();
            if (!$row) return self::FAILURE;
            $cfg=array_replace(AdStudentPreview::defaults(),json_decode($row->configuration,true,512,JSON_THROW_ON_ERROR));
            $report=AdStudentPreview::compare($cfg);
            $issues=collect($report['rows'])->filter(fn($r)=>!empty($r['actions']))->count();
            $this->line('AD_PREVIEW leerlingen='.count($report['rows']).' aandacht='.$issues.' accounts='.(int)$report['ad_count'].' wijzigingen=0');
            if ($issues) $this->warn('WAARSCHUWING: AD-aandachtspunten aanwezig.');
            return self::SUCCESS;
        } catch (\Throwable $e) {$this->error('AD-controle mislukt.');return self::FAILURE;}
        finally {$lock->release();}
    }
}
