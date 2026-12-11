<?php

namespace App\Http\Controllers;

use App\Jobs\RunSmartschoolStaffSync;
use App\Services\LibraryAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SmartschoolStaffSyncController extends Controller
{
    public function index(Request $request, LibraryAccess $access): View
    {
        $access->requirePermission($request, 'beheer.staff_sync.manage');
        $ready = Schema::hasTable('smartschool_staff_memberships')
            && Schema::hasTable('smartschool_staff_sync_runs')
            && DB::table('groups')->where('groupname', 'administratie')->exists()
            && \App\Support\LegacyDatabaseSchema::hasColumn('users', 'smartschool_active');
        $runs = $ready ? DB::table('smartschool_staff_sync_runs')
            ->where('school_id', \App\Services\SchoolContext::id())->orderByDesc('id')->limit(15)->get() : collect();
        $sourcesReady=\App\Services\StaffSyncSources::ready();
        $sourceRow=\App\Services\StaffSyncSources::row();
        try { $activeGroups=app(\App\Services\SchoolPortalSettings::class)->sync()['groups']; }
        catch (\RuntimeException) { $activeGroups=[]; }
        $pendingGroups=\App\Services\StaffSyncSources::pending();
        $previewReady=$pendingGroups && $sourceRow?->preview_hash===\App\Services\StaffSyncSources::hash($pendingGroups);
        return view('beheer.staff-sync', compact('ready', 'runs','sourcesReady','sourceRow','activeGroups','pendingGroups','previewReady'));
    }

    public function settings(Request $request, LibraryAccess $access): RedirectResponse
    {
        $access->requirePermission($request,'beheer.staff_sync.manage');
        $school=\App\Services\SchoolContext::id();
        abort_unless(\App\Services\SchoolContext::canRunSchool($school) && \App\Services\StaffSyncSources::ready(),403);
        $data=$request->validate(['action'=>'required|in:stage,activate,preview','groups'=>'required_if:action,stage|array|max:20','groups.*.name'=>'required|string|max:200','groups.*.role'=>'required|in:leerkracht,administratie','confirm_activation'=>'exclude_unless:action,activate|required|accepted']);
        $lock=\Illuminate\Support\Facades\Cache::lock('smartschool:sync-personeel:'.$school,1200);
        if (!$lock->get()) return back()->withErrors(['sync'=>'Er loopt al een personeelssynchronisatie.']);
        try {
            if ($data['action']==='stage') {
                \App\Services\StaffSyncSources::stage(\App\Services\StaffSyncSources::normalize($data['groups']));
                return back()->with('success','Voorstel opgeslagen. De nachtelijke synchronisatie blijft ongewijzigd.');
            }
            if ($data['action']==='activate') {
                if (!\App\Services\StaffSyncSources::activate()) return back()->withErrors(['sync'=>'Voer eerst een geslaagde preview van dit voorstel uit.']);
                return back()->with('success','Nieuwe groepen actief vanaf de volgende normale synchronisatie.');
            }
            if (!\App\Services\StaffSyncSources::pending()) return back()->withErrors(['sync'=>'Sla eerst een voorstel op.']);
            // Queue the read-only preview; never hold the command lock while dispatching.
            if (DB::table('smartschool_staff_sync_runs')->where('school_id',$school)->whereIn('status',['waiting','running'])->exists()) return back()->withErrors(['sync'=>'Er loopt al een synchronisatie.']);
            $id=DB::table('smartschool_staff_sync_runs')->insertGetId([
                'school_id'=>$school,'requested_by'=>$access->username($request),'status'=>'waiting',
                'apply_changes'=>0,'summary'=>'Voorstelpreview','created_at'=>now(),'updated_at'=>now(),
            ]);
        } finally { $lock->release(); }
        try { RunSmartschoolStaffSync::dispatch($id,$school,true); }
        catch (\Throwable) {
            DB::table('smartschool_staff_sync_runs')->where('school_id',$school)->where('id',$id)->update(['status'=>'failed','summary'=>'Wachtrij niet beschikbaar.','finished_at'=>now(),'updated_at'=>now()]);
            return back()->withErrors(['sync'=>'Wachtrij niet beschikbaar.']);
        }
        return back()->with('success','Preview van voorgestelde groepen aangevraagd.');
    }

    public function start(Request $request, LibraryAccess $access): RedirectResponse
    {
        $access->requirePermission($request, 'beheer.staff_sync.manage');
        $data = $request->validate([
            'confirm_sync' => ['accepted'],
            'apply_changes' => ['nullable', 'in:1'],
        ]);
        if (! Schema::hasTable('smartschool_staff_memberships')
            || ! Schema::hasTable('smartschool_staff_sync_runs')
            || ! \App\Support\LegacyDatabaseSchema::hasColumn('users', 'smartschool_active')) {
            return back()->withErrors(['sync' => 'Voer eerst de migratie voor personeelssynchronisatie uit.']);
        }
        if (DB::table('smartschool_staff_sync_runs')->where('school_id', \App\Services\SchoolContext::id())
            ->whereIn('status', ['waiting', 'running'])->exists()) {
            return back()->withErrors(['sync' => 'Er loopt al een personeelssynchronisatie.']);
        }

        $id = DB::table('smartschool_staff_sync_runs')->insertGetId([
            'school_id' => \App\Services\SchoolContext::id(),
            'requested_by' => $access->username($request),
            'status' => 'waiting',
            'apply_changes' => (int) ($data['apply_changes'] ?? 0),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            RunSmartschoolStaffSync::dispatch($id,\App\Services\SchoolContext::id());
        } catch (\Throwable $e) {
            DB::table('smartschool_staff_sync_runs')->where('school_id',\App\Services\SchoolContext::id())->where('id', $id)->update([
                'status' => 'failed', 'summary' => 'Wachtrij niet beschikbaar.',
                'finished_at' => now(), 'updated_at' => now(),
            ]);
            Log::error('Personeelssync kon niet in wachtrij geplaatst worden', [
                'run_id' => $id, 'error' => $e->getMessage(),
            ]);
            return back()->withErrors(['sync' => 'Wachtrij niet beschikbaar.']);
        }

        return redirect()->route('beheer.staff-sync.index')->with('success',
            ($data['apply_changes'] ?? false) ? 'Personeelssynchronisatie aangevraagd.' : 'Veilige preview aangevraagd.');
    }
}
