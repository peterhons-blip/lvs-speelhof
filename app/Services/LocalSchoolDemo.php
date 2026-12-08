<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Explicitly isolated, synthetic, loopback-only browser test. Never a production school release. */
final class LocalSchoolDemo
{
    public const HOST_A='lvs-a.test';
    public const HOST_B='lvs-b.test';
    public const PLATFORM_ADMIN_ID=91001;
    public const SCHOOL_A='Testschool A';
    public const SCHOOL_B='Testschool B';

    public static function enabled(): bool
    {
        return (bool)config('portal_tenancy.local_demo');
    }

    public static function safeDatabase(): bool
    {
        if (!self::enabled() || !app()->environment('local') || config('mail.default')!=='array') return false;
        $db=DB::connection();
        if (!in_array($db->getDriverName(),['mysql','mariadb'],true)
            || $db->getConfig('host')!=='127.0.0.1'
            || $db->getDatabaseName()!=='lvs_multischool_test'
            || $db->getConfig('username')!=='lvs_multi_test') return false;
        // Check the actual connection as well as the resolved configuration.
        $actual=$db->selectOne('SELECT DATABASE() AS db, CURRENT_USER() AS account',[],false);
        return $actual && $actual->db==='lvs_multischool_test' && str_starts_with($actual->account,'lvs_multi_test@');
    }

    public static function allowsRequest(Request $request,int $school): bool
    {
        if (!in_array($request->server('REMOTE_ADDR'),['127.0.0.1','::1'],true)
            || !config('portal_tenancy.enabled') || !self::safeDatabase()) return false;
        if (CentralSchoolSession::enabled()) return CentralSchoolSession::acceptsRequest($request) && CentralSchoolSession::school($school)!==null;
        if ($request->getHost()===self::HOST_A && $school===1) {
            return DB::table('scholen')->where('id',1)->where('schoolnaam',self::SCHOOL_A)->exists();
        }
        if ($request->getHost()!==self::HOST_B || $school<=1) return false;
        return DB::table('scholen as s')->join('school_portal_settings as p','p.school_id','=','s.id')
            ->where('s.id',$school)->where('s.schoolnaam',self::SCHOOL_B)
            ->where('p.portal_host',self::HOST_B)->exists();
    }

    public static function login(Request $request)
    {
        $school=SchoolContext::id();
        abort_unless(self::allowsRequest($request,$school),404);
        $central=CentralSchoolSession::enabled();
        if ($central) abort_unless($request->session()->get(CentralSchoolSession::PENDING)===$school,403);
        $option=$central?$request->session()->get('central_demo_role','colleague'):$request->query('as','colleague');
        abort_unless(in_array($option,['colleague','ict','teacher'],true),404);
        $username=match($option) {
            'ict'=>$school===1?'demo.collega':'demo.ict',
            'teacher'=>$school===1?'demo.leerkracht':'demo.collega',
            default=>'demo.collega',
        };
        $users=DB::table('users as u')->join('groups as g','g.id','=','u.groupId')
            ->where('u.schoolid',$school)->where('u.smartschool_gebruikersnaam',$username)
            ->where('u.allowed_login',1)->where('u.smartschool_active',1)
            ->select('u.id','u.voornaam','u.name','u.groupId','u.smartschool_gebruikersnaam','g.groupname')
            ->limit(2)->get();
        abort_unless($users->count()===1,403,'Testaccount niet actief.');
        $user=$users->first();
        $identity=[
            'id'=>$central?($username==='demo.collega'?'demo-shared-colleague':'demo-'.$school.'-'.$user->id):(string)$user->id,'principal_type'=>'staff','school_id'=>$school,
            'voornaam'=>$user->voornaam,'naam'=>$user->name,
            'gebruikersnaam'=>$user->smartschool_gebruikersnaam,
            'platform'=>$school===1?'lvs-demo-a.smartschool.be':'lvs-demo-b.smartschool.be',
            'groupId'=>$user->groupId,'groupname'=>$user->groupname,
        ];
        if ($central) {
            CentralSchoolSession::establish($request,$identity,(int)$user->id);
            return redirect(CentralSchoolSession::destination($request,$school));
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('ss_user',$identity);
        return redirect()->route('home');
    }
}
