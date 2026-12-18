<?php

namespace App\Http\Controllers;

use App\Jobs\RunSmartschoolStaffSync;
use App\Services\LibraryAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SmartschoolStaffSyncController extends Controller
{
    // These limits are charged only after permission and campus resolution.
    // Separate keys prevent unrelated routes or another campus consuming the budget.
    private function retryAfter(int $school, string $action, int $maximum): ?int
    {
        $key = 'staff-sync:'.$school.':'.$action;
        return RateLimiter::hit($key, 60) > $maximum
            ? max(1, RateLimiter::availableIn($key))
            : null;
    }

    private function limitMessage(int $seconds): string
    {
        return "Te veel aanvragen voor de personeelssynchronisatie. Probeer opnieuw over $seconds seconden.";
    }

    private function limitRedirect(int $seconds): RedirectResponse
    {
        return redirect()->route('beheer.staff-sync.index')
            ->withErrors(['sync'=>$this->limitMessage($seconds)]);
    }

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

    public function directory(Request $request, LibraryAccess $access): \Illuminate\Http\JsonResponse
    {
        $access->requirePermission($request,'beheer.staff_sync.manage');
        $schoolId=\App\Services\SchoolContext::id();
        abort_unless(\App\Services\SchoolContext::canRunSchool($schoolId),403);
        if (($seconds=$this->retryAfter($schoolId,'directory',20))!==null) {
            return response()->json(['message'=>$this->limitMessage($seconds)],429)->header('Retry-After',(string)$seconds);
        }
        $data=$request->validate(['group'=>'nullable|string|max:200']);
        try {
            $school=\App\Models\School::findOrFail($schoolId);
            $connection=app(\App\Services\SchoolPortalSettings::class)->syncSoap($school);
            $soap=new \App\Services\SmartschoolSoap($connection['wsdl'],$connection['accesscode']);
            $groups=$soap->getAllGroupsAndClasses();
            if (!$groups) return response()->json(['message'=>'Smartschool gaf geen groepslijst terug.'],422);
            if (!empty($data['group'])) {
                $code=$data['group'];
                if (!array_key_exists($code,$groups)) return response()->json(['message'=>'Deze groepscode is niet beschikbaar via Smartschool.'],422);
                $rows=$soap->getAllAccountsExtended($code,true);
                if (!array_is_list($rows)) return response()->json(['message'=>'Smartschool gaf geen geldige accountlijst terug.'],422);
                $members=[];$students=0;$technical=0;
                $excluded=app(\App\Services\SchoolPortalSettings::class)->sync()['service_accounts'];
                foreach ($rows as $row) {
                    if (!is_array($row)) return response()->json(['message'=>'Ongeldig accountrecord ontvangen.'],422);
                    $role=trim((string)($row['basisrol']??''));
                    if (in_array(mb_strtolower($role),['1','leerling','student'],true)) { $students++; continue; }
                    $username=mb_strtolower(trim((string)($row['gebruikersnaam']??'')));
                    if (in_array($username,$excluded,true)) { $technical++; continue; }
                    if ($username==='') continue;
                    $members[$username]=['name'=>trim(($row['voornaam']??'').' '.($row['naam']??'')),'username'=>$username,'role'=>$role];
                }
                $members=array_values($members);
                usort($members,fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));
                return response()->json(['members'=>$members,'students'=>$students,'technical'=>$technical,'total'=>count($rows)])->header('Cache-Control','no-store');
            }
            asort($groups,SORT_NATURAL|SORT_FLAG_CASE);
            return response()->json(['groups'=>collect($groups)->map(fn($name,$code)=>['code'=>(string)$code,'name'=>$name])->values()])->header('Cache-Control','no-store');
        } catch (\Throwable $e) {
            Log::warning('Smartschool groepsopvraag mislukt',['school_id'=>$schoolId,'exception'=>get_class($e)]);
            return response()->json(['message'=>'Smartschool kon de gevraagde groepsgegevens niet teruggeven. Controleer de webservice en groepscode.'],422);
        }
    }

    public function settings(Request $request, LibraryAccess $access): RedirectResponse
    {
        $access->requirePermission($request,'beheer.staff_sync.manage');
        $school=\App\Services\SchoolContext::id();
        abort_unless(\App\Services\SchoolRelease::permits($school,'sync') && \App\Services\StaffSyncSources::ready(),403);
        if (($seconds=$this->retryAfter($school,'settings',10))!==null) return $this->limitRedirect($seconds);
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
            DB::table('smartschool_staff_sync_runs')->where('school_id',$school)->where('id',$id)->where('status','waiting')->update(['status'=>'failed','summary'=>'Wachtrij niet beschikbaar.','finished_at'=>now(),'updated_at'=>now()]);
            return back()->withErrors(['sync'=>'Wachtrij niet beschikbaar.']);
        }
        return back()->with('success','Preview van voorgestelde groepen aangevraagd.');
    }

    public function start(Request $request, LibraryAccess $access): RedirectResponse
    {
        $access->requirePermission($request, 'beheer.staff_sync.manage');
        $school=\App\Services\SchoolContext::id();
        if (!\App\Services\SchoolRelease::permits($school,'sync')) {
            return back()->withErrors(['sync'=>'Schakel synchronisaties in bij de schoolstatus in Platformbeheer.']);
        }
        if (($seconds=$this->retryAfter($school,'start',10))!==null) return $this->limitRedirect($seconds);
        $data = $request->validate([
            'confirm_sync' => ['accepted'],
            'apply_changes' => ['nullable', 'in:1'],
        ]);
        if (! Schema::hasTable('smartschool_staff_memberships')
            || ! Schema::hasTable('smartschool_staff_sync_runs')
            || ! \App\Support\LegacyDatabaseSchema::hasColumn('users', 'smartschool_active')) {
            return back()->withErrors(['sync' => 'Voer eerst de migratie voor personeelssynchronisatie uit.']);
        }
        // Serialize the active-run check and insert. Release before dispatching to a worker.
        $lock=\Illuminate\Support\Facades\Cache::lock('smartschool:sync-personeel:'.$school,60);
        if (!$lock->get()) return back()->withErrors(['sync'=>'Er loopt al een synchronisatie voor deze school.']);
        try {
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
        } finally {
            $lock->release();
        }
        try {
            RunSmartschoolStaffSync::dispatch($id,\App\Services\SchoolContext::id());
        } catch (\Throwable $e) {
            DB::table('smartschool_staff_sync_runs')->where('school_id',\App\Services\SchoolContext::id())->where('id', $id)->where('status','waiting')->update([
                'status' => 'failed', 'summary' => 'Wachtrij niet beschikbaar.',
                'finished_at' => now(), 'updated_at' => now(),
            ]);
            Log::error('Personeelssync kon niet in wachtrij geplaatst worden', [
                'run_id' => $id, 'exception'=>get_class($e),
            ]);
            return back()->withErrors(['sync' => 'Wachtrij niet beschikbaar.']);
        }

        return redirect()->route('beheer.staff-sync.index')->with('success',
            ($data['apply_changes'] ?? false) ? 'Personeelssynchronisatie aangevraagd.' : 'Veilige preview aangevraagd.');
    }
}
