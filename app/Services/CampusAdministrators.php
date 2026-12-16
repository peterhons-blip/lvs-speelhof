<?php

namespace App\Services;

use Illuminate\Support\Facades\{DB,Hash};
use Illuminate\Support\Str;

class CampusAdministrators
{
    public function candidates(int $school): array
    {
        if (!app()->environment('production') || LocalSchoolDemo::enabled() || $school<1) throw new \RuntimeException();
        [$client,$code,$sync]=SchoolReadiness::syncSource($school);
        $exclude=array_map('mb_strtolower',SchoolPortalSettings::splitIdentifiers($sync->service_accounts??null));
        $people=[];
        foreach (($sync->groups??[$sync->teacher_group=>'leerkracht',$sync->administration_group=>'administratie']) as $group=>$role) {
            $raw=$client->getAllAccountsExtended($code,(string)$group,'1');
            $rows=is_array($raw)?$raw:json_decode(str_replace(':"""',':""',(string)$raw),true,512,JSON_THROW_ON_ERROR);
            if (!is_array($rows) || !array_is_list($rows) || !$rows) throw new \RuntimeException();
            $seen=[];
            foreach ($rows as $row) {
                $username=mb_strtolower(trim((string)($row['gebruikersnaam']??'')));
                $type=mb_strtolower(trim((string)($row['basisrol']??'')));
                if (in_array($type,['1','leerling','student','ouder','coaccount'],true)) throw new \RuntimeException();
                if ($username==='' || mb_strlen($username)>50 || in_array($username,$exclude,true)
                    || in_array($username,['ict','bib','lvs','beleid'],true)) continue;
                $person=['username'=>$username,'first'=>trim((string)($row['voornaam']??'')),
                    'last'=>trim((string)($row['naam']??'')),'email'=>trim((string)($row['emailadres']??''))];
                if (!$person['first'] || !$person['last']) continue;
                if (isset($seen[$username]) || (isset($people[$username]) && $people[$username]['person']!==$person)) throw new \RuntimeException();
                $seen[$username]=true;
                $people[$username]=compact('person','role');
            }
        }
        $result=[];
        foreach ($people as $entry) {
            $p=$entry['person'];
            $key=hash_hmac('sha256',json_encode([$school,$entry],JSON_THROW_ON_ERROR),config('app.key'));
            $result[$key]=$entry+['label'=>$p['last'].' '.$p['first'].' ('.$p['username'].')'];
        }
        uasort($result,fn($a,$b)=>strnatcasecmp($a['label'],$b['label']));
        return $result;
    }

    public function change(int $school,int $actor,?string $selection,?int $grant): void
    {
        $entry=$selection!==null?($this->candidates($school)[$selection]??null):null;
        abort_unless($grant || $entry,422);
        DB::transaction(function() use($school,$actor,$entry,$grant){
            abort_unless($school>=1 && SchoolContext::mayManagePlatform($actor)
                && DB::table('scholen')->where('id',$school)->lockForUpdate()->first(),403);
            $ict=DB::table('groups')->whereIn('groupname',['ICT-coördinator','ict_coordinator'])->sole()->id;
            $users=DB::table('users')->where('schoolid',$school);
            $grants=DB::table('campus_admin_grants')->where('school_id',$school);
            if ($grant) {
                $link=$grants->where('id',$grant)->lockForUpdate()->first();
                abort_unless($link,404);
                $id=$link->user_id;
                $user=$users->where('id',$id)->lockForUpdate()->first();
                abort_unless($user && (int)$user->groupId===(int)$ict,409);
                if (SchoolContext::canRunSchool($school)) {
                    abort_if((int)$id===$actor || SchoolContext::mayManagePlatform((int)$id),403);
                    abort_unless(DB::table('users')->where('schoolid',$school)->where('id','<>',$id)->where('groupId',$ict)
                        ->where('allowed_login',1)->where('smartschool_active',1)->exists(),409);
                }
                $users->update(['groupId'=>$link->previous_group,'allowed_login'=>($user->allowed_login && $user->smartschool_active && $link->previous_login)?1:0,'updated_at'=>now()]);
                $grants->delete();
            } else {
                abort_if(SchoolReadiness::state($school)==='blocked',403);
                $p=$entry['person'];
                $username=$p['username'];
                $matches=(clone $users)->whereRaw('LOWER(TRIM(smartschool_gebruikersnaam)) = ?',[$username])->lockForUpdate()->get();
                abort_if($matches->count()>1,409);
                $user=$matches->first();
                $fields=['groupId'=>$ict,'allowed_login'=>1,'smartschool_active'=>1,'updated_at'=>now()];
                if ($user) {
                    abort_unless((int)$user->smartschool_active===1 && (int)$user->groupId!==(int)$ict,409);
                    $id=$user->id;
                    if (SchoolContext::canRunSchool($school)) abort_if(SchoolContext::mayManagePlatform((int)$id) || !(int)$user->allowed_login,403);
                    $previous=$user->groupId;
                    $users->where('id',$id)->update($fields);
                } else {
                    $previous=DB::table('groups')->where('groupname',$entry['role'])->sole()->id;
                    $id=DB::table('users')->insertGetId($fields+['schoolid'=>$school,'smartschool_gebruikersnaam'=>$username,
                        'gebruikersnaam'=>'ss-pending-'.substr(hash('sha256',$school.':'.$username),0,32),
                        'voornaam'=>$p['first'],'name'=>$p['last'],'email'=>StaffAccountIdentity::emailForNewAccount($school,$username,$p['email']),
                        'password'=>Hash::make(Str::random(64)),'created_at'=>now()]);
                }
                if (SchoolContext::canRunSchool($school)) abort_if(SchoolContext::mayManagePlatform((int)$id),403);
                DB::table('campus_admin_grants')->insert(['school_id'=>$school,'user_id'=>$id,'actor_id'=>$actor,
                    'previous_group'=>$previous,'previous_login'=>(int)($user->allowed_login??0),'created_at'=>now()]);
            }
            DB::table('school_portal_audit')->insert(['school_id'=>$school,'actor_id'=>$actor,
                'event'=>$grant?'ict_revoked':'ict_granted','changed_fields'=>json_encode(['groupId','allowed_login','user:'.$id]),'created_at'=>now()]);
        });
    }
}
