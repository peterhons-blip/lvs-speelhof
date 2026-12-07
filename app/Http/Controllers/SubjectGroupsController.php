<?php

namespace App\Http\Controllers;

use App\Services\LibraryAccess;
use App\Services\SchoolSubjectGroups;
use App\Services\SubjectGroupRoster;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class SubjectGroupsController extends Controller
{
    private const SCHOOL=1;

    private function actor(Request $request): int
    {
        abort_if($request->session()->has('portal_preview'),403);
        $access=app(LibraryAccess::class);
        $actor=$access->staffId($request);
        abort_unless($actor!==null,403);
        $access->requirePermission($request,'beheer.subject_groups.manage');
        return $actor;
    }

    public function index(Request $request)
    {
        $this->actor($request);
        $installed=SchoolSubjectGroups::installed();
        $groups=SchoolSubjectGroups::groups(self::SCHOOL);
        $data=$request->validate(['group'=>'nullable|string|max:100','new'=>'nullable|in:1']);
        $selected=$request->boolean('new')?null:($data['group']??array_key_first($groups));
        abort_if($selected!==null && !array_key_exists($selected,$groups),404);
        $staff=$installed?SchoolSubjectGroups::staff(self::SCHOOL):collect();
        $version=SchoolSubjectGroups::fingerprint($groups);
        $functionMap=\App\Services\StaffFunctions::map(self::SCHOOL);
        $effectiveGroups=\App\Services\StaffFunctions::effectiveGroups($groups,$functionMap);
        return response()->view('beheer.subject-groups',compact('installed','groups','selected','staff','version','functionMap','effectiveGroups'))->header('Cache-Control','private, no-store');
    }

    public function save(Request $request)
    {
        $actor=$this->actor($request);
        $data=$request->validate([
            'original'=>'nullable|string|max:100','name'=>'required|string|max:100','version'=>'required|string|size:64',
            'members'=>'nullable|array|max:500','members.*'=>'integer|distinct|min:1',
            'responsible_id'=>'nullable|integer|min:1','responsible_role'=>'nullable|in:adjunct,tac,pedagogisch',
            'kind'=>'required|in:vakgroep,team','room'=>'nullable|string|max:100',
            'resolve_pending'=>'nullable|array|max:500','resolve_pending.*'=>'string|max:150',
        ]);
        $name=trim($data['name']);
        SchoolSubjectGroups::change(self::SCHOOL,$actor,$data['version'],function($current)use($data,$name){
            $staff=SchoolSubjectGroups::staff(self::SCHOOL);
            $original=$data['original']??null;
            $record=$current[$original]??SchoolSubjectGroups::blank();
            $members=array_map('intval',$data['members']??[]);
            // Retain already-linked inactive/removed IDs unless explicitly deselected.
            foreach ($members as $id) {
                if ((!$staff->has($id) || !SchoolSubjectGroups::active($staff->get($id))) && !in_array($id,array_map('intval',$record['members']??[]),true)) throw ValidationException::withMessages(['members'=>'Een gekozen personeelslid is niet meer actief of behoort niet tot deze school.']);
            }
            $responsible=empty($data['responsible_id'])?null:(int)$data['responsible_id'];
            if ($responsible!==null && (!$staff->has($responsible) || !SchoolSubjectGroups::active($staff->get($responsible))) && $responsible!==($record['responsible_id']??null)) throw ValidationException::withMessages(['responsible_id'=>'Kies een actief personeelslid als verantwoordelijke.']);
            $record=array_replace($record,[
                'members'=>$members,'responsible_id'=>$responsible,'responsible_role'=>$data['responsible_role']??'',
                'kind'=>$data['kind'],'room'=>$data['room']??'',
                'pending'=>array_values(array_diff($record['pending']??[],$data['resolve_pending']??[])),
            ]);
            return SchoolSubjectGroups::put($current,$original,$name,$record);
        });
        return redirect()->route('beheer.subject-groups.index',['group'=>$name])->with('success','Groep opgeslagen. EMA gebruikt de personeelsindeling bij nieuwe indieningen.');
    }

    public function assignResponsibleRoles(Request $request)
    {
        $actor=$this->actor($request);
        $data=$request->validate([
            'version'=>'required|string|size:64',
            'role_staff'=>'nullable|array:adjunct,tac,pedagogisch',
            'role_staff.*'=>'nullable|integer|min:1',
        ]);
        $selected=array_filter($data['role_staff']??[],fn($id)=>$id!==null && $id!=='');
        if (!$selected) throw ValidationException::withMessages(['role_staff'=>'Selecteer minstens één verantwoordelijke.']);
        $changed=0;
        SchoolSubjectGroups::change(self::SCHOOL,$actor,$data['version'],function($current)use($selected,&$changed){
            $changed=0;
            $staff=SchoolSubjectGroups::staff(self::SCHOOL);
            foreach ($selected as $id) {
                if (!$staff->has((int)$id) || !SchoolSubjectGroups::active($staff->get((int)$id))) throw ValidationException::withMessages(['role_staff'=>'Kies een actief personeelslid voor elke functie.']);
            }
            foreach ($current as &$group) {
                $role=$group['responsible_role']??'';
                if (($group['kind']??'vakgroep')!=='vakgroep' || !empty($group['responsible_id']) || !isset($selected[$role])) continue;
                $group['responsible_id']=(int)$selected[$role];
                $changed++;
            }
            unset($group);
            return $current;
        });
        return redirect()->route('beheer.subject-groups.index')->with('success',$changed.' vakgroepverantwoordelijken toegewezen. Bestaande toewijzingen blijven behouden.');
    }

    public function destroy(Request $request)
    {
        $actor=$this->actor($request);
        $data=$request->validate(['group'=>'required|string|max:100','version'=>'required|string|size:64','confirm'=>'accepted']);
        SchoolSubjectGroups::change(self::SCHOOL,$actor,$data['version'],function($current)use($data){
            if (!array_key_exists($data['group'],$current)) throw ValidationException::withMessages(['group'=>'Deze groep bestaat niet meer.']);
            unset($current[$data['group']]);
            return $current;
        });
        return redirect()->route('beheer.subject-groups.index')->with('success','Groep verwijderd. Personeelsaccounts en andere groepslidmaatschappen blijven behouden.');
    }

    public function previewImport(Request $request)
    {
        $actor=$this->actor($request);
        abort_unless(SchoolSubjectGroups::installed(),503);
        $data=$request->validate(['roster'=>'required|file|mimes:xlsx|max:2048']);
        try {
            $roster=SubjectGroupRoster::read($data['roster']->getRealPath());
        } catch (ValidationException $e) { throw $e; }
        catch (\Throwable) { throw ValidationException::withMessages(['roster'=>'Het Excel-overzicht kon niet worden gelezen. Controleer het bestand.']); }
        $token=Str::random(48);
        $request->session()->put('subject_group_import',[
            'token'=>$token,'actor'=>$actor,'expires'=>now()->addMinutes(30)->timestamp,
            'version'=>SchoolSubjectGroups::fingerprint(SchoolSubjectGroups::groups(self::SCHOOL)),'roster'=>$roster,
        ]);
        return redirect()->route('beheer.subject-groups.import.review');
    }

    public function reviewImport(Request $request)
    {
        $actor=$this->actor($request);
        $pending=$request->session()->get('subject_group_import');
        if (!is_array($pending) || $pending['actor']!==$actor || $pending['expires']<now()->timestamp) {
            $request->session()->forget('subject_group_import');
            return redirect()->route('beheer.subject-groups.index')->withErrors(['roster'=>'Import verlopen. Open het Excel-bestand opnieuw.']);
        }
        $roster=$pending['roster'];$token=$pending['token'];
        $staff=SchoolSubjectGroups::staff(self::SCHOOL);
        return response()->view('beheer.subject-groups-import',compact('roster','staff','token'))->header('Cache-Control','private, no-store');
    }

    public function applyImport(Request $request)
    {
        $actor=$this->actor($request);
        $data=$request->validate(['token'=>'required|string|size:48','confirm'=>'accepted','matches'=>'nullable|array|max:500','matches.*'=>'nullable|integer|min:0']);
        $pending=$request->session()->get('subject_group_import');
        abort_unless(is_array($pending) && $pending['actor']===$actor && $pending['expires']>=now()->timestamp && hash_equals($pending['token'],$data['token']),409,'Import verlopen. Open het Excel-bestand opnieuw.');
        $staff=SchoolSubjectGroups::staff(self::SCHOOL);
        $matches=$data['matches']??[];
        $limit=array_sum(array_map(fn($g)=>count($g['people']),$pending['roster']['groups']));
        foreach ($matches as $index=>$id) {
            if (!ctype_digit((string)$index) || (int)$index>=$limit || ((int)$id>0 && (!$staff->has((int)$id)||!SchoolSubjectGroups::active($staff->get((int)$id))))) throw ValidationException::withMessages(['matches'=>'Een geselecteerde koppeling is niet meer geldig. Start de import opnieuw.']);
        }
        SchoolSubjectGroups::change(self::SCHOOL,$actor,$pending['version'],fn($current)=>SubjectGroupRoster::merge($current,$pending['roster'],$matches));
        $request->session()->forget('subject_group_import');
        return redirect()->route('beheer.subject-groups.index')->with('success','Import verwerkt: '.count(array_filter($matches,fn($id)=>(int)$id>0)).' personeelsvermeldingen gekoppeld; niet-gekoppelde namen staan ter controle bij de groep.');
    }
}
