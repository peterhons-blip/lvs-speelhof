<?php

namespace App\Http\Controllers;

use App\Jobs\RunSmartschoolStudentSync;
use App\Services\LibraryAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SmartschoolStudentSyncController extends Controller
{
    public function index(Request $request, LibraryAccess $access): View
    {
        $access->requirePermission($request, 'beheer.student_sync.manage');
        $ready = Schema::hasTable('smartschool_sync_runs')
            && \App\Support\LegacyDatabaseSchema::hasColumn('leerlingen', 'scannable_code');

        $runs = $ready
            ? DB::table('smartschool_sync_runs')->where('school_id', \App\Services\SchoolContext::id())
                ->orderByDesc('id')->limit(12)->get()
                ->map(function ($run) {
                    $run->display_summary = $this->formatStudentSyncSummary($run->summary);
                    // Historical runs with only empty classes were incorrectly marked failed.
                    // Present them as completed without altering their audit records.
                    $onlyEmptyClasses = (bool) preg_match('/Processed=[1-9][0-9]*/', (string) $run->summary)
                        && (bool) preg_match('/failed_classes=0,\\s*empty_classes=[1-9][0-9]*/', (string) $run->summary)
                        && (bool) preg_match('/scancodes_conflicts=0/', (string) $run->summary);
                    $run->display_status = $run->status === 'failed' && $onlyEmptyClasses
                        ? 'completed' : $run->status;
                    $run->display_status_text = [
                        'waiting' => 'In wachtrij',
                        'running' => 'Bezig',
                        'completed' => 'Voltooid',
                        'warning' => 'Deels voltooid',
                        'failed' => 'Mislukt',
                    ][$run->display_status] ?? 'Onbekend';
                    return $run;
                })
            : collect();

        $pupils = DB::table('leerlingen')->where('schoolid', \App\Services\SchoolContext::id())->where('active', 1)->count();
        $codes = \App\Support\LegacyDatabaseSchema::hasColumn('leerlingen', 'scannable_code')
            ? DB::table('leerlingen')->where('schoolid', \App\Services\SchoolContext::id())->where('active', 1)
                ->whereNotNull('scannable_code')->count() : 0;

        return view('beheer.smartschool-sync', compact('ready', 'runs', 'pupils', 'codes'));
    }

    public function start(Request $request, LibraryAccess $access): RedirectResponse
    {
        if (!\App\Services\SchoolRelease::permits(\App\Services\SchoolContext::id(),'sync')) {
            return back()->withErrors(['sync'=>'Schakel synchronisaties in bij de schoolstatus in Platformbeheer.']);
        }
        $access->requirePermission($request, 'beheer.student_sync.manage');
        $data = $request->validate([
            'confirm_sync' => ['accepted'],
            'refresh_scancodes' => ['nullable', 'in:0,1'],
        ]);
        if (! Schema::hasTable('smartschool_sync_runs')
            || ! \App\Support\LegacyDatabaseSchema::hasColumn('leerlingen', 'scannable_code')) {
            return back()->withErrors(['sync' => 'De migraties voor QR-codes en sync-status zijn nog niet uitgevoerd.']);
        }

        // Serialize the active-run check and insert. Release before dispatching to a worker.
        $lock=\Illuminate\Support\Facades\Cache::lock('smartschool:sync-leerlingen:school:'.\App\Services\SchoolContext::id(),60);
        if (!$lock->get()) return back()->withErrors(['sync'=>'Er loopt al een synchronisatie voor deze school.']);
        try {
            $active = DB::table('smartschool_sync_runs')->where('school_id', \App\Services\SchoolContext::id())
                ->whereIn('status', ['waiting', 'running'])->exists();
            if ($active) return back()->withErrors(['sync' =>
                'Er staat al een handmatige synchronisatie gepland of deze is bezig.']);

            $id = DB::table('smartschool_sync_runs')->insertGetId([
                'school_id' => \App\Services\SchoolContext::id(),
                'requested_by' => $access->username($request),
                'status' => 'waiting',
                'refresh_scancodes' => (int) ($data['refresh_scancodes'] ?? 0),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } finally {
            $lock->release();
        }
        try {
            RunSmartschoolStudentSync::dispatch($id,\App\Services\SchoolContext::id());
        } catch (\Throwable $e) {
            DB::table('smartschool_sync_runs')->where('school_id',\App\Services\SchoolContext::id())->where('id', $id)->where('status','waiting')->update([
                'status' => 'failed', 'summary' => 'Kon opdracht niet in de wachtrij plaatsen.',
                'finished_at' => now(), 'updated_at' => now(),
            ]);
            \Illuminate\Support\Facades\Log::error('Leerlingensync in wachtrij plaatsen mislukt', [
                'run_id' => $id, 'exception'=>get_class($e),
            ]);
            return back()->withErrors(['sync' => 'Wachtrij niet beschikbaar. Controleer Laravel-log.']);
        }
        return redirect()->route('beheer.smartschool-sync.index')->with('success',
            'Synchronisatie aangevraagd. De Smartschool-syncworker verwerkt deze opdracht.');
    }
    private function formatStudentSyncSummary(?string $summary): string
    {
        if (! $summary) return 'Nog geen resultaat beschikbaar.';
        if (preg_match('/Processed=(\d+).*?created=(\d+).*?updated=(\d+).*?scancodes_updated=(\d+).*?scancodes_missing=(\d+).*?scancodes_conflicts=(\d+).*?failed_classes=(\d+).*?empty_classes=(\d+)/', $summary, $m)) {
            $parts = [
                "{$m[1]} leerlingen verwerkt", "{$m[2]} nieuw", "{$m[3]} bijgewerkt",
                "{$m[4]} QR-codes bijgewerkt"
            ];
            if ((int) $m[5] > 0) $parts[] = "{$m[5]} QR-codes ontbreken";
            if ((int) $m[6] > 0) $parts[] = "{$m[6]} codeconflicten";
            if ((int) $m[7] > 0) $parts[] = "{$m[7]} klassen niet opgehaald";
            if ((int) $m[8] > 0) $parts[] = "{$m[8]} lege klassen; deactivering overgeslagen";
            return implode(' · ', $parts).'.';
        }
        return 'Raadpleeg het technische log voor details.';
    }

}
