<?php

namespace App\Http\Controllers;

use App\Services\LibraryAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ScheduledTasksController extends Controller
{
    private const LOG_FILES = [
        'ad_sync'=>'ad_nightly_preview.log',
        'nightly_report'=>'nightly_report.log',
        'becoming_18' => 'leerlingen_check.log',
        'secretariat_reminders' => 'secretariaat_herinneringen.log',
        'birthdays' => 'verjaardagen_check.log',
        'student_sync' => 'smartschool_sync_leerlingen.log',
        'staff_sync' => 'smartschool_sync_personeel.log',
        'class_staff_sync' => 'smartschool_sync_klaskoppelingen.log',
        'library_reminders' => 'bibliotheek_herinneringen.log',
    ];

    public function index(Request $request, LibraryAccess $access): View
    {
        $access->requirePermission($request, 'beheer.scheduled_tasks.view');

        // These are all tasks currently registered in routes/console.php.
        $scheduledTasks = [
            'secretariat_reminders' => ['title'=>'Secretariaatsherinneringen 18-jarigen','type'=>'Leerlingen','time'=>'08.15','description'=>'Herinnert aan openstaande secretariaatsbezoeken op schooldagen.'],
            'becoming_18' => ['title' => '18-jarigen en co-accounts', 'type' => 'Leerlingen', 'time' => '01.00',
                'description' => 'Controleert welke leerlingen binnenkort 18 jaar worden of vandaag 18 worden. Verwerkt de voorziene Smartschoolmeldingen en opvolging rond co-accounts bij meerderjarigheid.'],
            'birthdays' => ['title' => 'Verjaardagsberichten', 'type' => 'Leerlingen en personeel', 'time' => '02.00',
                'description' => 'Controleert dagelijks de geboortedatums van leerlingen en personeelsleden. Verstuurt de ingestelde verjaardagsberichten via Smartschool naar de betrokken personen.'],
            'student_sync' => ['title' => 'Leerlingensynchronisatie', 'type' => 'Leerlingen', 'time' => '03.00',
                'description' => 'Haalt de actuele leerlingen en klassen uit Smartschool op, verwerkt nieuwe of gewijzigde gegevens, actualiseert de actieve status en vult beschikbare QR-scancodes aan.'],
            'class_staff_sync' => ['title'=>'Klaskoppelingen synchroniseren','type'=>'Klassen en personeel','time'=>'05.00','description'=>'Haalt vakleerkrachten uit Skore en titularissen uit getClassTeachers op. Behoudt bestaande koppelingen bij onbetrouwbare opvragingen.'],
            'staff_sync' => ['title' => 'Personeelssynchronisatie', 'type' => 'Personeel', 'time' => '04.00',
                'description' => 'Haalt leerkrachten en administratieve medewerkers uit de Smartschool-groepen op. Maakt ontbrekende accounts aan, werkt bestaande gegevens en standaardrollen bij en markeert verdwenen medewerkers als inactief.'],
            'library_reminders' => ['title' => 'Bibliotheekherinneringen', 'type' => 'Bibliotheek / leerlingen', 'time' => '08.00',
                'description' => 'Controleert welke bibliotheekboeken binnenkort moeten worden ingeleverd of al vervallen zijn. Verstuurt alleen Smartschoolherinneringen wanneer die functie in de bibliotheekinstellingen is ingeschakeld.'],
        ];

        $nightly=\App\Services\NightlyReport::settings(\App\Services\SchoolContext::id());
        $canConfigure=$access->role($request)==='ict_coordinator' && !session()->has('portal_preview') && \App\Services\SchoolContext::id()===1 && !\App\Services\LocalSchoolDemo::enabled();
        $scheduledTasks['ad_sync']=['title'=>'Active Directory','type'=>$nightly['ad_apply']?'Synchronisatie':'Testsynchronisatie','time'=>$nightly['ad_enabled']?$nightly['ad_time']:'Uitgeschakeld','description'=>$nightly['ad_apply']?'Begrensde wijzigingen volgens instellingen.':'Uitsluitend vergelijken; geen AD-wijzigingen.'];
        $scheduledTasks['nightly_report']=['title'=>'Dagelijks taakrapport','type'=>'E-mail','time'=>$nightly['mail_enabled']?$nightly['mail_time']:'Uitgeschakeld','description'=>'Samenvatting van de geregistreerde taken en synchronisaties.'];
        $taskMonitoringEnabled = Schema::hasTable('scheduled_task_runs');
        $taskHistory = $taskMonitoringEnabled
            ? \App\Services\SchoolAudit::table('scheduled_task_runs')->orderByDesc('id')->limit(50)->get()
            : collect();
        $lastTaskRuns = $taskHistory->unique('task_key')->keyBy('task_key');

        return view('beheer.scheduled-tasks', compact(
            'scheduledTasks', 'taskMonitoringEnabled', 'taskHistory', 'lastTaskRuns','nightly','canConfigure'
        ));
    }
    public function saveNightly(Request $request,LibraryAccess $access)
    {
        $access->requirePermission($request,'beheer.scheduled_tasks.view');
        abort_unless($access->role($request)==='ict_coordinator' && !session()->has('portal_preview') && \App\Services\SchoolContext::id()===1 && !\App\Services\LocalSchoolDemo::enabled(),403);
        abort_unless(Schema::hasTable('nightly_report_settings') && Schema::hasColumn('nightly_report_settings','ad_departure_days') && Schema::hasColumn('nightly_report_settings','ad_transfer') && Schema::hasColumn('nightly_report_settings','ad_reactivate'),503);
        $data=$request->validate(['ad_time'=>'required|date_format:H:i','mail_time'=>'required|date_format:H:i','recipients'=>'nullable|string|max:2000','ad_limit'=>'required|integer|min:1|max:100','ad_departure_days'=>'required|integer|min:7|max:90']);
        $recipients=array_values(array_unique(array_filter(array_map('trim',preg_split('/[,;\r\n]+/',(string)($data['recipients']??''))))));
        if (count($recipients)>10 || array_filter($recipients,fn($r)=>!filter_var($r,FILTER_VALIDATE_EMAIL)) || ($request->boolean('mail_enabled') && !$recipients)) return redirect()->route('beheer.scheduled-tasks.index')->withErrors(['recipients'=>'Geef maximaal tien geldige e-mailadressen op.']);
        if ($request->boolean('ad_apply') && (!$request->boolean('ad_enabled') || !$request->boolean('ad_write_confirm'))) return redirect()->route('beheer.scheduled-tasks.index')->withErrors(['ad'=>'Schrijfmodus vereist actieve planning en expliciete bevestiging.']);
        DB::table('nightly_report_settings')->updateOrInsert(['school_id'=>1],['ad_enabled'=>$request->boolean('ad_enabled'),'ad_transfer'=>$request->boolean('ad_transfer'),'ad_reactivate'=>$request->boolean('ad_reactivate'),'ad_departure_disable'=>$request->boolean('ad_departure_disable'),'ad_departure_days'=>$data['ad_departure_days'],'ad_apply'=>$request->boolean('ad_apply'),'ad_limit'=>$data['ad_limit'],'ad_create'=>$request->boolean('ad_create'),'ad_move'=>$request->boolean('ad_move'),'ad_password_options'=>$request->boolean('ad_password_options'),'ad_structure'=>$request->boolean('ad_structure'),'ad_time'=>$data['ad_time'],'mail_enabled'=>$request->boolean('mail_enabled'),'mail_time'=>$data['mail_time'],'recipients'=>implode(',',$recipients),'mail_each_sync'=>$request->boolean('mail_each_sync'),'updated_at'=>now()]);
        return redirect()->route('beheer.scheduled-tasks.index')->with('success','Instellingen opgeslagen. Automatische uitvoering en rapportmail alleen in productie. Schrijfmodus uitsluitend na expliciete bevestiging.');
    }

    public function testNightly(Request $request, LibraryAccess $access)
    {
        $access->requirePermission($request,'beheer.scheduled_tasks.view');
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null && !session()->has('portal_preview') && \App\Services\SchoolContext::id()===1 && \App\Services\SchoolContext::canRunSchool(1) && !\App\Services\LocalSchoolDemo::enabled(),403);
        $data=$request->validate(['test'=>'required|in:ad,mail']);
        $redirect=fn()=>redirect()->route('beheer.scheduled-tasks.index');
        if ($data['test']==='mail') {
            if (!app()->environment('production')) return $redirect()->withErrors(['test'=>'Testmail kan uitsluitend op de productieserver worden verstuurd.']);
            $settings=\App\Services\NightlyReport::settings(1);
            $recipients=array_values(array_unique(array_filter(array_map('trim',explode(',',(string)$settings['recipients'])))));
            if (!$recipients || count($recipients)>10 || array_filter($recipients,fn($r)=>!filter_var($r,FILTER_VALIDATE_EMAIL))) return $redirect()->withErrors(['test'=>'Sla eerst geldige ontvangers op bij de rapportinstellingen.']);
            try {
                \Illuminate\Support\Facades\Mail::raw("Dit is een testbericht van LVS – Geplande taken.\n\nDe mailverbinding is getest. Er zijn geen synchronisaties uitgevoerd en geen leerlinggegevens opgenomen.\n\nTijdstip: ".now('Europe/Brussels')->format('d/m/Y H:i'),function($message) use ($recipients) {
                    $message->bcc($recipients)->subject('LVS – Testmail geplande taken');
                });
                \Illuminate\Support\Facades\Log::notice('Nightly test mail submitted',['school_id'=>1,'actor'=>$access->staffId($request),'recipients'=>count($recipients)]);
                return $redirect()->with('success','Testmail aangeboden aan het ingestelde mailtransport voor '.count($recipients).' ontvanger(s). Controleer de inbox en ongewenste mail.');
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Nightly test mail failed',['school_id'=>1,'actor'=>$access->staffId($request),'type'=>get_class($e)]);
                return $redirect()->withErrors(['test'=>'Testmail mislukt. Controleer het ingestelde mailtransport en de serverlogs.']);
            }
        }
        // Never invoke the scheduled write command from this test endpoint.
        abort_unless(Schema::hasTable('ad_sync_settings') && Schema::hasTable('ad_student_links') && Schema::hasTable('ad_identity_exclusions'),503);
        $lock=\Illuminate\Support\Facades\Cache::lock('ad-manual-school-1',180);
        if (!$lock->get()) return $redirect()->withErrors(['test'=>'Er loopt al een AD-actie.']);
        try {
            @set_time_limit(150);
            $row=DB::table('ad_sync_settings')->where('school_id',1)->first();
            if (!$row) return $redirect()->withErrors(['test'=>'Sla eerst de AD-verbindingsinstellingen op.']);
            $cfg=array_replace(\App\Services\AdStudentPreview::defaults(),json_decode($row->configuration,true,512,JSON_THROW_ON_ERROR));
            $report=\App\Services\AdStudentPreview::compare($cfg);
            $issues=collect($report['rows'])->filter(fn($r)=>!empty($r['actions']))->count();
            $summary=['time'=>now('Europe/Brussels')->format('d/m/Y H:i:s'),'students'=>count($report['rows']),'accounts'=>(int)$report['ad_count'],'issues'=>$issues];
            \Illuminate\Support\Facades\Log::notice('Manual AD read-only check',['school_id'=>1,'actor'=>$access->staffId($request)]+$summary);
            return $redirect()->with('night_ad_test',$summary)->with('success','AD-testsynchronisatie voltooid. Geen wijzigingen uitgevoerd.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Manual AD read-only check failed',['school_id'=>1,'actor'=>$access->staffId($request),'type'=>get_class($e)]);
            return $redirect()->withErrors(['test'=>'AD-test mislukt. Controleer de verbinding, RSAT, leesrechten en AD-instellingen.']);
        } finally {$lock->release();}
    }

    public function log(Request $request, LibraryAccess $access, string $task): Response
    {
        $access->requirePermission($request, 'beheer.scheduled_tasks.view');
        abort_unless(array_key_exists($task, self::LOG_FILES), 404);
        // Old raw files may include mixed-school records. New tenants only see scoped run summaries.
        abort_unless(\App\Services\SchoolContext::mayViewPlatformOperations($access->staffId($request)??0),403);
        $path = storage_path('logs/'.self::LOG_FILES[$task]);
        if (! is_file($path) || ! is_readable($path)) {
            return response('Nog geen leesbaar logbestand beschikbaar voor deze taak.', 200)
                ->header('Content-Type', 'text/plain; charset=UTF-8')
                ->header('Cache-Control', 'no-store');
        }

        // Read a capped tail from a fixed whitelist. Never accept a user-supplied file path.
        $handle = fopen($path, 'rb');
        if ($handle === false) abort(404);
        try {
            $size = filesize($path);
            if ($size === false) $size = 0;
            if ($size > 65536) fseek($handle, -65536, SEEK_END);
            $content = stream_get_contents($handle, 65536);
        } finally {
            fclose($handle);
        }
        // An existing but empty log should never result in an unexplained blank page.
        if ($content === false || trim((string) $content) === '') {
            $content = 'Dit logbestand bestaat, maar bevat nog geen uitvoer. '
                .'Een taak kan succesvol lopen zonder tekst naar het log te schrijven. '
                .'Bekijk de uitvoeringsstatus onder Beheer > Geplande taken. '
                .'Let op: lokale logs op localhost zijn niet dezelfde bestanden als op de productieserver.';
        }

        return response((string) $content, 200)
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('Cache-Control', 'no-store')
            ->header('X-Content-Type-Options', 'nosniff');
    }

}
