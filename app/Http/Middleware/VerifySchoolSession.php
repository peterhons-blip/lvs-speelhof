<?php

namespace App\Http\Middleware;

use App\Services\SchoolContext;
use Closure;
use Illuminate\Http\Request;

final class VerifySchoolSession
{
    public function handle(Request $request,Closure $next)
    {
        $identity=$request->session()->get('ss_user');
        if ($identity!==null) {
            $id=is_array($identity)?($identity['school_id']??null):null;
            $legacy=$id===null && is_array($identity) && SchoolContext::id()===1 && !config('portal_tenancy.enabled');
            if (!$legacy && $id!==SchoolContext::id()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect()->route('home')->with('error','Meld je opnieuw aan bij je school.');
            }
        }
        return $next($request);
    }
}
