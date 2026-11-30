<?php
namespace App\Http\Middleware;

use App\Services\PortalActivityLog;
use Closure;
use Illuminate\Http\Request;

class RecordManagementActivity
{
    public function handle(Request $request, Closure $next)
    {
        $route = (string)$request->route()?->getName();
        $track = !$request->isMethodSafe() && (str_starts_with($route,'beheer.') || str_starts_with($route,'portal-preview.') || str_starts_with($route,'bibliotheek.') || str_starts_with($route,'secretariat-visits.'));
        $actor = (string)$request->session()->get('ss_user.gebruikersnaam','');
        $type = $request->session()->has('portal_preview') ? 'preview' : (string)$request->session()->get('ss_user.principal_type','staff');
        if (!$track) return $next($request);
        try {
            $response = $next($request);
            PortalActivityLog::record('management',$route,$actor,$type,$response->getStatusCode());
            return $response;
        } catch (\Throwable $e) {
            PortalActivityLog::record('management',$route,$actor,$type,0);
            throw $e;
        }
    }
}
