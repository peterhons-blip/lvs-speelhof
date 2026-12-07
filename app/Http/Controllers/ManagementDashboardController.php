<?php

namespace App\Http\Controllers;

use App\Services\LibraryAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class ManagementDashboardController extends Controller
{
    public function index(Request $request, LibraryAccess $access): View
    {
        abort_unless($access->isManager($request), 403);

        $sections = [
            ['permission'=>'lvs.secretariat_visits.manage','route'=>'secretariat-visits.index','title'=>'Secretariaatsbezoeken 18-jarigen','description'=>'Openstaande bezoeken opvolgen en afvinken.','icon'=>'users'],
            ['permission' => 'beheer.permissions.manage', 'route' => 'beheer.school-calendar.index', 'title' => 'Schoolkalender', 'description' => 'Vakanties, vrije dagen en sluitingsperiodes beheren.', 'icon' => 'calendar'],
            ['permission' => 'beheer.staff.manage', 'route' => 'beheer.users.index', 'title' => 'Personeelsbeheer', 'description' => 'Medewerkers, schoolrollen en aanmeldtoegang beheren.', 'icon' => 'users'],
            ['permission' => 'beheer.students.manage', 'route' => 'beheer.students.index', 'title' => 'Leerlingenbeheer', 'description' => 'Leerlingen zoeken, gegevens bekijken en wijzigen.', 'icon' => 'graduation-cap'],
            ['permission' => 'beheer.permissions.manage', 'route' => 'beheer.permissions.index', 'title' => 'Rollen en rechten', 'description' => 'Toegangsrechten per schoolrol instellen.', 'icon' => 'shield-check'],
            ['permission' => 'beheer.smartschool_test.send', 'route' => 'beheer.smartschool-test.create', 'title' => 'Smartschool-testbericht', 'description' => 'Een testbericht via Smartschool versturen.', 'icon' => 'mail'],
            ['permission' => 'beheer.student_sync.manage', 'route' => 'beheer.smartschool-sync.index', 'title' => 'Leerlingensynchronisatie', 'description' => 'Leerlinggegevens handmatig synchroniseren.', 'icon' => 'refresh-cw'],
            ['permission' => 'beheer.staff_sync.manage', 'route' => 'beheer.staff-sync.index', 'title' => 'Personeelssynchronisatie', 'description' => 'Personeelsgegevens handmatig synchroniseren.', 'icon' => 'refresh-cw'],
            ['permission' => 'beheer.birthdays.manage', 'route' => 'beheer.birthdays.index', 'title' => 'Verjaardagsberichten', 'description' => 'Ontvangers, Smartschool, e-mail en felicitatieteksten instellen.', 'icon' => 'cake'],
            ['permission' => 'beheer.sent_items.view', 'route' => 'beheer.sent-items.index', 'title' => 'Verzonden items', 'description' => 'Smartschool-berichten en e-mails: naar wie, wanneer, onderwerp en status.', 'icon' => 'send'],
            ['permission' => 'beheer.scheduled_tasks.view', 'route' => 'beheer.scheduled-tasks.index', 'title' => 'Geplande taken', 'description' => 'Nachtelijke taken, laatste uitvoeringen en logs bekijken.', 'icon' => 'clock'],
        ];
        if (\Illuminate\Support\Facades\Route::has('beheer.coaccounts.index') && !$request->session()->has('portal_preview') && $access->staffId($request)!==null) {
            $sections[]=['permission'=>'beheer.coaccounts.view','route'=>'beheer.coaccounts.index','title'=>'Co-accountbeheer','description'=>'Actuele ouderaccounts en contactgegevens in Smartschool raadplegen.','icon'=>'users'];
        }
        if (\Illuminate\Support\Facades\Route::has('beheer.subject-groups.index') && !$request->session()->has('portal_preview') && $access->staffId($request)!==null) {
            $sections[]=['permission'=>'beheer.subject_groups.manage','route'=>'beheer.subject-groups.index','title'=>'Vakgroepenbeheer','description'=>'Centrale vakgroepen, personeelsleden en verantwoordelijken beheren voor EMA en andere modules.','icon'=>'graduation-cap'];
        }
        $sections = array_values(array_filter($sections,
            fn ($section) => $access->has($request, $section['permission'])));

        if ($access->role($request) === 'ict_coordinator' && !$request->session()->has('portal_preview') && \App\Services\SchoolContext::mayViewPlatformOperations($access->staffId($request)??0)) {
            $sections[] = ['route'=>'beheer.performance.index','title'=>'Systeemprestaties','description'=>'Responstijden, SQL-belasting en databankindexen analyseren.','icon'=>'activity'];
            if (\Illuminate\Support\Facades\Route::has('beheer.backups.index')) {
                $sections[] = ['route'=>'beheer.backups.index','title'=>'Back-ups','description'=>'Lokale en externe databankback-ups, status en historiek.','icon'=>'shield-check'];
            }
        }

        if ($access->role($request) === 'ict_coordinator' && !$request->session()->has('portal_preview') && \Illuminate\Support\Facades\Route::has('logs.index')) {
            $sections = array_values(array_filter($sections, fn($section) => $section['route'] !== 'beheer.sent-items.index'));
        }

        if (!$request->session()->has('portal_preview') && $access->role($request)==='ict_coordinator' && \App\Services\SchoolContext::mayManagePlatform($access->staffId($request)??0)) {
            $sections[]=['route'=>'platform.schools.index','title'=>'Platformbeheer · Scholen','description'=>'Schoolconfiguratie, modules en koppelingen voorbereiden.','icon'=>'settings'];
        }

        $stats = [];
        if ($access->has($request, 'beheer.staff.manage') && Schema::hasTable('users')) {
            $activeStaff = DB::table('users')->where('schoolid', \App\Services\SchoolContext::id())
                ->where(function ($q) { $q->whereNull('smartschool_active')->orWhere('smartschool_active', 1); });
            $stats[] = [
                'label' => 'Personeelsaccounts in Smartschool',
                'value' => (clone $activeStaff)->count(),
                'detail' => 'Waarvan '.(clone $activeStaff)->where('allowed_login', 1)->count().' met LVS-aanmeldtoegang',
            ];
        }
        if ($access->has($request, 'beheer.students.manage') && Schema::hasTable('leerlingen')) {
            $stats[] = [
                'label' => 'Actieve leerlingen',
                'value' => DB::table('leerlingen')->where('schoolid', \App\Services\SchoolContext::id())->where('active', 1)->count(),
                'detail' => 'Volgens de actuele LVS-databank',
            ];
        }

        $recentTasks = collect();
        if ($access->has($request, 'beheer.scheduled_tasks.view') && Schema::hasTable('scheduled_task_runs')) {
            $titles = [
                'becoming_18' => '18-jarigen en co-accounts',
                'birthdays' => 'Verjaardagsberichten',
                'student_sync' => 'Leerlingensynchronisatie',
                'staff_sync' => 'Personeelssynchronisatie',
                'library_reminders' => 'Bibliotheekherinneringen',
            ];
            $recentTasks = \App\Services\SchoolAudit::table('scheduled_task_runs')->orderByDesc('id')->limit(50)->get()
                ->unique('task_key')->take(5)
                ->map(function ($run) use ($titles) {
                    $run->title = $titles[$run->task_key] ?? $run->task_key;
                    return $run;
                })->values();
        }

        return view('beheer.dashboard', compact('sections', 'stats', 'recentTasks'));
    }
}
