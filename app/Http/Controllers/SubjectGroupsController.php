<?php

namespace App\Http\Controllers;

use App\Services\LibraryAccess;
use App\Services\SchoolSubjectGroups;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SubjectGroupsController extends Controller
{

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
        $groups=SchoolSubjectGroups::groups(\App\Services\SchoolContext::id());
        $data=$request->validate(['group'=>'nullable|string|max:100','new'=>'nullable|in:1','tab'=>'nullable|in:groups,responsibles']);
        $tab=$data['tab']??'groups';
        $editing=$tab==='groups' && ($request->boolean('new') || !empty($data['group']));
        $selected=$editing && !$request->boolean('new')?($data['group']??null):null;
        abort_if($selected!==null && !array_key_exists($selected,$groups),404);
        $staff=$installed?SchoolSubjectGroups::staff(\App\Services\SchoolContext::id()):collect();
        $version=SchoolSubjectGroups::fingerprint($groups);
        $functionMap=\App\Services\StaffFunctions::map(\App\Services\SchoolContext::id());
        $effectiveGroups=\App\Services\StaffFunctions::effectiveGroups($groups,$functionMap);
        return response()->view('beheer.subject-groups',compact('installed','groups','selected','staff','version','functionMap','effectiveGroups','tab','editing'))->header('Cache-Control','private, no-store');
    }

    public function save(Request $request)
    {
        $actor=$this->actor($request);
        $data=$request->validate([
            'original'=>'nullable|string|max:100','name'=>'required|string|max:100','version'=>'required|string|size:64',
            'members'=>'nullable|array|max:500','members.*'=>'integer|distinct|min:1',
            'leader_id'=>'present|nullable|integer|min:1','responsible_id'=>'nullable|integer|min:1','responsible_role'=>'nullable|in:adjunct,tac,pedagogisch',
            'kind'=>'required|in:vakgroep,team','room'=>'nullable|string|max:100',
            'resolve_pending'=>'nullable|array|max:500','resolve_pending.*'=>'string|max:150',
        ]);
        $name=trim($data['name']);
        SchoolSubjectGroups::change(\App\Services\SchoolContext::id(),$actor,$data['version'],function($current)use($data,$name){
            $staff=SchoolSubjectGroups::staff(\App\Services\SchoolContext::id());
            $original=$data['original']??null;
            $record=$current[$original]??SchoolSubjectGroups::blank();
            $members=array_map('intval',$data['members']??[]);
            // Retain already-linked inactive/removed IDs unless explicitly deselected.
            foreach ($members as $id) {
                if ((!$staff->has($id) || !SchoolSubjectGroups::active($staff->get($id))) && !in_array($id,array_map('intval',$record['members']??[]),true)) throw ValidationException::withMessages(['members'=>'Een gekozen personeelslid is niet meer actief of behoort niet tot deze school.']);
            }
            $leader=empty($data['leader_id'])?null:(int)$data['leader_id'];
            if ($leader!==null && (!$staff->has($leader) || !SchoolSubjectGroups::active($staff->get($leader))) && $leader!==(int)($record['leader_id']??0)) throw ValidationException::withMessages(['leader_id'=>'Kies een actief personeelslid van deze school als vakgroepverantwoordelijke.']);
            $responsible=empty($data['responsible_id'])?null:(int)$data['responsible_id'];
            if ($responsible!==null && (!$staff->has($responsible) || !SchoolSubjectGroups::active($staff->get($responsible))) && $responsible!==($record['responsible_id']??null)) throw ValidationException::withMessages(['responsible_id'=>'Kies een actief personeelslid als verantwoordelijke.']);
            $record=array_replace($record,[
                'members'=>$members,'leader_id'=>$leader,'responsible_id'=>$responsible,'responsible_role'=>$data['responsible_role']??'',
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
        SchoolSubjectGroups::change(\App\Services\SchoolContext::id(),$actor,$data['version'],function($current)use($selected,&$changed){
            $changed=0;
            $staff=SchoolSubjectGroups::staff(\App\Services\SchoolContext::id());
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
        return redirect()->route('beheer.subject-groups.index',['tab'=>'responsibles'])->with('success',$changed.' EMA-goedkeuringsverantwoordelijken toegewezen. Bestaande toewijzingen blijven behouden.');
    }

    public function destroy(Request $request)
    {
        $actor=$this->actor($request);
        $data=$request->validate(['group'=>'required|string|max:100','version'=>'required|string|size:64','confirm'=>'accepted']);
        SchoolSubjectGroups::change(\App\Services\SchoolContext::id(),$actor,$data['version'],function($current)use($data){
            if (!array_key_exists($data['group'],$current)) throw ValidationException::withMessages(['group'=>'Deze groep bestaat niet meer.']);
            unset($current[$data['group']]);
            return $current;
        });
        return redirect()->route('beheer.subject-groups.index')->with('success','Groep verwijderd. Personeelsaccounts en andere groepslidmaatschappen blijven behouden.');
    }

}
