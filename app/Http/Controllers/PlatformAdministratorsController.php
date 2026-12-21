<?php

namespace App\Http\Controllers;

use App\Services\{LibraryAccess,LocalSchoolDemo,PlatformAdministrators,SchoolContext};
use Illuminate\Http\Request;

final class PlatformAdministratorsController extends Controller
{
    public function index(Request $request,LibraryAccess $access)
    {
        $actor=SchoolContext::platformActor($request,$access);
        abort_unless($actor!==null && !LocalSchoolDemo::enabled(),403);
        $ready=PlatformAdministrators::ready();
        $data=$ready?PlatformAdministrators::overview():['admins'=>collect(),'candidates'=>collect(),'history'=>collect()];
        return response()->view('platform.administrators',$data+compact('actor','ready'))->header('Cache-Control','private, no-store');
    }

    public function update(Request $request,LibraryAccess $access)
    {
        $actor=SchoolContext::platformActor($request,$access);
        abort_unless($actor!==null && !LocalSchoolDemo::enabled(),403);
        $data=$request->validate([
            'operation'=>'required|in:grant,revoke',
            'selection'=>['required_if:operation,grant','nullable','string','regex:/^[1-9][0-9]*:[a-f0-9]{64}$/D'],
            'staff_id'=>'required_if:operation,revoke|nullable|integer|min:1',
            'confirmed'=>'required|accepted',
        ]);
        PlatformAdministrators::change($request,$access,$actor,$data);
        return redirect()->route('platform.admins.index')->with('success',$data['operation']==='grant'?'Platformbeheerrechten toegekend.':'Platformbeheerrechten ingetrokken.');
    }
}
