<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * One origin, one active school, independently authenticated staff identities.
 * Never infer a cross-school identity from an email, name or matching username.
 * Only OAuth callback or the strictly isolated demo may establish an account.
 */
final class CentralSchoolSession
{
    public const ACCOUNTS='central_verified_staff';
    public const PENDING='central_pending_school';
    public const INTENDED='central_intended';
    private const MAX_AGE=28800;

    public static function enabled(): bool
    {
        return (bool)config('portal_tenancy.central');
    }

    /** Canonical origin from server configuration, never the incoming Host header. */
    public static function origin(): ?string
    {
        $base=rtrim((string)config('app.url'),'/');
        $url=parse_url($base);
        if (!is_array($url) || isset($url['user']) || isset($url['pass'])
            || isset($url['query']) || isset($url['fragment']) || !empty($url['path'])) return null;
        $host=$url['host']??'';
        $scheme=$url['scheme']??'';
        if (!SchoolPortalSettings::validPortalHost($host)) return null;
        if ($scheme!=='https' && !($scheme==='http' && LocalSchoolDemo::enabled() && app()->environment('local'))) return null;
        return $scheme.'://'.$host.(isset($url['port'])?':'.$url['port']:'');
    }

    public static function acceptsRequest(Request $request): bool
    {
        $origin=self::origin();
        return self::enabled() && config('portal_tenancy.enabled') && $origin!==null
            && $origin===$request->getSchemeAndHttpHost()
            && !config('session.domain') && in_array(config('session.driver'),['file','database','redis','memcached','array'],true)
            && (LocalSchoolDemo::enabled() || config('session.secure')===true || app()->environment('testing'));
    }

    public static function platformHost(?string $value): ?string
    {
        $raw=trim((string)$value);
        $url=parse_url(str_contains($raw,'://')?$raw:'https://'.$raw);
        if (!is_array($url) || ($url['scheme']??null)!=='https'
            || isset($url['user']) || isset($url['pass']) || isset($url['port'])
            || isset($url['query']) || isset($url['fragment'])
            || !in_array($url['path']??'',['','/'],true)) return null;
        $host=strtolower($url['host']??'');
        return SchoolPortalSettings::validSmartschoolHost($host) && $host!=='oauth.smartschool.be'?$host:null;
    }

    /** Only code-released schools, or the two synthetic schools on the guarded demo DB. */
    public static function schools(): Collection
    {
        $load=static fn()=>app(CentralSchoolDirectory::class)->available();
        // Same immutable release/host snapshot within one HTTP request.
        $request=request();
        if (!$request->isMethodSafe()) return $load();
        if (!$request->attributes->has('central.school_choices')) $request->attributes->set('central.school_choices',$load());
        return $request->attributes->get('central.school_choices');
    }

    public static function school(int $id): ?object
    {
        return self::schools()->get($id);
    }

    public static function bySlug(string $slug): ?object
    {
        if (!SchoolPortalSlug::valid($slug)) return null;
        $matches=self::schools()->filter(fn($school)=>$school->slug===$slug);
        return $matches->count()===1?$matches->first():null;
    }

    public static function oauthReady(int $school=1): bool
    {
        $oauth=SchoolConnections::central($school);
        $origin=self::origin();
        return $origin!==null && str_starts_with($origin,'https://')
            && filled(($oauth['client_id']??null))
            && filled(($oauth['client_secret']??null))
            && ($oauth['redirect_uri']??null)===$origin.'/auth/smartschool/callback';
    }

    public static function oauth(int $school): array
    {
        if (LocalSchoolDemo::enabled()) throw new RuntimeException('Smartschool is uitgeschakeld in de lokale testomgeving.');
        $record=self::school($school);
        $oauth=SchoolConnections::central($school);
        if (!$record || !self::oauthReady($school)) throw new RuntimeException('De centrale Smartschool-aanmelding is nog niet geconfigureerd.');
        return [
            'client_id'=>($oauth['client_id']??null),
            'client_secret'=>($oauth['client_secret']??null),
            'redirect_uri'=>($oauth['redirect_uri']??null),
            // Smartschool permits starting at the known platform with a multi-platform client.
            'url'=>'https://'.$record->host,
        ];
    }

    public static function validIdentity(array $identity): bool
    {
        $school=$identity['school_id']??null;
        $verified=$identity['central_verified_at']??null;
        if (!is_int($school) || !is_int($verified) || $verified>time() || $verified<time()-self::MAX_AGE) return false;
        $record=self::school($school);
        return $record && (($identity['principal_type']??null)==='staff' || !SchoolRelease::ictOnly($school)) && is_string($identity['platform']??null) && self::platformHost($identity['platform'])===$record->host
            && is_string($identity['gebruikersnaam']??null) && trim($identity['gebruikersnaam'])!==''
            && is_scalar($identity['id']??null) && trim((string)$identity['id'])!==''
            && in_array($identity['principal_type']??null,['staff','leerling','coaccount'],true);
    }

    public static function verifiedStaff(array $identity): ?array
    {
        if (($identity['principal_type']??null)!=='staff' || !self::validIdentity($identity)
            || !is_int($identity['local_staff_id']??null) || $identity['local_staff_id']<1) return null;
        if (isset($identity['link_uuid'])) {
            $fresh=StaffSchoolLinks::resolve($identity['link_origin']??[],$identity['school_id']);
            if (!$fresh || ($fresh['link_uuid']??null)!==$identity['link_uuid'] || $fresh['local_staff_id']!==$identity['local_staff_id']) return null;
            $identity=$fresh;
        }
        return self::localStaff($identity);
    }

    private static function localStaff(array $identity): ?array
    {
        $user=DB::table('users as u')->join('groups as g','g.id','=','u.groupId')
            ->where('u.id',$identity['local_staff_id'])->where('u.schoolid',$identity['school_id'])
            ->where('u.smartschool_gebruikersnaam',$identity['gebruikersnaam'])->where('u.allowed_login',1)
            ->where(fn($q)=>$q->whereNull('u.smartschool_active')->orWhere('u.smartschool_active',1))
            ->first(['u.id','u.groupId','g.groupname']);
        if (!StaffDirectImports::fresh($identity['school_id'],$identity['local_staff_id'],$identity['gebruikersnaam'],self::platformHost($identity['platform'])??'')) return null;
        if (!$user || !in_array(mb_strtolower($user->groupname),array_map('mb_strtolower',array_values(LibraryAccess::ROLES)),true)) return null;
        if (SchoolRelease::ictOnly($identity['school_id']) && mb_strtolower($user->groupname)!==mb_strtolower(LibraryAccess::ROLES['ict_coordinator'])) return null;
        // Current permissions, not the role at the time of the old OAuth callback.
        $identity['groupId']=$user->groupId;
        $identity['groupname']=$user->groupname;
        return $identity;
    }

    public static function account(Request $request,int $school): ?array
    {
        if (StaffSchoolLinks::ready()) {
            $current=$request->session()->get('ss_user');
            if (!is_array($current)) return null;
            if (($current['school_id']??null)===$school) return self::verifiedStaff($current);
            if (isset($current['link_uuid']) && !self::verifiedStaff($current)) return null;
            $candidate=StaffSchoolLinks::resolve($current['link_origin']??$current,$school);
            if (!$candidate || !self::validIdentity($candidate)) return null;
            return isset($candidate['link_uuid']) ? self::localStaff($candidate) : $candidate;
        }
        $identity=$request->session()->get(self::ACCOUNTS.'.'.$school);
        return is_array($identity) && ($identity['school_id']??null)===$school?self::verifiedStaff($identity):null;
    }

    /** A linked campus may return to its original, independently verified platform admin.
     * This is only a switch capability, not authorization in the secondary school.
     */
    public static function canReturnToPlatform(Request $request): bool
    {
        if (!self::enabled() || $request->session()->has('portal_preview')) return false;
        $current=$request->session()->get('ss_user');
        if (!is_array($current) || ($current['school_id']??0)<=1 || !isset($current['link_uuid'])) return false;
        $primary=self::account($request,1);
        return $primary!==null && !isset($primary['link_uuid'])
            && SchoolContext::isPlatformAdminId($primary['local_staff_id'])
            && mb_strtolower($primary['groupname'])===mb_strtolower(LibraryAccess::ROLES['ict_coordinator']);
    }

    public static function choices(Request $request): Collection
    {
        return self::schools()->map(function($school)use($request){
            $identity=self::account($request,$school->id);
            return (object)['id'=>$school->id,'name'=>$school->name,'slug'=>$school->slug,
                'current'=>($request->session()->get('ss_user.school_id')===$school->id),
                'account'=>$identity?trim(($identity['voornaam']??'').' '.($identity['naam']??'')):null,
                'role'=>$identity['groupname']??null];
        })->values();
    }

    /** Flush all school-specific transient state; only restore the verified bank and explicit intent. */
    private static function reset(Request $request,array $accounts,?array $intended=null): void
    {
        $session=$request->session();
        $session->invalidate();
        $session->regenerateToken();
        if ($accounts) $session->put(self::ACCOUNTS,$accounts);
        if ($intended) $session->put(self::INTENDED,$intended);
    }

    private static function bank(Request $request): array
    {
        if (StaffSchoolLinks::ready()) return [];
        $accounts=$request->session()->get(self::ACCOUNTS,[]);
        if (!is_array($accounts)) return [];
        $verified=[];
        foreach ($accounts as $id=>$identity) {
            if (is_array($identity) && ($identity['school_id']??null)===(int)$id && ($fresh=self::verifiedStaff($identity))) $verified[(int)$id]=$fresh;
        }
        return $verified;
    }

    private static function intent(Request $request,int $school): ?array
    {
        $intent=$request->session()->get(self::INTENDED);
        if (!is_array($intent) || ($intent['school']??null)!==$school || !is_string($intent['path']??null)) return null;
        return $intent;
    }

    public static function begin(Request $request,int $school,string $demoRole='colleague'): void
    {
        abort_unless(self::school($school),404);
        $accounts=self::bank($request);
        // Reauthentication must not leave the old credential for that school usable.
        unset($accounts[$school]);
        $intent=self::intent($request,$school);
        self::reset($request,$accounts,$intent);
        $request->session()->put(self::PENDING,$school);
        if (LocalSchoolDemo::enabled()) $request->session()->put('central_demo_role',$demoRole);
    }

    public static function establish(Request $request,array $identity,?int $staffId=null): void
    {
        $school=$identity['school_id']??null;
        abort_unless(is_int($school) && $request->session()->get(self::PENDING)===$school,403);
        $identity['central_verified_at']=time();
        abort_unless(self::validIdentity($identity),403);
        if (($identity['principal_type']??null)==='staff') {
            $identity['local_staff_id']=$staffId;
            $identity=self::verifiedStaff($identity);
            abort_unless($identity,403);
            $accounts=self::bank($request);
            // Do not remember a previous person's accounts on a shared browser.
            // Retain separately authenticated identities only when their verified
            // Smartschool identifier agrees. If it differs, require a new login.
            $accounts=array_filter($accounts,fn($account)=>(string)$account['id']===(string)$identity['id']);
            $accounts[$school]=$identity;
        } else {
            // Parent/student sessions never carry other users' remembered staff accounts.
            $accounts=[];
        }
        $intent=self::intent($request,$school);
        self::reset($request,$accounts,$intent);
        $request->session()->put('ss_user',$identity);
    }

    public static function switchTo(Request $request,int $school): bool
    {
        $accounts=self::bank($request);
        $linkedMode=StaffSchoolLinks::ready();
        $identity=$linkedMode ? self::account($request,$school) : ($accounts[$school]??null);
        if (!$identity) return false;
        if ($linkedMode) {
            $current=$request->session()->get('ss_user');
            StaffSchoolLinks::audit($school,$current['local_staff_id'],'school_switch',
                ['from'=>$current['school_id'],'to'=>$school,'target_user'=>$identity['local_staff_id']]);
        }
        $intent=self::intent($request,$school);
        self::reset($request,$accounts,$intent);
        $request->session()->put('ss_user',$identity);
        return true;
    }

    /** Only reconstruct explicitly supported internal deep links; no arbitrary redirects. */
    public static function destination(Request $request,int $school): string
    {
        $intent=$request->session()->pull(self::INTENDED);
        if (is_array($intent) && ($intent['school']??null)===$school
            && preg_match('#\A/ema/[1-9][0-9]*(?:/document)?(?:\?vervoer=1)?\z#D',(string)($intent['path']??''))) return $intent['path'];
        return '/';
    }

    public static function setIntent(Request $request,int $school): void
    {
        $path=$request->getPathInfo();
        if (preg_match('#\A/ema/[1-9][0-9]*(?:/document)?\z#D',$path)) {
            if (str_ends_with($path,'/document') && $request->query('vervoer')==='1') $path.='?vervoer=1';
            $request->session()->put(self::INTENDED,['school'=>$school,'path'=>$path]);
        }
    }

    public static function failure(Request $request,string $message)
    {
        $request->session()->forget([self::PENDING,self::INTENDED,'smartschool_oauth_state','smartschool_oauth_school','smartschool_oauth_started','central_demo_role']);
        return redirect()->route('central.schools.index')->with('error',$message);
    }
}
