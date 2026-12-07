<?php

namespace App\Http\Controllers;

use App\Services\LibraryAccess;
use App\Services\SchoolSubjectGroups;
use App\Services\StaffFunctions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffFunctionsController extends Controller
{

    private function actor(Request $request): int
    {
        abort_if($request->session()->has('portal_preview'),403);
        $access=app(LibraryAccess::class);
        $actor=$access->staffId($request);
        abort_unless($actor!==null,403);
        $access->requirePermission($request,'beheer.staff.manage');
        abort_unless(StaffFunctions::installed(),503,'Voer eerst de migratie voor personeelsfuncties uit.');
        return $actor;
    }

    public function index(Request $request)
    {
        $this->actor($request);
        $staff=SchoolSubjectGroups::staff(\App\Services\SchoolContext::id());
        $map=StaffFunctions::map(\App\Services\SchoolContext::id());
        $functionLabels=StaffFunctions::LABELS;
        $version=hash('sha256',json_encode($map,JSON_THROW_ON_ERROR));
        return response()->view('beheer.staff-functions',compact('staff','map','functionLabels','version'))->header('Cache-Control','private, no-store');
    }

    public function saveFunction(Request $request)
    {
        $actor=$this->actor($request);
        $data=$request->validate([
            'function'=>'required|in:'.implode(',',array_keys(StaffFunctions::LABELS)),
            'version'=>'required|string|size:64',
            'ids'=>'nullable|array|max:200','ids.*'=>'integer|distinct|min:1',
        ]);
        DB::transaction(function()use($actor,$data){
            // Serialise assignment edits within the school by locking its staff rows.
            DB::table('users')->where('schoolid',\App\Services\SchoolContext::id())->orderBy('id')->lockForUpdate()->get(['id']);
            $map=StaffFunctions::map(\App\Services\SchoolContext::id());
            if (!hash_equals(hash('sha256',json_encode($map,JSON_THROW_ON_ERROR)),$data['version'])) throw ValidationException::withMessages(['version'=>'De functies zijn gewijzigd. Vernieuw de pagina.']);
            $key=$data['function'];
            $staff=SchoolSubjectGroups::staff(\App\Services\SchoolContext::id());
            $ids=array_map('intval',$data['ids']??[]);
            foreach ($ids as $id) {
                if ((!$staff->has($id)||!SchoolSubjectGroups::active($staff->get($id))) && !in_array($id,$map[$key]??[],true)) throw ValidationException::withMessages(['ids'=>'Een nieuw gekozen personeelslid is niet actief of behoort niet tot deze school.']);
            }
            $q=DB::table('school_staff_functions')->where('school_id',\App\Services\SchoolContext::id())->where('function_key',$key);
            if ($ids) $q->whereNotIn('user_id',$ids);
            $q->delete();
            foreach ($ids as $id) DB::table('school_staff_functions')->insertOrIgnore(['school_id'=>\App\Services\SchoolContext::id(),'user_id'=>$id,'function_key'=>$key,'updated_by'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
        },3);
        return redirect()->route('beheer.staff-functions.index')->with('success',StaffFunctions::LABELS[$data['function']].': functietoewijzingen opgeslagen.');
    }

    public function edit(Request $request,int $staff)
    {
        $this->actor($request);
        $person=SchoolSubjectGroups::staff(\App\Services\SchoolContext::id())->get($staff);
        abort_unless($person,404);
        $functionLabels=StaffFunctions::LABELS;
        $selected=StaffFunctions::forUser(StaffFunctions::map(\App\Services\SchoolContext::id()),$staff);
        $version=StaffFunctions::fingerprint($selected);
        return response()->view('beheer.staff-functions-person',compact('person','functionLabels','selected','version'))->header('Cache-Control','private, no-store');
    }

    public function savePerson(Request $request,int $staff)
    {
        $actor=$this->actor($request);
        $data=$request->validate(['version'=>'required|string|size:64','functions'=>'nullable|array|max:30','functions.*'=>'distinct|in:'.implode(',',array_keys(StaffFunctions::LABELS))]);
        DB::transaction(function()use($staff,$actor,$data){
            DB::table('users')->where('schoolid',\App\Services\SchoolContext::id())->orderBy('id')->lockForUpdate()->get(['id']);
            $person=SchoolSubjectGroups::staff(\App\Services\SchoolContext::id())->get($staff);
            abort_unless($person,404);
            $current=StaffFunctions::forUser(StaffFunctions::map(\App\Services\SchoolContext::id()),$staff);
            if (!hash_equals(StaffFunctions::fingerprint($current),$data['version'])) throw ValidationException::withMessages(['version'=>'De functies zijn intussen gewijzigd. Vernieuw de pagina.']);
            $keys=$data['functions']??[];
            if (!SchoolSubjectGroups::active($person) && array_diff($keys,$current)) throw ValidationException::withMessages(['functions'=>'Aan een inactief account kunnen geen nieuwe functies worden toegekend.']);
            $q=DB::table('school_staff_functions')->where('school_id',\App\Services\SchoolContext::id())->where('user_id',$staff);
            if ($keys) $q->whereNotIn('function_key',$keys);
            $q->delete();
            foreach ($keys as $key) DB::table('school_staff_functions')->insertOrIgnore(['school_id'=>\App\Services\SchoolContext::id(),'user_id'=>$staff,'function_key'=>$key,'updated_by'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
        },3);
        return redirect()->route('beheer.staff-functions.edit',$staff)->with('success','Personeelsfuncties opgeslagen. De bestaande portaalrol en rechten zijn niet gewijzigd.');
    }
}
