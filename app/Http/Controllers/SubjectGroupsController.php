<?php

namespace App\Http\Controllers;

use App\Services\LibraryAccess;
use App\Services\SchoolSubjectGroups;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
        $groups=$installed?SchoolSubjectGroups::groups(self::SCHOOL):[];
        $data=$request->validate(['group'=>'nullable|string|max:100','new'=>'nullable|in:1']);
        $selected=$request->boolean('new')?null:($data['group']??array_key_first($groups));
        abort_if($selected!==null && !array_key_exists($selected,$groups),404);
        $subjects=$installed?SchoolSubjectGroups::catalog(self::SCHOOL,$groups):[];
        $version=SchoolSubjectGroups::fingerprint($groups);
        return response()->view('beheer.subject-groups',compact('installed','groups','selected','subjects','version'))->header('Cache-Control','private, no-store');
    }

    public function save(Request $request)
    {
        $actor=$this->actor($request);
        $data=$request->validate([
            'original'=>'nullable|string|max:100','name'=>'required|string|max:100','version'=>'required|string|size:64',
            'subjects'=>'nullable|array|max:500','subjects.*'=>'required|string|max:150',
            'extra_subjects'=>'nullable|string|max:8000',
        ]);
        $name=trim($data['name']);
        SchoolSubjectGroups::change(self::SCHOOL,$actor,$data['version'],function($current)use($data,$name){
            $catalog=[];
            foreach (SchoolSubjectGroups::catalog(self::SCHOOL,$current) as $subject) $catalog[SchoolSubjectGroups::key($subject)]=$subject;
            $chosen=[];
            foreach ($data['subjects']??[] as $subject) {
                $key=SchoolSubjectGroups::key($subject);
                if (!isset($catalog[$key])) throw ValidationException::withMessages(['subjects'=>'Een vak staat niet meer in de lijst. Vernieuw de pagina.']);
                $chosen[]=$catalog[$key];
            }
            foreach (preg_split('/[\r\n;]+/u',$data['extra_subjects']??'') as $subject) {
                if (trim($subject)!=='') $chosen[]=$catalog[SchoolSubjectGroups::key($subject)]??trim($subject);
            }
            if (count($chosen)>500) throw ValidationException::withMessages(['subjects'=>'Maximaal 500 vakken per vakgroep.']);
            return SchoolSubjectGroups::put($current,$data['original']??null,$name,$chosen);
        });
        return redirect()->route('beheer.subject-groups.index',['group'=>$name])->with('success','Vakgroep opgeslagen. EMA gebruikt deze indeling bij nieuwe indieningen.');
    }

    public function destroy(Request $request)
    {
        $actor=$this->actor($request);
        $data=$request->validate(['group'=>'required|string|max:100','version'=>'required|string|size:64','confirm'=>'accepted']);
        SchoolSubjectGroups::change(self::SCHOOL,$actor,$data['version'],function($current)use($data){
            if (!array_key_exists($data['group'],$current)) throw ValidationException::withMessages(['group'=>'Deze vakgroep bestaat niet meer.']);
            unset($current[$data['group']]);
            return $current;
        });
        return redirect()->route('beheer.subject-groups.index')->with('success','Vakgroep verwijderd. De vakken blijven beschikbaar vanuit de klaskoppelingen.');
    }
}
