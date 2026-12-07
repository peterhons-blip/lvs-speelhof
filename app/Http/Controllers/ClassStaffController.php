<?php
namespace App\Http\Controllers;

use App\Services\ClassStaffLinks;
use App\Services\LibraryAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ClassStaffController extends Controller
{
    private function authorizeManager(Request $request,LibraryAccess $access): void
    {
        $access->requirePermission($request,'beheer.classes.manage');
        abort_unless($access->staffId($request),403);
    }

    public function index(Request $request,LibraryAccess $access,ClassStaffLinks $links)
    {
        $this->authorizeManager($request,$access);
        $classes=$links->classes();
        $year=ClassStaffLinks::year();
        $members=DB::table('class_staff_links as l')->join('users as u','u.id','=','l.user_id')
            ->where('l.school_id',\App\Services\SchoolContext::id())->where('l.school_year',$year)->where('u.schoolid',\App\Services\SchoolContext::id())
            ->select('l.class_id','l.kind','l.courses','u.smartschool_gebruikersnaam','u.voornaam','u.name')->orderBy('u.name')->orderBy('u.voornaam')->get()
            ->map(function($member){
                $member->display_name=trim(trim((string)$member->voornaam).' '.trim((string)$member->name)) ?: $member->smartschool_gebruikersnaam;
                return $member;
            })->groupBy('class_id');
        $counts=DB::table('leerlingen')->where('schoolid',\App\Services\SchoolContext::id())->where('active',1)->selectRaw('klasid,count(*) as total')->groupBy('klasid')->pluck('total','klasid');
        return view('beheer.classes.index',compact('classes','year','members','counts'));
    }

    public function students(Request $request,LibraryAccess $access,int $class)
    {
        $this->authorizeManager($request,$access);
        abort_unless(DB::table('klassen')->where('schoolid',\App\Services\SchoolContext::id())->where('id',$class)->exists(),404);
        $students=DB::table('leerlingen')->where('schoolid',\App\Services\SchoolContext::id())->where('klasid',$class)->where('active',1)
            ->orderBy('naam')->orderBy('voornaam')->orderBy('id')->get(['id','naam','voornaam']);
        return response()->view('beheer.classes.students',['students'=>$students,'canOpen'=>$access->has($request,'beheer.students.manage'),'canLvs'=>$access->has($request,'lvs.view')])->header('Cache-Control','private, no-store');
    }

    public function preview(Request $request,LibraryAccess $access,ClassStaffLinks $links)
    {
        $this->authorizeManager($request,$access);
        $request->validate(['kind'=>'required|in:teacher,mentor_smartschool']);
        $kind=$request->input('kind');
        try {
            if($kind==='mentor_smartschool'){
                $preview=$links->smartschoolMentorPreview();
            }else{
                $preview=$links->teacherPreview();
            }
        }catch(\Throwable $e){
            report($e);
            return back()->withErrors(['preview'=>'Smartschool-preview mislukt. Er zijn geen wijzigingen uitgevoerd.']);
        }
        $names=DB::table('users')->where('schoolid',\App\Services\SchoolContext::id())->whereIn('id',array_unique(array_column($preview['rows'],'user_id')))->get(['id','voornaam','name'])->keyBy('id');
        foreach($preview['rows'] as &$row){
            $person=$names->get($row['user_id']);
            $row['display_name']=$person ? (trim(trim((string)$person->voornaam).' '.trim((string)$person->name)) ?: $row['username']) : $row['username'];
            $row['sort_name']=$person ? trim((string)$person->name).' '.trim((string)$person->voornaam) : $row['username'];
        }
        unset($row);
        $token=Str::random(48);
        Cache::put('class-staff-preview:'.\App\Services\SchoolContext::id().':'.$token,['school_id'=>\App\Services\SchoolContext::id(),'actor'=>$access->staffId($request),'year'=>ClassStaffLinks::year(),'kind'=>$kind,'preview'=>$preview],now()->addMinutes(15));
        return view('beheer.classes.preview',compact('preview','token','kind'));
    }

    public function apply(Request $request,LibraryAccess $access,ClassStaffLinks $links)
    {
        $this->authorizeManager($request,$access);
        $request->validate(['token'=>'required|string|size:48']);
        $key='class-staff-preview:'.\App\Services\SchoolContext::id().':'.$request->input('token');
        $lock=Cache::lock('class-staff-apply:'.\App\Services\SchoolContext::id(),1800);
        if(!$lock->get())return back()->withErrors(['preview'=>'Er loopt al een import.']);
        try{
            $record=Cache::get($key);
            abort_unless($record && ($record['school_id']??null)===\App\Services\SchoolContext::id() && $record['actor']===$access->staffId($request) && $record['year']===ClassStaffLinks::year(),403);
            try{$count=$links->apply($record['preview'],$record['kind'],$record['kind']==='teacher');}
            catch(\RuntimeException $e){return redirect()->route('beheer.classes.index')->withErrors(['preview'=>$e->getMessage()]);}
            Cache::forget($key);
            \Illuminate\Support\Facades\Log::info('Class staff links imported',['actor'=>$access->username($request),'kind'=>$record['kind'],'count'=>$count]);
            return redirect()->route('beheer.classes.index')->with('success',$count.' koppelingen verwerkt.');
        }finally{$lock->release();}
    }
}
