<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema};

final class PlatformAdministrators
{
    /** Configured server recovery accounts are never editable in the portal. */
    public static function emergencyIds(): array
    {
        $ids=array_map('trim',explode(',',(string)config('portal_tenancy.platform_admin_ids')));
        return array_values(array_unique(array_filter($ids,fn($id)=>ctype_digit($id) && (int)$id>0 && (string)(int)$id===$id)));
    }

    public static function isProtected(int $id): bool
    {
        return in_array((string)$id,self::emergencyIds(),true);
    }

    public static function ready(): bool
    {
        return !LocalSchoolDemo::enabled() && config('portal_tenancy.enabled') && CentralSchoolSession::enabled()
            && Schema::hasTable('platform_admin_grants') && Schema::hasTable('school_portal_audit');
    }

    private static function users()
    {
        return DB::table('users as u')->leftJoin('groups as g','g.id','=','u.groupId')
            ->where('u.schoolid',1)->select('u.id','u.schoolid','u.smartschool_gebruikersnaam','u.voornaam','u.name',
                'u.allowed_login','u.smartschool_active','g.groupname');
    }

    private static function eligible(?object $user): bool
    {
        return $user && (int)$user->schoolid===1 && (int)$user->allowed_login===1
            && (int)$user->smartschool_active===1
            && trim((string)$user->smartschool_gebruikersnaam)!==''
            && mb_strtolower((string)$user->groupname)===mb_strtolower(LibraryAccess::ROLES['ict_coordinator']);
    }

    private static function fingerprint(object $user): string
    {
        // A reused local ID or changed Smartschool username must not silently inherit a grant.
        return hash('sha256',json_encode([(int)$user->schoolid,(int)$user->id,$user->smartschool_gebruikersnaam],JSON_THROW_ON_ERROR));
    }

    public static function isGranted(int $id): bool
    {
        if ($id<1 || !self::ready()) return false;
        $grant=DB::table('platform_admin_grants')->where('staff_id',$id)->first(['fingerprint']);
        if (!$grant) return false;
        $user=self::users()->where('u.id',$id)->first();
        return self::eligible($user) && hash_equals($grant->fingerprint,self::fingerprint($user));
    }

    public static function overview(): array
    {
        $users=self::users()->orderBy('u.name')->orderBy('u.voornaam')->get()->keyBy('id');
        $grants=DB::table('platform_admin_grants')->get()->keyBy('staff_id');
        $ids=collect(self::emergencyIds())->map(fn($id)=>(int)$id)->merge($grants->keys())->unique()->values();
        $links=collect();
        if (StaffSchoolLinks::ready() && $ids->isNotEmpty()) {
            $links=DB::table('staff_school_links as root')
                ->join('staff_school_links as other',fn($j)=>$j->on('other.person_uuid','=','root.person_uuid')->where('other.school_id','<>',1))
                ->leftJoin('users as u',fn($j)=>$j->on('u.id','=','other.user_id')->on('u.schoolid','=','other.school_id'))
                ->leftJoin('groups as g','g.id','=','u.groupId')
                ->leftJoin('scholen as s','s.id','=','other.school_id')
                ->where('root.school_id',1)->whereIn('root.user_id',$ids->all())
                ->get(['root.user_id as staff_id','s.schoolnaam','other.school_id','u.smartschool_gebruikersnaam','g.groupname',
                    'u.allowed_login','u.smartschool_active'])->groupBy('staff_id');
        }
        $admins=$ids->map(function($id)use($users,$grants,$links){
            $user=$users->get($id);$grant=$grants->get($id);$protected=self::isProtected((int)$id);
            return ['id'=>(int)$id,'user'=>$user,'protected'=>$protected,
                'active'=>self::eligible($user) && ($protected || ($grant && hash_equals($grant->fingerprint,self::fingerprint($user)))),
                'links'=>$links->get($id,collect()),'grant'=>$grant];
        });
        $candidates=$users->filter(fn($user)=>self::eligible($user) && !$ids->contains((int)$user->id))
            ->map(fn($user)=>['label'=>trim($user->voornaam.' '.$user->name).' · '.$user->smartschool_gebruikersnaam,
                'selection'=>$user->id.':'.self::fingerprint($user)])->values();
        $history=DB::table('school_portal_audit')->where('school_id',1)->whereIn('event',['platform_admin_granted','platform_admin_revoked'])
            ->orderByDesc('id')->limit(100)->get()->map(function($row)use($users){
                $data=json_decode($row->changed_fields,true);$target=$users->get($data['staff_id']??0);
                $actor=$users->get($row->actor_id);
                return ['event'=>$row->event,'at'=>$row->created_at,'actor'=>$actor?trim($actor->voornaam.' '.$actor->name):'Medewerker #'.$row->actor_id,
                    'target'=>$target?trim($target->voornaam.' '.$target->name):'Medewerker #'.($data['staff_id']??'onbekend')];
            });
        return compact('admins','candidates','history');
    }

    public static function change(Request $request,LibraryAccess $access,int $actor,array $data): void
    {
        abort_unless(self::ready(),409,'De migratie voor platformbeheerders ontbreekt.');
        DB::transaction(function()use($request,$access,$actor,$data){
            // Serialize all grants/revocations, then verify the actor again under the lock.
            abort_unless(DB::table('scholen')->where('id',1)->lockForUpdate()->first(['id']),409);
            abort_unless(SchoolContext::platformActor($request,$access)===$actor,403);
            $grant=$data['operation']==='grant';
            if ($grant) {
                [$id,$fingerprint]=explode(':',$data['selection'],2);
                $id=(int)$id;
                $user=self::users()->where('u.id',$id)->lockForUpdate()->first();
                abort_unless(self::eligible($user) && hash_equals(self::fingerprint($user),$fingerprint),422,'Het account is niet meer geschikt. Vernieuw de lijst.');
                abort_if(self::isProtected($id) || DB::table('platform_admin_grants')->where('staff_id',$id)->exists(),409,'Dit account heeft al platformbeheerrechten.');
                DB::table('platform_admin_grants')->insert(['staff_id'=>$id,'fingerprint'=>$fingerprint,'granted_by'=>$actor,'created_at'=>now()]);
            } else {
                $id=(int)$data['staff_id'];
                // The current authorized actor remains in place, so the final admin cannot be removed.
                abort_if($id===$actor || self::isProtected($id),403,'Je eigen rechten en beschermde noodaccounts kunnen hier niet worden ingetrokken.');
                abort_unless(DB::table('platform_admin_grants')->where('staff_id',$id)->delete()===1,404);
            }
            StaffSchoolLinks::audit(1,$actor,$grant?'platform_admin_granted':'platform_admin_revoked',['staff_id'=>$id]);
        },3);
    }
}
