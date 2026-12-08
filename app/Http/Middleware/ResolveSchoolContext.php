<?php

namespace App\Http\Middleware;

use App\Services\SchoolContext;
use Closure;
use Illuminate\Http\Request;

final class ResolveSchoolContext
{
    public function handle(Request $request,Closure $next)
    {
        // Central mode needs the decrypted, server-side session. The later
        // middleware runs before route model binding and authorization.
        if (\App\Services\CentralSchoolSession::enabled()) return $next($request);
        $school=config('portal_tenancy.enabled')
            ? SchoolContext::resolveHost($request->getHost(),(string)config('portal_tenancy.hosts_json'))
            : 1;
        abort_if($school===null,404);
        app(SchoolContext::class)->bind($school);
        // Safety gate, not a feature flag that administrators can bypass.
        if (\App\Services\LocalSchoolDemo::enabled()) {
            abort_unless(\App\Services\LocalSchoolDemo::allowsRequest($request,$school),404);
        } else {
            abort_unless(SchoolContext::canRunSchool($school),503,'Dit schoolportaal is nog niet vrijgegeven.');
        }
        return $next($request);
    }
}
