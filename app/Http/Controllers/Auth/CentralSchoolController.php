<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\CentralSchoolSession as Central;
use App\Services\LocalSchoolDemo;
use App\Services\PlatformLoginSettings;
use App\Services\SchoolPortalSettings;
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
        $preferred=(int)$request->query('school',0);
        $available=PlatformLoginSettings::choices();
        $schools=Central::choices($request)->filter(fn($school)=>$available->has($school->id))
            ->sortBy(fn($school)=>$school->id===$preferred?0:($school->current?1:($school->account?2:3)))
            ->values()->map(function($school){
                $school->brand=app(SchoolPortalSettings::class)->loginBranding($school->id);
                return $school;
            });
        $defaultSchool=PlatformLoginSettings::defaultSchool();
        return response()->view('auth.choose-school',compact('schools','preferred','defaultSchool'))->header('Cache-Control','private, no-store');
    }

    public function schoolLogin(Request $request,string $slug)
    {
        abort_unless(Central::enabled(),404);
        abort_if($request->session()->has('portal_preview'),403);
        $school=Central::bySlug($slug);
        abort_unless($school,404);
        $external=in_array($request->session()->get('ss_user.principal_type'),['leerling','coaccount'],true);
        return response()->view('auth.school-login',[
            'school'=>$school,'account'=>Central::account($request,$school->id),'external'=>$external,
            'loginBrand'=>app(\App\Services\SchoolPortalSettings::class)->loginBranding($school->id),
        ])->header('Cache-Control','private, no-store');
    }

    public function schoolLogo(string $slug)
    {
        abort_unless(Central::enabled(),404);
        $school=Central::bySlug($slug);
        abort_unless($school,404);
        return \App\Services\SchoolBrand::response($school->id);
    }

    public function select(Request $request,int $school)
    {
        $this->authorizeChoice($request);
        abort_unless(Central::school($school),404);
        if ($request->boolean('platform_management')) {
            abort_unless($school===1 && Central::canReturnToPlatform($request),403);
            $target=(int)$request->session()->get('ss_user.school_id');
            $destination=$request->input('platform_destination','index');
            abort_unless(in_array($destination,['index','smartschool','smtp','report'],true),422);
            if (\App\Services\SchoolContext::platformActor($request,app(\App\Services\LibraryAccess::class))===null) {
                abort_unless(Central::switchTo($request,1),403);
            }
            return match($destination) {
                'smartschool','smtp'=>redirect()->route('platform.connections',[$target,$destination]),
                'report'=>redirect()->route('platform.schools.edit',$target)->withFragment('rapportage'),
                default=>redirect()->route('platform.schools.index'),
            };
        }
        $demoRole=$request->input('as','colleague');
        abort_unless(is_string($demoRole) && in_array($demoRole,['colleague','ict','teacher'],true),422);
        if (!$request->boolean('reauth') && Central::switchTo($request,$school)) {
            return redirect(Central::destination($request,$school));
        }
        abort_if($request->boolean('linked_switch'),403,'De koppeling is niet meer beschikbaar.');
        Central::begin($request,$school,$demoRole);
        return redirect()->route(LocalSchoolDemo::enabled()?'central.demo.login':'login');
    }
}
