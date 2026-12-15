<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use App\Services\{SchoolContext,SchoolTaskPlan,NightlyReport};
final class SendNightlyReport extends Command {
    protected $signature='portal:nightly-report {--schoolid=1}';
    protected $description='Send the daily task summary';
    public function handle(): int {
        $school=(int)$this->option('schoolid');
        if ($school!==1 || !SchoolTaskPlan::mayExecute($school,'nightly_report')) return self::FAILURE;
        app(SchoolContext::class)->bind($school);
        try {
            if (!NightlyReport::send($school)) {$this->error('Rapport niet verzonden. Controleer productieomgeving en mailinstellingen.');return self::FAILURE;}
            $this->info('Dagrapport verzonden.');return self::SUCCESS;
        } catch (\Throwable $e) {$this->error('Rapportmail mislukt. Controleer mailtransport.');return self::FAILURE;}
    }
}
