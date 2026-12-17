<?php

namespace App\Console\Commands;

use App\Services\{BirthdaySettings,EmaWorkflow,LibraryLoanNotifier,SchoolAudit,SchoolContext,SchoolPortalSettings,SchoolTaskPlan};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Artisan,DB,Schema};

/** Inspection only. Optional previews call exclusively known read-only command modes. */
final class CheckBackgroundOperations extends Command
{
    protected $signature='portal:check-background {--schoolid=1 : School ID} {--preview : Voer ook de veilige previews uit; lees Smartschool, verstuur niets}';
    protected $description='Controleer planning, configuratie, historische statussen en optionele veilige previews voor de gekozen school';

    public const PREVIEWS=[
        'becoming_18'=>['leerlingen:check-18',['--test'=>true]],
        'birthdays'=>['verjaardagen:check',['--test'=>true]],
        'student_sync'=>['smartschool:sync-leerlingen',['--dry-run'=>true,'--skip-scancodes'=>true]],
        'staff_sync'=>['smartschool:sync-personeel',[]],
        'class_staff_sync'=>['smartschool:sync-klaskoppelingen',[]],
        'library_reminders'=>['bibliotheek:herinneringen',['--test'=>true]],
        'secretariat_reminders'=>['leerlingen:secretariaat-herinneringen',['--test'=>true]],
        'ema_outbox'=>['ema:send-notifications',['--dry-run'=>true]],
    ];

    public function handle(): int
    {
        $schoolId=filter_var($this->option('schoolid'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if (!$schoolId || !SchoolContext::canRunSchool($schoolId)) {
            $this->error('Kies een geldige, vrijgegeven school.');return self::FAILURE;
        }
        app(SchoolContext::class)->bind($schoolId);
        $this->info('Databank: '.DB::connection()->getDatabaseName().' | school '.$schoolId.' | niets versturen of synchroniseren naar de databank.');
        $ok=true;
        $check=function(string $label,bool $valid)use(&$ok){
            $this->line(($valid?'OK: ':'CONTROLEER: ').$label);
            if (!$valid) $ok=false;
        };
        $tasks=array_values(array_filter(SchoolTaskPlan::schedules(),fn($task)=>$task['school_id']===$schoolId));
        $expected = array_keys(array_filter(SchoolTaskPlan::forSchool($schoolId), fn($task)=>$task['enabled'] && $task['released']));
        $actual = array_column(array_filter($tasks,fn($task)=>$task['school_id']===$schoolId),'task_key');
        sort($expected);
        sort($actual);
        $check(count($actual).' van '.count($expected).' actieve taken gepland voor school '.$schoolId, $actual===$expected);
        usort($tasks,fn($a,$b)=>strcmp($a['time']??'99:99',$b['time']??'99:99'));
        $check('Externe berichten toegestaan voor school '.$schoolId,app(SchoolPortalSettings::class)->externalMessagesAllowed());
        $check('PHP SOAP-extensie beschikbaar',class_exists(\SoapClient::class));
        $check('SOAP-configuratie voor berichten aanwezig',filled(\App\Services\SchoolConnections::smart($schoolId)['wsdl']??null) && filled(\App\Services\SchoolConnections::smart($schoolId)['accesscode']??null));
        $school=DB::table('scholen')->where('id',$schoolId)->first();
        $check('SOAP-configuratie voor synchronisaties aanwezig',$school && (\App\Services\SchoolConnections::saved($schoolId,'smartschool') || (filled($school->smartschool_wsdl??null) && filled($school->smartschool_accesscode??null))));
        $required=['scheduled_task_runs','portal_sent_items','smartschool_sync_runs','smartschool_staff_sync_runs','smartschool_staff_memberships','users','leerlingen','klassen','class_staff_links','skore_student_teacher_links','birthday_settings','birthday_deliveries','birthday_18_actions','birthday_18_privacy_audit','adult_secretariat_visits','school_calendar_closures','library_loans','library_settings','library_loan_notifications','library_loan_escalations','jobs'];
        $missing=array_values(array_filter($required,fn($table)=>!Schema::hasTable($table)));
        $check($missing?'Ontbrekende tabellen: '.implode(', ',$missing):'Vereiste taak- en synchronisatietabellen aanwezig',!$missing);
        $check('EMA-tabellen aanwezig',EmaWorkflow::ready());
        if (Schema::hasTable('birthday_settings')) {
            $settings=app(BirthdaySettings::class)->all();
            foreach (['enabled'=>'Verjaardagen','warning_enabled'=>'Waarschuwingen 18 jaar','adult_disable_coaccounts'=>'Co-accounts uitschakelen','adult_student_notice'=>'Bericht aan 18-jarige','adult_secretariat_notice'=>'Uitnodiging secretariaat','secretariat_reminder_enabled'=>'Secretariaatsherinneringen','adult_overview_smartschool_enabled'=>'18-jarigenoverzicht Smartschool','adult_overview_email_enabled'=>'18-jarigenoverzicht e-mail','smartschool_students'=>'Verjaardag leerlingen via Smartschool','smartschool_staff'=>'Verjaardag personeel via Smartschool','email_students'=>'Verjaardag leerlingen via e-mail','email_staff'=>'Verjaardag personeel via e-mail'] as $key=>$label) {
                $this->line($label.': '.(($settings[$key]??'0')==='1'?'aan':'uit'));
            }
            $mailEnabled=$settings['adult_overview_email_enabled']==='1' || ($settings['enabled']==='1' && ($settings['email_students']==='1' || $settings['email_staff']==='1'));
            if ($mailEnabled) $check('E-mailtransport is niet log/array',!in_array(\App\Services\SchoolConnections::transport(),['log','array',null],true));
        }
        if (Schema::hasTable('library_settings')) $this->line('Bibliotheekberichten: '.(app(LibraryLoanNotifier::class)->enabled()?'aan':'uit'));
        if (EmaWorkflow::ready()) $this->line('EMA-berichten: '.(app(EmaWorkflow::class)->settings()['enabled']?'aan':'uit'));
        $this->newLine();
        $this->info('Laatste uitvoeringen per taak (tijdstip en status, geen persoonsgegevens)');
        foreach ($tasks as $task) {
            $key=$task['task_key'];
            $last=($key!=='ema_outbox' && Schema::hasTable('scheduled_task_runs'))
                ?SchoolAudit::table('scheduled_task_runs')->where('task_key',$key)->orderByDesc('id')->first(['started_at','status']):null;
            $this->line(($task['time']??'elke minuut').' | '.$key.' | '.($last?$last->started_at.' '.$last->status:'geen taakregistratie'));
            if ($last && $last->status==='failed') $ok=false;
        }
        foreach (['portal_sent_items','birthday_deliveries','birthday_18_actions','library_loan_notifications','ema_notifications','smartschool_sync_runs','smartschool_staff_sync_runs'] as $table) {
            if (!Schema::hasTable($table)) continue;
            $query=$table==='portal_sent_items'?SchoolAudit::table($table):DB::table($table)->where('school_id',$schoolId);
            // Show aggregate statuses of the last seven days only.
            $counts=$query->where('created_at','>=',now()->subDays(7))->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total','status')->all();
            $this->line($table.' (7 dagen): '.json_encode($counts,JSON_UNESCAPED_UNICODE));
        }
        if ($this->option('preview')) {
            $this->newLine();
            $this->info('Veilige previews: geen apply, geen verzending, geen co-accountwijzigingen.');
            foreach (self::PREVIEWS as $key=>[$command,$options]) {
                if ($schoolId!==1 && !\App\Services\SchoolTaskPlan::mayExecute($schoolId,$key)) {
                    $this->line($key.' preview: niet ingepland of niet vrijgegeven.');
                    continue;
                }
                try {
                    $result=Artisan::call($command,$options+['--schoolid'=>$schoolId]);
                    $output=Artisan::output();
                    $partial=$key==='student_sync' && (!preg_match('/Processed=[1-9][0-9]*/',$output)
                        || preg_match('/\b(failed_classes|identifier_conflicts|scancodes_conflicts)=[1-9][0-9]*/',$output));
                    $check($key.' preview',$result===0 && !$partial);
                } catch (\Throwable) {
                    $check($key.' preview: technische fout',false);
                }
            }
        }
        $this->info('Controle voltooid. Geen bewijs van daadwerkelijke bezorging: controleer de eerstvolgende normale uitvoeringen.');
        return $ok?self::SUCCESS:self::FAILURE;
    }
}
