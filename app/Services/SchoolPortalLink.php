<?php

namespace App\Services;

/** Navigation only: no session transfer, impersonation or school release. */
final class SchoolPortalLink
{
    public static function forSchool(int $id,string $name,?string $configuredHost): ?string
    {
        if (CentralSchoolSession::enabled()) {
            $school=CentralSchoolSession::school($id);
            $origin=CentralSchoolSession::origin();
            if (!$school || !$origin || CentralSchoolSession::bySlug($school->slug)?->id!==$id) return null;
            return $origin.'/s/'.$school->slug.'/login';
        }
        $base=(string)config('app.url');
        $host=$id===1?(string)parse_url($base,PHP_URL_HOST):(string)$configuredHost;
        if (!SchoolPortalSettings::validPortalHost($host)) return null;
        if (config('portal_tenancy.enabled') &&
            SchoolContext::resolveHost($host,(string)config('portal_tenancy.hosts_json'))!==$id) return null;
        if (LocalSchoolDemo::enabled()) {
            if (!app()->environment('local') || !config('portal_tenancy.enabled')) return null;
            $expected=$id===1?[LocalSchoolDemo::HOST_A,LocalSchoolDemo::SCHOOL_A]:[LocalSchoolDemo::HOST_B,LocalSchoolDemo::SCHOOL_B];
            if ([$host,$name]!==$expected) return null;
            $port=parse_url($base,PHP_URL_PORT)??8001;
            return 'http://'.$host.':'.$port.'/';
        }
        if (!SchoolContext::canRunSchool($id)) return null;
        if ($id===1) {
            $scheme=parse_url($base,PHP_URL_SCHEME);
            if ($scheme!=='https' && !($scheme==='http' && app()->environment('local'))) return null;
            $port=parse_url($base,PHP_URL_PORT);
            return $scheme.'://'.$host.($port!==null?':'.$port:'').'/';
        }
        return 'https://'.$host.'/';
    }
}
