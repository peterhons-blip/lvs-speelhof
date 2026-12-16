<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class StaffSchoolLinks
{
    public static function ready(): bool
    {
        return CentralSchoolSession::enabled() && !LocalSchoolDemo::enabled() && Schema::hasTable('staff_school_links');
    }

    public static function candidates()
    {
        return DB::table('users as u')->join('groups as g','g.id','=','u.groupId')
            ->where('u.allowed_login',1)->where(fn($q)=>$q->whereNull('u.smartschool_active')->orWhere('u.smartschool_active',1))
            ->whereIn('g.groupname',array_values(LibraryAccess::ROLES))
            ->where('u.smartschool_gebruikersnaam','<>','')
            ->select('u.id','u.schoolid','u.smartschool_gebruikersnaam','u.voornaam','u.name','g.groupname');
    }

    public static function fingerprint(object $user): ?string
    {
        $school=(int)$user->schoolid;
        $host=CentralSchoolSession::school($school)?->host;
        if (!$host && $school>1) {
            $host=CentralSchoolSession::platformHost(DB::table('school_portal_settings')->where('school_id',$school)->value('smartschool_host'));
        }
        return $host ? hash('sha256',implode('|',[$school,$user->id,$host,$user->smartschool_gebruikersnaam])) : null;
    }

    public static function audit(int $school,int $actor,string $event,array $details): void
    {
        DB::table('school_portal_audit')->insert(['school_id'=>$school,'actor_id'=>$actor,'event'=>$event,
            'changed_fields'=>json_encode($details,JSON_THROW_ON_ERROR),'created_at'=>now()]);
    }

    public static function link(array $selected,int $actor): void
    {
        DB::transaction(function()use($selected,$actor){
            $uuid=(string)Str::uuid();
            $rows=[];
            ksort($selected);
            foreach ($selected as $school=>$value) {
                if (!$value) continue;
                [$id,$expected]=explode(':',$value,2);
                $user=self::candidates()->where('u.schoolid',(int)$school)->where('u.id',(int)$id)->lockForUpdate()->first();
                abort_unless($user && hash_equals($expected,self::fingerprint($user)??''),422,'Account gewijzigd. Vernieuw de lijst.');
                abort_if(DB::table('staff_school_links')->where('user_id',$id)->exists(),409,'Dit account is al gekoppeld.');
                $rows[]=['person_uuid'=>$uuid,'school_id'=>$user->schoolid,'user_id'=>$user->id,
                    'fingerprint'=>$expected,'created_by'=>$actor,'created_at'=>now()];
            }
            abort_unless(count(array_unique(array_column($rows,'school_id')))===count($rows) && count($rows)>=2,422);
            DB::table('staff_school_links')->insert($rows);
            foreach ($rows as $row) self::audit($row['school_id'],$actor,'staff_linked',[$uuid,$row['user_id']]);
        });
    }

    public static function unlink(string $uuid,int $actor): void
    {
        DB::transaction(function()use($uuid,$actor){
            $query=DB::table('staff_school_links')->where('person_uuid',$uuid);
            $rows=$query->lockForUpdate()->get();
            abort_if($rows->isEmpty(),404);
            foreach ($rows as $row) self::audit($row->school_id,$actor,'staff_unlinked',[$uuid,$row->user_id]);
            $query->delete();
        });
    }

    /** Only a direct, still valid login can be the source of a switch. */
    public static function resolve(array $source,int $school): ?array
    {
        if (isset($source['link_uuid']) || !self::ready() || !($root=CentralSchoolSession::verifiedStaff($source))) return null;
        if ($root['school_id']===$school) return $root;
        if (!($target=CentralSchoolSession::school($school))) return null;
        $from=DB::table('staff_school_links')->where('school_id',$root['school_id'])->where('user_id',$root['local_staff_id'])->first();
        if (!$from || $from->fingerprint!==self::fingerprint((object)['schoolid'=>$from->school_id,'id'=>$from->user_id,
            'smartschool_gebruikersnaam'=>$root['gebruikersnaam']])) return null;
        $to=DB::table('staff_school_links')->where('person_uuid',$from->person_uuid)->where('school_id',$school)->first();
        if (!$to) return null;
        $user=self::candidates()->where('u.schoolid',$school)->where('u.id',$to->user_id)->first();
        if (!$user || $to->fingerprint!==self::fingerprint($user)) return null;
        return ['school_id'=>$school,'principal_type'=>'staff','platform'=>$target->host,
            'local_staff_id'=>(int)$user->id,'id'=>'linked-'.$user->id,'gebruikersnaam'=>$user->smartschool_gebruikersnaam,
            'voornaam'=>$user->voornaam,'naam'=>$user->name,'central_verified_at'=>$root['central_verified_at'],
            'link_uuid'=>$from->person_uuid,'link_origin'=>$root];
    }
}
