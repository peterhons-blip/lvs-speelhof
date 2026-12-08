<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\CentralSchoolSession as Central;
use App\Services\LocalSchoolDemo;
use Illuminate\Http\Request;

final class CentralSchoolController extends Controller
{
    private function authorizeChoice(Request $request): void
    {
        abort_unless(Central::enabled(),404);
        abort_if($request->session()->has('portal_preview')
            || in_array($request->session()->get('ss_user.principal_type'),['leerling','coaccount'],true),403);
    }

    public function index(Request $request)
    {
        $this->authorizeChoice($request);
        return response()->view('auth.choose-school',[
            'schools'=>Central::choices($request),'preferred'=>(int)$request->query('school',0),
        ])->header('Cache-Control','private, no-store');
    }

    public function select(Request $request,int $school)
    {
        $this->authorizeChoice($request);
        abort_unless(Central::school($school),404);
        $demoRole=$request->input('as','colleague');
        abort_unless(is_string($demoRole) && in_array($demoRole,['colleague','ict','teacher'],true),422);
        if (!$request->boolean('reauth') && Central::switchTo($request,$school)) {
            return redirect(Central::destination($request,$school));
        }
        Central::begin($request,$school,$demoRole);
        return redirect()->route(LocalSchoolDemo::enabled()?'central.demo.login':'login');
    }
}
