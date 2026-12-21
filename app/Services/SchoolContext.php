<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Database\Query\Builder;
use LogicException;

final class SchoolContext
{
    private ?int $school = null;

    public static function id(): int
    {
        return app(self::class)->current();
    }

    public function current(): int
    {
        if ($this->school !== null) return $this->school;
        // Legacy console tasks remain restricted to school 1 until audited.
        if (!config('portal_tenancy.enabled') || app()->runningInConsole()) return 1;
        throw new LogicException('School context has not been resolved.');
    }

    public function bind(int $school): void
    {
        if ($school < 1 || ($this->school !== null && $this->school !== $school)) {
            throw new LogicException('Cannot replace the bound school context.');
        }
        $this->school=$school;
    }

    public static function resolveHost(string $host,string $json): ?int
    {
        try {
            $map=json_decode($json,false,512,JSON_THROW_ON_ERROR);
        } catch (\JsonException) { return null; }
        if (!$map instanceof \stdClass) return null;
        $host=strtolower(rtrim($host,'.'));
        $normalized=[];
        foreach (get_object_vars($map) as $key=>$id) {
            $key=strtolower(rtrim($key,'.'));
            if (!filter_var($key,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME) || !is_int($id) || $id<1 || isset($normalized[$key])) return null;
            $normalized[$key]=$id;
        }
        return $normalized[$host]??null;
    }

    public static function roles(): Builder
    {
        if (self::id()===1) return DB::table('portal_role_permissions');
        return DB::table('school_portal_role_permissions')->where('school_id',self::id());
    }

    public static function canRunSchool(int $school): bool
    {
        // Release gate applies to both web and command entry points.
        return !LocalSchoolDemo::enabled() && ($school===1 || SchoolRelease::policy($school)!==null);
    }

    /** Portal access only. Background work has separate opt-in gates. */
    public static function releasedSchools(): array
    {
        // Demo browser access is handled separately; no school is released for jobs.
        return LocalSchoolDemo::enabled()?[]:[1,...SchoolRelease::rows()->keys()->map(fn($id)=>(int)$id)->all()];
    }

    public static function mayViewPlatformOperations(int $staffId): bool
    {
        if (LocalSchoolDemo::enabled() || self::id()!==1 || $staffId<1) return false;
        return !config('portal_tenancy.enabled') || self::mayManagePlatform($staffId);
    }

    /** Read-only shared server status, not global logs, task execution or platform management. */
    public static function mayViewServerStatus(Request $request, LibraryAccess $access): bool
    {
        if (LocalSchoolDemo::enabled() || $request->session()->has('portal_preview')
            || $access->role($request)!=='ict_coordinator') return false;
        $staffId=$access->staffId($request)??0;
        if ($staffId<1) return false;
        if (self::mayViewPlatformOperations($staffId)) return true;

        // Only a campus switch from the independently authenticated, still
        // authorized primary platform admin grants access to shared metadata.
        return config('portal_tenancy.enabled') && self::id()>1
            && $request->session()->get('ss_user.school_id')===self::id()
            && $request->session()->get('ss_user.local_staff_id')===$staffId
            && CentralSchoolSession::canReturnToPlatform($request);
    }

    public static function mayManageConnections(Request $request, LibraryAccess $access, int $school): bool
    {
        if ($request->session()->has('portal_preview') || $access->role($request)!=='ict_coordinator') return false;
        $staffId=$access->staffId($request)??0;
        if (self::mayManagePlatform($staffId)) return true;

        // A linked administrator may only manage connections for the active campus.
        $local = $school>1 && $school===self::id() && $staffId>0 && !LocalSchoolDemo::enabled()
            && $request->session()->get('ss_user.school_id')===$school
            && $request->session()->get('ss_user.local_staff_id')===$staffId
            && StaffSchoolLinks::ready() && CentralSchoolSession::enabled();
        if (!$local) return false;
        if ($request->session()->has('ss_user.link_uuid')) {
            return CentralSchoolSession::canReturnToPlatform($request);
        }

        // Direct campus login: verify the current link and primary ICT role without switching sessions.
        $primary=CentralSchoolSession::account($request,1);
        return isset($primary['link_uuid']) && self::isPlatformAdminId($primary['local_staff_id'])
            && mb_strtolower($primary['groupname'])===mb_strtolower(LibraryAccess::ROLES['ict_coordinator']);
    }

    /**
     * Global platform authority is separate from school-local permissions.
     * A current, directly authenticated ICT account may use its explicitly linked
     * primary ICT identity on the allowlist. Revalidate the root and every link.
     */
    public static function platformActor(Request $request, LibraryAccess $access): ?int
    {
        if (!$request->hasSession() || $request->session()->has('portal_preview')
            || $access->role($request)!=='ict_coordinator') return null;
        $staffId=$access->staffId($request)??0;
        if ($staffId<1) return null;
        if (self::mayManagePlatform($staffId)) return $staffId;
        if (LocalSchoolDemo::enabled() || !config('portal_tenancy.enabled') || !StaffSchoolLinks::ready()
            || $request->session()->get('ss_user.school_id')!==self::id()
            || $request->session()->get('ss_user.local_staff_id')!==$staffId) return null;

        $current=$request->session()->get('ss_user');
        $verified=CentralSchoolSession::verifiedStaff($current);
        if (!$verified || mb_strtolower($verified['groupname'])!==mb_strtolower(LibraryAccess::ROLES['ict_coordinator'])) return null;
        // A linked teacher must never acquire platform rights by switching to an ICT account.
        $root=isset($current['link_uuid']) ? CentralSchoolSession::verifiedStaff($current['link_origin']??[]) : $verified;
        if (!$root || isset($root['link_uuid'])
            || mb_strtolower($root['groupname'])!==mb_strtolower(LibraryAccess::ROLES['ict_coordinator'])) return null;
        $primary=CentralSchoolSession::account($request,1);
        return $primary!==null && self::isPlatformAdminId($primary['local_staff_id'])
            && mb_strtolower($primary['groupname'])===mb_strtolower(LibraryAccess::ROLES['ict_coordinator'])
            ? $primary['local_staff_id'] : null;
    }

    /** Service-level check for explicit platform operations, without granting local school-1 rights. */
    public static function mayActForPlatform(int $actor): bool
    {
        if (self::mayManagePlatform($actor)) return true;
        $request=request();
        return $actor>0 && $request->routeIs('platform.*')
            && self::platformActor($request,app(LibraryAccess::class))===$actor;
    }

    public static function mayManagePlatform(int $staffId): bool
    {
        if (self::id()!==1 || $staffId<1 || (request()->hasSession() && request()->session()->has('ss_user.link_uuid'))) return false;
        return self::isPlatformAdminId($staffId);
    }

    /** Explicit allowlist only; this does not authorize a platform request. */
    public static function isPlatformAdminId(int $staffId): bool
    {
        $allowed=array_filter(array_map('trim',explode(',',(string)config('portal_tenancy.platform_admin_ids'))),fn($id)=>ctype_digit($id));
        return $staffId>0 && in_array((string)$staffId,$allowed,true);
    }
}
