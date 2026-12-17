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
            'secretariat_reminders' => ['title'=>'Secretariaatsherinneringen 18-jarigen','type'=>'Leerlingen','description'=>'Herinnert aan openstaande secretariaatsbezoeken op schooldagen.'],
            'becoming_18' => ['title' => '18-jarigen en co-accounts', 'type' => 'Leerlingen',
                'description' => 'Controleert welke leerlingen binnenkort 18 jaar worden of vandaag 18 worden. Verwerkt de voorziene Smartschoolmeldingen en opvolging rond co-accounts bij meerderjarigheid.'],
            'birthdays' => ['title' => 'Verjaardagsberichten', 'type' => 'Leerlingen en personeel',
                'description' => 'Controleert dagelijks de geboortedatums van leerlingen en personeelsleden. Verstuurt de ingestelde verjaardagsberichten via Smartschool naar de betrokken personen.'],
            'student_sync' => ['title' => 'Leerlingensynchronisatie', 'type' => 'Leerlingen',
                'description' => 'Haalt de actuele leerlingen en klassen uit Smartschool op, verwerkt nieuwe of gewijzigde gegevens, actualiseert de actieve status en vult beschikbare QR-scancodes aan.'],
            'class_staff_sync' => ['title'=>'Klaskoppelingen synchroniseren','type'=>'Klassen en personeel','description'=>'Haalt vakleerkrachten uit Skore en titularissen uit getClassTeachers op. Behoudt bestaande koppelingen bij onbetrouwbare opvragingen.'],
            'staff_sync' => ['title' => 'Personeelssynchronisatie', 'type' => 'Personeel',
                'description' => 'Haalt leerkrachten en administratieve medewerkers uit de Smartschool-groepen op. Maakt ontbrekende accounts aan, werkt bestaande gegevens en standaardrollen bij en markeert verdwenen medewerkers als inactief.'],
            'library_reminders' => ['title' => 'Bibliotheekherinneringen', 'type' => 'Bibliotheek / leerlingen',
                'description' => 'Controleert welke bibliotheekboeken binnenkort moeten worden ingeleverd of al vervallen zijn. Verstuurt alleen Smartschoolherinneringen wanneer die functie in de bibliotheekinstellingen is ingeschakeld.'],
        ];

        $school = \App\Services\SchoolContext::id();
        $nightly = \App\Services\NightlyReport::settings($school);
        $canConfigure = $access->role($request)==='ict_coordinator' && !session()->has('portal_preview') && \App\Services\SchoolContext::canRunSchool($school) && !\App\Services\LocalSchoolDemo::enabled();
        $canViewLogs = \App\Services\SchoolContext::mayViewPlatformOperations($access->staffId($request) ?? 0)
            && $access->has($request, 'beheer.scheduled_tasks.logs');
        $scheduledTasks['ad_sync']=['title'=>'Active Directory','type'=>$nightly['ad_apply']?'Synchronisatie':'Testsynchronisatie','description'=>$nightly['ad_apply']?'Begrensde wijzigingen volgens instellingen.':'Uitsluitend vergelijken; geen AD-wijzigingen.'];
        $scheduledTasks['nightly_report']=['title'=>'Dagelijks taakrapport','type'=>'E-mail','description'=>'Samenvatting van de geregistreerde taken en synchronisaties.'];

        // Use the same school-specific planning as the actual Laravel scheduler.
        $plan = \App\Services\SchoolTaskPlan::forSchool($school);
        foreach ($scheduledTasks as $key => &$task) {
            $task['time'] = $plan[$key]['time'];
            $task['active'] = $plan[$key]['enabled'] && $plan[$key]['released']
                && preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/D', (string) $task['time']) === 1;
        }
        unset($task);
        uasort($scheduledTasks, fn ($a, $b) => strcmp((string) $a['time'], (string) $b['time']));

        $now = now('Europe/Brussels');
        $today = $now->copy()->startOfDay();
        $day = $today->copy();
        $requestedDate = $request->query('date');
        if (is_string($requestedDate) && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/D', $requestedDate, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            && $requestedDate <= $today->toDateString()) {
            $day = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $requestedDate, 'Europe/Brussels');
        }

        $taskMonitoringEnabled = Schema::hasTable('scheduled_task_runs');
        // A run on an earlier day must never be shown as today's successful execution.
        // Timestamps are written in the application's timezone, which is not necessarily Belgian time.
        $taskHistory = $taskMonitoringEnabled
            ? \App\Services\SchoolAudit::table('scheduled_task_runs')
                ->where('started_at', '>=', $day->copy()->setTimezone(config('app.timezone')))
                ->where('started_at', '<', $day->copy()->addDay()->setTimezone(config('app.timezone')))
                ->orderBy('started_at')->orderBy('id')->get()
            : collect();
        $statusLabels = [
            'completed'=>'Gelukt', 'warning'=>'Aandacht nodig', 'failed'=>'Mislukt',
            'running'=>'Gestart', 'unfinished'=>'Geen eindstatus', 'missing'=>'Geen registratie',
            'upcoming'=>'Nog gepland', 'starting'=>'Start verwacht', 'disabled'=>'Niet ingepland',
            'unknown'=>'Onbekend',
        ];
        foreach ($taskHistory as $run) {
            $run->started_local = \Illuminate\Support\Carbon::parse($run->started_at, config('app.timezone'))->setTimezone('Europe/Brussels');
            $run->finished_local = $run->finished_at ? \Illuminate\Support\Carbon::parse($run->finished_at, config('app.timezone'))->setTimezone('Europe/Brussels') : null;
            $run->display_status = in_array($run->status, ['completed', 'warning', 'failed', 'running'], true) ? $run->status : 'unknown';
            // A stale "running" record does not prove a PHP process is still alive.
            if ($run->display_status === 'running' && ($day->lt($today) || $run->started_local->lt($now->copy()->subHour()))) {
                $run->display_status = 'unfinished';
            }
        }
        $runsByTask = $taskHistory->groupBy('task_key');
        $counts = ['completed'=>0, 'attention'=>0, 'missing'=>0, 'upcoming'=>0, 'disabled'=>0];
        foreach ($scheduledTasks as $key => &$task) {
            $runs = $runsByTask->get($key, collect());
            $run = $runs->last();
            $task['run'] = $run;
            $task['attempts'] = $runs->count();
            if ($run) {
                $status = $run->display_status;
            } elseif (!$task['active']) {
                $status = 'disabled';
            } elseif (!$taskMonitoringEnabled) {
                $status = 'unknown';
            } else {
                [$hour, $minute] = explode(':', $task['time']);
                $planned = $day->copy()->setTime((int) $hour, (int) $minute);
                $status = $now->lt($planned) ? 'upcoming' : ($now->lt($planned->copy()->addMinutes(5)) ? 'starting' : 'missing');
            }
            $task['status'] = $status;
            $counts[match ($status) {
                'completed' => 'completed',
                'upcoming', 'starting', 'running' => 'upcoming',
                'disabled' => 'disabled',
                'missing' => 'missing',
                default => 'attention',
            }]++;
        }
        unset($task);

        $missingCount = $counts['missing'];
        $emaActive = $plan['ema_outbox']['enabled'] && $plan['ema_outbox']['released'];
        $selectedDate = $day->toDateString();
        $todayDate = $today->toDateString();
        // The heartbeat belongs to the shared server, not to an individual campus.
        // Share only the read-only status with authorized campus ICT staff; task logs and execution remain separately gated.
        $health = $school === 1 || $canConfigure ? \App\Services\SchedulerHealth::status() : null;
        $canRun = $canConfigure && app()->environment('production') && $selectedDate === $todayDate
            && $taskMonitoringEnabled && \App\Services\SchoolContext::mayViewPlatformOperations($access->staffId($request) ?? 0);
        $retrySteps = $canRun && $scheduledTasks['ad_sync']['active'] ? \App\Services\AdRetry::next() : [];
        $emaReady = $canRun && $emaActive && \App\Services\EmaWorkflow::ready()
            && app(\App\Services\EmaWorkflow::class)->settings()['enabled'];

        return view('beheer.scheduled-tasks', compact(
            'scheduledTasks', 'taskMonitoringEnabled', 'taskHistory', 'nightly', 'canConfigure',
            'canViewLogs', 'statusLabels', 'counts', 'missingCount', 'emaActive', 'health', 'retrySteps', 'canRun', 'emaReady', 'selectedDate', 'todayDate'
        ));
    }

    public function saveNightly(Request $request,LibraryAccess $access)
    {
        $access->requirePermission($request,'beheer.scheduled_tasks.view');
        abort_unless($access->role($request)==='ict_coordinator' && !session()->has('portal_preview') && \App\Services\SchoolContext::canRunSchool(\App\Services\SchoolContext::id()) && !\App\Services\LocalSchoolDemo::enabled(),403);
        abort_unless(Schema::hasTable('nightly_report_settings') && Schema::hasColumn('nightly_report_settings','ad_departure_days') && Schema::hasColumn('nightly_report_settings','ad_transfer') && Schema::hasColumn('nightly_report_settings','ad_reactivate'),503);
        $data=$request->validate(['ad_time'=>'required|date_format:H:i','mail_time'=>'required|date_format:H:i','recipients'=>'nullable|string|max:2000','ad_limit'=>'required|integer|min:1|max:100','ad_departure_days'=>'required|integer|min:0|max:90']);
        $recipients=array_values(array_unique(array_filter(array_map('trim',preg_split('/[,;\r\n]+/',(string)($data['recipients']??''))))));
        if (count($recipients)>10 || array_filter($recipients,fn($r)=>!filter_var($r,FILTER_VALIDATE_EMAIL)) || ($request->boolean('mail_enabled') && !$recipients)) return redirect()->route('beheer.scheduled-tasks.index')->withErrors(['recipients'=>'Geef maximaal tien geldige e-mailadressen op.']);
        if ($request->boolean('ad_apply') && (!$request->boolean('ad_enabled') || !$request->boolean('ad_write_confirm'))) return redirect()->route('beheer.scheduled-tasks.index')->withErrors(['ad'=>'Schrijfmodus vereist actieve planning en expliciete bevestiging.']);
        DB::table('nightly_report_settings')->updateOrInsert(['school_id'=>\App\Services\SchoolContext::id()],['ad_enabled'=>$request->boolean('ad_enabled'),'ad_transfer'=>\App\Services\SchoolContext::id()===1 && $request->boolean('ad_transfer'),'ad_reactivate'=>$request->boolean('ad_reactivate'),'ad_departure_disable'=>$request->boolean('ad_departure_disable'),'ad_departure_days'=>$data['ad_departure_days'],'ad_apply'=>$request->boolean('ad_apply'),'ad_limit'=>$data['ad_limit'],'ad_create'=>$request->boolean('ad_create'),'ad_move'=>$request->boolean('ad_move'),'ad_password_options'=>$request->boolean('ad_password_options'),'ad_structure'=>$request->boolean('ad_structure'),'ad_time'=>$data['ad_time'],'mail_enabled'=>$request->boolean('mail_enabled'),'mail_time'=>$data['mail_time'],'recipients'=>implode(',',$recipients),'mail_each_sync'=>$request->boolean('mail_each_sync'),'updated_at'=>now()]);
        return redirect()->route('beheer.scheduled-tasks.index')->with('success','Instellingen opgeslagen. Automatische uitvoering en rapportmail alleen in productie. Schrijfmodus uitsluitend na expliciete bevestiging.');
    }

    public function runNow(Request $request, LibraryAccess $access)
    {
        $access->requirePermission($request, 'beheer.scheduled_tasks.view');
        $actor = $access->staffId($request) ?? 0;
        abort_unless(app()->environment('production') && $access->role($request)==='ict_coordinator'
            && !session()->has('portal_preview') && \App\Services\SchoolContext::id()===1
            && \App\Services\SchoolContext::mayViewPlatformOperations($actor)
            && \App\Services\SchoolContext::canRunSchool(1) && Schema::hasTable('scheduled_task_runs'),403);
        $today = now('Europe/Brussels');
        $request->validate(['confirm'=>'accepted','day'=>'required|in:'.$today->toDateString(),'task'=>'required|string']);
        $key = $request->input('task');
        $plan = collect(\App\Services\SchoolTaskPlan::schedules())->first(fn($t)=>$t['school_id']===1 && $t['task_key']===$key);
        abort_unless($plan,403);
        $retry = $request->input('retry_id');
        if ($retry !== null) {
            $request->validate(['retry_id'=>'integer|min:1','confirm_retry'=>'accepted']);
            abort_unless(\App\Services\SchoolTaskPlan::mayExecute(1,'ad_sync')
                && (\App\Services\AdRetry::next()[$key] ?? null)===(int)$retry,409);
        }
        $ema = $key==='ema_outbox';
        $redirect = redirect()->route('beheer.scheduled-tasks.index');
        if ($ema) {
            if (!\App\Services\EmaWorkflow::ready() || !app(\App\Services\EmaWorkflow::class)->settings()['enabled']
                || !app(\App\Services\SchoolPortalSettings::class)->externalMessagesAllowed()
                || !\Illuminate\Support\Facades\Cache::add('ema.manual.1',1,60)) {
                return $redirect->withErrors(['run'=>'EMA is uitgeschakeld of werd net gestart.']);
            }
        } else {
            abort_unless(isset(self::LOG_FILES[$key]),403);
            if ($today->lt($today->copy()->setTimeFromTimeString($plan['time'])->addMinutes(5))) {
                return $redirect->withErrors(['run'=>'Wacht tot vijf minuten na de geplande start.']);
            }
        }
        try {
            @set_time_limit(600);
            \Illuminate\Support\Facades\Log::notice('Manual task requested',['school_id'=>1,'actor'=>$actor,'task'=>$key]);
            $code = \Illuminate\Support\Facades\Artisan::call($ema ? 'ema:send-notifications' : 'monitor:scheduled',
                $ema ? ['--schoolid'=>1] : (['task'=>$key,'--schoolid'=>1] + ($retry !== null ? ['--retry-id'=>(string)$retry] : [])));
            if ($code===0) return $redirect->with('run_notice', $ema
                ? 'EMA-wachtrij gecontroleerd. Controleer de verzendhistoriek.'
                : 'Opdracht afgerond. Controleer de status en het resultaat in de tabel.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Manual task error',['task'=>$key,'type'=>get_class($e)]);
        }
        return $redirect->withErrors(['run'=>'Taak geblokkeerd of mislukt. Controleer de historiek en de logs voor je verdergaat.']);
    }

    public function testNightly(Request $request, LibraryAccess $access)
    {
        $access->requirePermission($request,'beheer.scheduled_tasks.view');
        abort_unless($access->role($request)==='ict_coordinator' && $access->staffId($request)!==null && !session()->has('portal_preview') && \App\Services\SchoolContext::canRunSchool(\App\Services\SchoolContext::id()) && !\App\Services\LocalSchoolDemo::enabled(),403);
        $previews = \App\Console\Commands\CheckBackgroundOperations::PREVIEWS;
        $data = $request->validate(['test'=>['required','string',\Illuminate\Validation\Rule::in(array_merge(['ad','mail','nightly_report'], array_keys($previews)))]]);
        $key = $data['test'];
        $school=\App\Services\SchoolContext::id();
        abort_if($school!==1 && !in_array($key,['ad','mail','nightly_report'],true),403);
        if ($key === 'nightly_report' || isset($previews[$key])) {
            $label = \App\Services\SchoolTaskPlan::TASKS[$key]['label'];
            $lock = \Illuminate\Support\Facades\Cache::lock('task-preview-1-'.$key, 300);
            if (!$lock->get()) {
                return back()->with('task_preview', ['ok'=>false,'label'=>$label,'message'=>'Er loopt al een test.']);
            }
            try {
                @set_time_limit(240);
                if ($key === 'nightly_report') {
                    $settings = \App\Services\NightlyReport::settings($school);
                    $addresses = array_filter(array_map('trim', explode(',', (string)$settings['recipients'])));
                    $ok = $settings['mail_enabled'] && $addresses && count($addresses)<=10
                        && !array_filter($addresses, fn($email)=>!filter_var($email,FILTER_VALIDATE_EMAIL))
                        && app()->environment('production') && Schema::hasTable('scheduled_task_runs')
                        && !in_array(\App\Services\SchoolConnections::transport(), [null,'','array','log'], true);
                    $message = $ok ? 'Rapportage actief voor '.count($addresses).' ontvanger(s). Mailverbinding en bezorging niet getest.'
                        : 'Controleer productieomgeving, rapportage, ontvangers, monitoring en mailtransport.';
                } else {
                    [$command, $options] = $previews[$key];
                    $code = \Illuminate\Support\Facades\Artisan::call($command, $options + ['--schoolid'=>1]);
                    $output = \Illuminate\Support\Facades\Artisan::output();
                    // Never return command output: it may include names, account IDs or diagnostics.
                    $ok = $code === 0 && !preg_match('/mist geldig|uitleentabellen ontbreken|Schoolkalender ontbreekt|WAARSCHUWING:|mislukt/iu', $output);
                    $message = 'Controle voltooid.';
                    if ($key === 'student_sync') {
                        $found = preg_match('/Processed=([1-9]\d*)/', $output, $matches);
                        $ok = $ok && $found && !preg_match('/\b(failed_classes|identifier_conflicts|scancodes_conflicts)=[1-9]\d*/', $output);
                        if ($found) $message = $matches[1].' leerlingen verwerkt in de simulatie. QR-codes overgeslagen.';
                    } elseif ($key === 'becoming_18') {
                        $message = preg_match_all('/^TEST \(vooraf\):/m',$output).' vooraf, '.preg_match_all('/^TEST \(vandaag\):/m',$output).' vandaag.';
                    } elseif ($key === 'birthdays') {
                        $message = preg_match_all('/^TEST:/m',$output).' mogelijke verzendingen.';
                    } elseif ($key === 'staff_sync' && preg_match('/Nieuw: (\d+).*Bijwerken: (\d+).*Uitschakelen: (\d+)/u',$output,$m)) {
                        $message = "Voorstel: {$m[1]} nieuw, {$m[2]} bijwerken, {$m[3]} uitschakelen.";
                    } elseif ($key === 'class_staff_sync') {
                        preg_match_all('/(\d+) koppelingen, \d+ klassen/u',$output,$m);
                        $message = array_sum($m[1]).' koppelingen gevonden.';
                    } elseif (preg_match('/Openstaande berichten: (\d+)/u',$output,$m)) {
                        $message = $m[1].' openstaande berichten.';
                    } elseif (preg_match('/(\d+) herinneringen (gevonden|gepland)/u',$output,$m)) {
                        $message = $m[1].' mogelijke herinneringen.';
                    }
                    if (preg_match('/staan uit|zijn uitgeschakeld|Geen (bibliotheek|secretariaats)herinneringen/u',$output)) {
                        $message = 'Overgeslagen volgens de instellingen of schoolkalender.';
                    }
                    if (!$ok) $message = 'Controle onvolledig of mislukt. Controleer de instellingen en serverlogs.';
                }
            } catch (\Throwable $e) {
                $ok = false;
                $message = 'Technische fout tijdens de controle.';
                \Illuminate\Support\Facades\Log::warning('Task preview failed', ['task'=>$key,'type'=>get_class($e)]);
            } finally {
                $lock->release();
            }
            return redirect()->route('beheer.scheduled-tasks.index')->with('task_preview',compact('ok','label','message'));
        }
        $redirect=fn()=>redirect()->route('beheer.scheduled-tasks.index');
        if ($data['test']==='mail') {
            if (!app()->environment('production')) return $redirect()->withErrors(['test'=>'Testmail kan uitsluitend op de productieserver worden verstuurd.']);
            $settings=\App\Services\NightlyReport::settings($school);
            $recipients=array_values(array_unique(array_filter(array_map('trim',explode(',',(string)$settings['recipients'])))));
            if (!$recipients || count($recipients)>10 || array_filter($recipients,fn($r)=>!filter_var($r,FILTER_VALIDATE_EMAIL))) return $redirect()->withErrors(['test'=>'Sla eerst geldige ontvangers op bij de rapportinstellingen.']);
            try {
                \App\Services\SchoolConnections::mailer()->raw("Dit is een testbericht van LVS – Geplande taken.\n\nDe mailverbinding is getest. Er zijn geen synchronisaties uitgevoerd en geen leerlinggegevens opgenomen.\n\nTijdstip: ".now('Europe/Brussels')->format('d/m/Y H:i'),function($message) use ($recipients) {
                    $message->bcc($recipients)->subject('LVS – Testmail geplande taken');
                });
                \Illuminate\Support\Facades\Log::notice('Nightly test mail submitted',['school_id'=>$school,'actor'=>$access->staffId($request),'recipients'=>count($recipients)]);
                return $redirect()->with('success','Testmail aangeboden aan het ingestelde mailtransport voor '.count($recipients).' ontvanger(s). Controleer de inbox en ongewenste mail.');
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Nightly test mail failed',['school_id'=>$school,'actor'=>$access->staffId($request),'type'=>get_class($e)]);
                return $redirect()->withErrors(['test'=>'Testmail mislukt. Controleer het ingestelde mailtransport en de serverlogs.']);
            }
        }
        // Never invoke the scheduled write command from this test endpoint.
        abort_unless(Schema::hasTable('ad_sync_settings') && Schema::hasTable('ad_student_links') && Schema::hasTable('ad_identity_exclusions'),503);
        $lock=\Illuminate\Support\Facades\Cache::lock('ad-manual-school-1',180);
        if (!$lock->get()) return $redirect()->withErrors(['test'=>'Er loopt al een AD-actie.']);
        try {
            @set_time_limit(150);
            $row=DB::table('ad_sync_settings')->where('school_id',$school)->first();
            if (!$row) return $redirect()->withErrors(['test'=>'Sla eerst de AD-verbindingsinstellingen op.']);
            $cfg=array_replace(\App\Services\AdSchoolScope::defaults($school),json_decode($row->configuration,true,512,JSON_THROW_ON_ERROR));
            $report=\App\Services\AdStudentPreview::compare($cfg);
            $issues=collect($report['rows'])->filter(fn($r)=>!empty($r['actions']))->count();
            $summary=['time'=>now('Europe/Brussels')->format('d/m/Y H:i:s'),'students'=>count($report['rows']),'accounts'=>(int)$report['ad_count'],'issues'=>$issues];
            \Illuminate\Support\Facades\Log::notice('Manual AD read-only check',['school_id'=>$school,'actor'=>$access->staffId($request)]+$summary);
            return $redirect()->with('night_ad_test',$summary)->with('success','AD-testsynchronisatie voltooid. Geen wijzigingen uitgevoerd.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Manual AD read-only check failed',['school_id'=>$school,'actor'=>$access->staffId($request),'type'=>get_class($e)]);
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
        if (Schema::hasTable('scheduled_task_runs')) {
            $latest = \App\Services\SchoolAudit::table('scheduled_task_runs')->where('task_key',$task)->orderByDesc('id')->first();
            if ($latest && (!is_readable($path) || !is_file($path) || !filesize($path)
                || filemtime($path) < \Illuminate\Support\Carbon::parse($latest->started_at)->timestamp)) {
                return response("Laatste taakregistratie (geen apart technisch log voor deze uitvoering)\n".
                    \Illuminate\Support\Carbon::parse($latest->started_at)->timezone('Europe/Brussels')->format('d/m/Y H:i:s').
                    " · ".$latest->status."\n".($latest->summary ?: 'Geen samenvatting beschikbaar.'),200)
                    ->header('Content-Type','text/plain; charset=UTF-8')->header('Cache-Control','no-store')
                    ->header('X-Content-Type-Options','nosniff');
            }
        }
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
