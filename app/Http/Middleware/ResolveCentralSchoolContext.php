<?php

namespace App\Http\Middleware;

use App\Services\CentralSchoolSession as Central;
use App\Services\LocalSchoolDemo;
use App\Services\SchoolContext;
use Closure;
use Illuminate\Http\Request;

final class ResolveCentralSchoolContext
{
    public function handle(Request $request,Closure $next)
    {
        if (!Central::enabled()) return $next($request);
        abort_unless(Central::acceptsRequest($request),404);
        if (LocalSchoolDemo::enabled()) {
            abort_unless(in_array($request->server('REMOTE_ADDR'),['127.0.0.1','::1'],true)
                && LocalSchoolDemo::safeDatabase() && Central::school(1),404);
        }
        $session=$request->session();
        $identity=$session->get('ss_user');
        $school=1;
        if ($identity!==null) {
            $valid=is_array($identity) && Central::validIdentity($identity);
            if ($valid && $identity['principal_type']==='staff') {
                $identity=Central::verifiedStaff($identity);
                $valid=$identity!==null;
            }
            if (!$valid) {
                $session->invalidate();
                $session->regenerateToken();
                return redirect()->route('home')->with('error','Meld je opnieuw aan bij je school.');
            }
            $school=$identity['school_id'];
            $session->put('ss_user',$identity);
        } elseif ($request->routeIs('login','smartschool.callback','central.demo.login')) {
            $pending=$session->get(Central::PENDING);
            if (is_int($pending) && Central::school($pending)) $school=$pending;
        }
        app(SchoolContext::class)->bind($school);
        // A stale tab must never submit a form using the newly selected school's
        // cookie token. Require the page's explicit CSRF token on all writes.
        if (!$request->isMethodSafe()) {
            $token=$request->request->get('_token')?:$request->header('X-CSRF-TOKEN');
            if ($request->isJson()) $token=$request->json('_token')?:$request->header('X-CSRF-TOKEN');
            abort_unless(is_string($token) && is_string($session->token()) && hash_equals($session->token(),$token),419);
        }
        // Canonical cross-school notification links require the intended school.
        // Query parameters are a hint, never a grant or school context.
        if ($request->query->has('portal_school')) {
            $target=filter_var($request->query('portal_school'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            abort_unless($target && Central::school($target),404);
            if (!$identity || $school!==$target) {
                abort_unless($request->isMethodSafe(),409);
                Central::setIntent($request,$target);
                return redirect()->route('central.schools.index',['school'=>$target]);
            }
        }
        $response=$next($request);
        $response->headers->set('Cache-Control','private, no-store');
        return $response;
    }
}
