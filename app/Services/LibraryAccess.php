<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LibraryAccess
{
    // Slugs are only permission keys; groups.id remains the existing source of school roles.
    // Do not rename the four legacy groups or change their IDs.
    public const ROLES = [
        'leerkracht' => 'leerkracht',
        'administratie' => 'administratie',
        'directie' => 'directeur',
        'leerlingbegeleiding' => 'leerlingbegeleider',
        'ict_coordinator' => 'ICT-coördinator',
        'boekhouding' => 'boekhouding',
        'secretariaat' => 'secretariaat',
        'tac' => 'TAC',
    ];

    public const EXTERNAL_ROLES = ['leerling'=>'Leerling','coaccount'=>'Ouder / voogd (co-account)'];

    public const LABELS = [
        'ict_coordinator' => 'ICT-coördinator',
        'directie' => 'Directie',
        'secretariaat' => 'Secretariaat',
        'leerlingbegeleiding' => 'Leerlingbegeleiding',
        'boekhouding' => 'Boekhouding',
        'tac' => 'TAC',
        'leerkracht' => 'Leerkracht',
        'administratie' => 'Administratie',
    ];

    public const MANAGEMENT_PERMISSIONS = [
        'lvs.secretariat_visits.manage',
        'beheer.permissions.manage',
        'beheer.staff.manage', 'beheer.students.manage', 'beheer.classes.manage', 'beheer.coaccounts.view', 'beheer.subject_groups.manage',
        'beheer.smartschool_test.send', 'beheer.student_sync.manage',
        'beheer.ad.manage', 'beheer.staff_sync.manage', 'beheer.scheduled_tasks.view',
        'beheer.sent_items.view',
        'beheer.birthdays.manage',
    ];

    public function requireIctManager(Request $request): void
    {
        $this->requirePermission($request, 'beheer.permissions.manage');
    }

    public function username(Request $request): string
    {
        // Smartschool OAuth's canonical username; never authorize by supplied groupname.
        return mb_strtolower(trim((string) data_get($request->session()->get('ss_user'), 'gebruikersnaam', '')));
    }

    /**
     * Cache only within a read request, separately for each authenticated identity.
     * Preview swaps ss_user within the same request; never reuse the actor's rights.
     * Mutating requests always use fresh authorization checks.
     */
    private function once(Request $request, string $key, \Closure $load): mixed
    {
        if (!$request->isMethodSafe()) return $load();
        $identity = [
            SchoolContext::id(),$this->username($request),
            $request->session()->get('ss_user.principal_type'),
            $request->session()->get('ss_user.id'),
            $request->session()->get('ss_user.leerling_id'),
        ];
        $attribute = 'lvs.access.'.hash('sha256', serialize([$identity,$key]));
        if (!$request->attributes->has($attribute)) {
            $request->attributes->set($attribute,$load());
        }
        return $request->attributes->get($attribute);
    }

    private function tableExists(Request $request,string $table): bool
    {
        return $this->once($request,'table:'.$table,fn()=>Schema::hasTable($table));
    }

    public function role(Request $request): ?string
    {
        return $this->once($request,'role',fn()=>$this->resolveRole($request));
    }

    public function staffId(Request $request): ?int
    {
        return $this->once($request,'staffId',fn()=>$this->resolveStaffId($request));
    }

    private function resolveRole(Request $request): ?string
    {
        if (in_array($request->session()->get('ss_user.principal_type'),['leerling','coaccount'],true)) return null;
        $username = $this->username($request);
        if ($username === '' || ! $this->tableExists($request,'users') || ! $this->tableExists($request,'groups')) return null;

        $groupNames = DB::table('users')
            ->join('groups', 'groups.id', '=', 'users.groupId')
            ->where('users.schoolid',SchoolContext::id())
            ->where('users.smartschool_gebruikersnaam', $username)
            ->where('users.allowed_login', 1)
            ->where(function ($q) { $q->whereNull('users.smartschool_active')->orWhere('users.smartschool_active', 1); })
            ->limit(2)->pluck('groups.groupname');

        if ($groupNames->count()!==1) return null;
        $groupName=$groupNames->first();
        if ($groupName===null) return null;

        foreach (self::ROLES as $slug => $name) {
            if (mb_strtolower($groupName) === mb_strtolower($name)) return $slug;
        }
        return null;
    }

    private function resolveStaffId(Request $request): ?int
    {
        if ($this->role($request)===null) return null;
        $ids=DB::table('users')->where('schoolid',SchoolContext::id())->where('smartschool_gebruikersnaam',$this->username($request))->where('allowed_login',1)->where(fn($q)=>$q->whereNull('smartschool_active')->orWhere('smartschool_active',1))->limit(2)->pluck('id');
        return $ids->count()===1?(int)$ids->first():null;
    }

    public function personalLibraryCan(Request $request,string $permission): bool
    {
        $map=['library.catalog.view'=>'catalog.view','library.availability.view'=>'availability.view','library.view'=>'loans.view','library.history.view'=>'history.view','library.reserve'=>'reserve','library.renew.request'=>'renew.request'];
        return isset($map[$permission]) && $this->has($request,'persoonlijke_bibliotheek.view') && $this->has($request,'persoonlijke_bibliotheek.'.$map[$permission]);
    }

    public function has(Request $request, string $permission): bool
    {
        return $this->once($request,'permission:'.$permission,fn()=>$this->resolvePermission($request,$permission));
    }

    private function resolvePermission(Request $request, string $permission): bool
    {
        $module=strtok($permission,'.');
        if (!app(SchoolPortalSettings::class)->moduleEnabled($module)) return false;
        $principal=$request->session()->get('ss_user.principal_type');
        if ($principal==='leerling') {
            if (!app(SchoolPortalSettings::class)->moduleEnabled('leerling')) return false;
            if (!array_key_exists($permission,config('portal_permissions.bibliotheek.permissions',[]))) return false;
            $student=app(ExternalPortalAccess::class)->current($request);
            if (!$student) return false;
            return (bool)DB::table('portal_student_permissions')->where('leerling_id',$student->id)->where('permission',$permission)->value('allowed');
        }
        $role = $this->role($request);
        if ($role === null) return false;

        $known = in_array($permission,$this->once($request,'knownPermissions',fn()=>collect(config('portal_permissions', []))->flatMap(fn($module)=>array_keys($module['permissions'] ?? []))->all()),true);
        if (! $known) return false;

        // ICT-coördinator behoudt altijd volledige beheertoegang.
        if ($role === 'ict_coordinator') return true;
        if ($permission==='lvs.visibility.manage') return false;
        // Every teacher who may register incidents may also register confidential ones.
        // Reading confidential incidents remains an independent permission.
        if ($role==='leerkracht' && $permission==='lvs.meldingen.confidential.create') {
            return $this->has($request,'lvs.meldingen.create');
        }
        if (str_starts_with($permission,'leerling.') || str_starts_with($permission,'coaccount.')) return false;
        if ($this->tableExists($request,'portal_user_permissions')) {
            $id=$this->staffId($request);
            if ($id===null) return false;
            $override=$request->isMethodSafe()
                ? $this->once($request,'overrides',fn()=>DB::table('portal_user_permissions')->where('user_id',$id)->get(['permission','allowed'])->groupBy('permission'))->get($permission)?->first()?->allowed
                : DB::table('portal_user_permissions')->where('user_id',$id)->where('permission',$permission)->value('allowed');
            if ($override !== null) return (bool)$override;
        }
        // Alle overige rechten worden per schoolrol toegekend.
        if (!$this->tableExists($request,SchoolContext::id()===1?'portal_role_permissions':'school_portal_role_permissions')) return false;

        if ($request->isMethodSafe()) {
            return $this->once($request,'rolePermissions:'.$role,fn()=>SchoolContext::roles()->where('role',$role)->pluck('permission'))->containsStrict($permission);
        }
        return SchoolContext::roles()
            ->where('role', $role)->where('permission', $permission)->exists();
    }

    public function requirePermission(Request $request, string $permission): void
    {
        abort_unless($this->has($request, $permission), 403,
            'Je hebt geen toegang tot deze functie. Vraag de ICT-coördinator om rechten.');
    }

    public function isManager(Request $request): bool
    {
        if ($this->role($request) === 'ict_coordinator') return true;
        foreach (self::MANAGEMENT_PERMISSIONS as $permission) {
            if ($this->has($request, $permission)) return true;
        }
        return false;
    }

    public function isOperator(Request $request): bool
    {
        return $this->has($request, 'bibliotheek.loans.manage');
    }

    public function requireManager(Request $request): void
    {
        $this->requirePermission($request, 'beheer.staff.manage');
    }

    public function requireOperator(Request $request): void
    {
        $this->requirePermission($request, 'bibliotheek.loans.manage');
    }
}
