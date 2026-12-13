<?php
namespace App\Http\Controllers;

use App\Services\{AdStudentPreview,LibraryAccess,SchoolContext,LocalSchoolDemo};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema,Crypt};

final class AdStudentController extends Controller
{
    private function authorizeAd(Request $request, LibraryAccess $access): void
    {
        $access->requirePermission($request,'beheer.ad.manage');
        abort_unless(SchoolContext::id()===1 && !session()->has('portal_preview') && !LocalSchoolDemo::enabled(),403);
    }
    private function settings(): array
    {
        $row=DB::table('ad_sync_settings')->where('school_id',1)->first();
        return [array_replace(AdStudentPreview::defaults(),$row?json_decode($row->configuration,true,512,JSON_THROW_ON_ERROR):[]), (bool)$row?->initial_password];
    }
    public function index(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        $ready=Schema::hasTable('ad_sync_settings');
        [$config,$passwordSet]=$ready?$this->settings():[AdStudentPreview::defaults(),false];
        return view('beheer.ad-students',compact('ready','config','passwordSet')+['report'=>null]);
    }
    public function save(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless(Schema::hasTable('ad_sync_settings'),503);
        $password=$request->input('initial_password');
        $request->request->remove('initial_password');
        if ($password!==null && $password!=='' && (!is_string($password) || strlen($password)<12 || strlen($password)>128)) return back()->withErrors(['initial_password'=>'Gebruik minstens 12 en maximaal 128 tekens.']);
        $data=$request->validate([
            'server'=>'required|string|max:253|regex:/^[a-zA-Z0-9.-]+$/D',
            'domain'=>'required|string|max:253|regex:/^[a-zA-Z0-9.-]+$/D',
            'student_ou'=>'required|string|max:500','group_ou'=>'required|string|max:500',
            'upn_suffix'=>'required|string|max:253|regex:/^[a-zA-Z0-9.-]+$/D',
            'class_map'=>'nullable|string|max:20000',
            'change_password'=>'nullable|in:1',
        ]);
        $config=collect($data)->except(['initial_password','class_map','change_password'])->all();
        $config['change_password']=$request->boolean('change_password');
        $map=json_decode($data['class_map']??'{}',true);
        if (!is_array($map)) return back()->withErrors(['class_map'=>'Gebruik een geldig JSON-object.']);
        foreach($map as $class=>$mapping) {
            if (!is_string($class) || !is_array($mapping) || !isset($mapping['ou'],$mapping['group']) || !is_string($mapping['ou']) || !is_string($mapping['group']) || !str_ends_with(mb_strtolower($mapping['ou']),','.mb_strtolower($config['student_ou']))) return back()->withErrors(['class_map'=>'Elke klaskoppeling vereist een OU binnen de leerlingen-OU en een groepsnaam.']);
        }
        $config['class_map']=$map;
        $fields=['configuration'=>json_encode($config,JSON_THROW_ON_ERROR),'updated_at'=>now()];
        if (is_string($password) && $password!=='') $fields['initial_password']=Crypt::encryptString($password);
        DB::table('ad_sync_settings')->updateOrInsert(['school_id'=>1],$fields);
        return back()->with('success','Instellingen opgeslagen. AD blijft uitsluitend lezen.');
    }
    public function preview(Request $request,LibraryAccess $access)
    {
        $this->authorizeAd($request,$access);
        abort_unless(Schema::hasTable('ad_sync_settings'),503);
        [$config,$passwordSet]=$this->settings();$ready=true;
        try { $report=AdStudentPreview::compare($config); }
        catch (\Throwable $e) { return back()->withErrors(['ad'=>'AD-controle mislukt. Controleer Windows, RSAT, DNS, OU-paden en leesrechten.']); }
        return response()->view('beheer.ad-students',compact('ready','config','passwordSet','report'))->header('Cache-Control','no-store');
    }
}
