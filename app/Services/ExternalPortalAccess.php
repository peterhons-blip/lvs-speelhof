<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;

class ExternalPortalAccess
{
    /**
     * Memoize read-only checks for this HTTP request only. Include the
     * session identity to avoid leaking permissions during preview switches.
     */
    private function once(string $key, \Closure $load): mixed
    {
        $request = request();
        if (!$request->isMethodSafe() || !$request->hasSession()) return $load();
        $identity = [
            SchoolContext::id(),$request->session()->get('ss_user.gebruikersnaam'),
            $request->session()->get('ss_user.principal_type'),
            $request->session()->get('ss_user.leerling_id'),
        ];
        $attribute = 'lvs.external_access.'.hash('sha256', serialize([$identity, $key]));
        if (!$request->attributes->has($attribute)) {
            $request->attributes->set($attribute, $load());
        }
        return $request->attributes->get($attribute);
    }

    public function student(string $username, string $role, ?int $id = null): ?object
    {
        if (!in_array($role,['leerling','coaccount'],true) || trim($username)==='') return null;
        $rows=$this->once('student:'.$role.':'.$username,fn()=>
            DB::table('leerlingen')->where('schoolid',SchoolContext::id())->where('active',1)
                ->where('gebruikersnaam',$username)->limit(2)->get()
        );
        if ($rows->count()!==1) return null;
        $student=$rows->first();
        if ($id!==null && (int)$student->id!==$id) return null;
        // Fail closed for co-accounts when age is unknown or the student is an adult.
        if ($role==='coaccount') {
            $date=(string)($student->geboortedatum??'');
            // Carbon's permissive parser can roll an invalid calendar date into the next month.
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: 00:00:00)?$/D',$date,$parts)
                || !checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1])) return null;
            try {
                $birth=CarbonImmutable::parse($student->geboortedatum,'Europe/Brussels')->startOfDay();
                if ($birth->isFuture() || $birth->addYearsNoOverflow(18)->lte(CarbonImmutable::today('Europe/Brussels'))) return null;
            } catch (\Throwable $e) { return null; }
        }
        return $student;
    }

    public function current(Request $request): ?object
    {
        $session=$request->session()->get('ss_user',[]);
        if (isset($session['school_id']) && (int)$session['school_id']!==SchoolContext::id()) return null;
        $id=(int)($session['leerling_id']??0);
        return $id>0 ? $this->student((string)($session['gebruikersnaam']??''),(string)($session['principal_type']??''),$id) : null;
    }

    public function has(string $role,string $permission,?int $studentId=null): bool
    {
        if (!in_array($role,['leerling','coaccount'],true)) return false;
        if ($studentId!==null && !$this->once('student-school:'.$studentId,fn()=>DB::table('leerlingen')->where('id',$studentId)->where('schoolid',SchoolContext::id())->where('active',1)->exists())) return false;
        $settings=app(SchoolPortalSettings::class);
        if (!$settings->moduleEnabled($role)) return false;
        if (str_starts_with($permission,'library.') && !$settings->moduleEnabled('bibliotheek')) return false;
        if (in_array($permission,['lvs.view','incidents.view'],true) && !$settings->moduleEnabled('lvs')) return false;
        $key=$role.'.'.$permission;
        $implemented=['dashboard.view','profile.view','library.catalog.view','library.availability.view','library.view','library.history.view','lvs.view','incidents.view','library.reserve','library.renew.request','library.help','library.help.books.create','library.help.isbn.lookup','library.help.labels.print','library.help.loans.create','library.help.loans.return'];
        if (!in_array($permission,$implemented,true)) return false;
        if (str_starts_with($permission,'library.help') && ($role!=='leerling' || !$studentId)) return false;
        if ($role==='leerling' && $studentId) {
            $override=$this->once('student-permission:'.$studentId.':'.$key,fn()=>
                DB::table('portal_student_permissions')->where('leerling_id',$studentId)->where('permission',$key)->value('allowed')
            );
            if ($override!==null) return (bool)$override;
        }
        if (str_starts_with($permission,'library.help')) return false; // Individual grants only.
        return $this->once('role-permission:'.$role.':'.$key,fn()=>
            SchoolContext::roles()->where('role',$role)->where('permission',$key)->exists()
        );
    }
}
