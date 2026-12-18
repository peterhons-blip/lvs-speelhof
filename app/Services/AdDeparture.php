<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

final class AdDeparture
{
    /** Only an explicit persistent ObjectGUID link authorizes departure handling.
     *  Never infer a destructive action from a name or an unmatched directory user. */
    /** Register only exact, unique SAM + UPN + structured name matches.
     * This method never writes to AD and never links an unknown account. */
    public static function registerInactive(array $cfg,array $directory,int $actor): int
    {
        $domain=strtolower($cfg['domain']);
        $years=array_values(array_intersect([1,2,3,4,5,6,7],array_map('intval',$cfg['years'])));
        $users=collect($directory['users']);
        $students=DB::table('leerlingen')->get(['id','schoolid','active','gebruikersnaam','voornaam','naam']);
        $byName=$students->groupBy(fn($s)=>mb_strtolower(trim((string)$s->gebruikersnaam)));
        $links=DB::table('ad_student_links')->get();
        $count=0;
        foreach ($students as $student) {
            if ((int)$student->schoolid!==SchoolContext::id() || (int)$student->active!==0 || !trim((string)$student->voornaam) || !trim((string)$student->naam)) continue;
            $username=mb_strtolower(trim((string)$student->gebruikersnaam));
            if (!preg_match('/^[a-z0-9._-]{1,20}$/D',$username) || $byName->get($username,collect())->count()!==1) continue;
            if ($links->contains(fn($l)=>(int)$l->school_id===SchoolContext::id() && (int)$l->student_id===(int)$student->id)) continue;
            $matches=$users->filter(fn($u)=>strcasecmp($u['sam'],$username)===0 || strcasecmp((string)$u['upn'],$username.'@'.$cfg['upn_suffix'])===0);
            if ($matches->count()!==1) continue;
            $u=$matches->first();
            if (strcasecmp($u['sam'],$username)!==0 || strcasecmp((string)$u['upn'],$username.'@'.$cfg['upn_suffix'])!==0 || !in_array(AdStudentPreview::campusYear($u['dn'],$cfg['student_ou']),$years,true)) continue;
            if (AdIdentity::normalize((string)($u['first']??''))!==AdIdentity::normalize($student->voornaam) || AdIdentity::normalize((string)($u['last']??''))!==AdIdentity::normalize($student->naam)) continue;
            $guid=strtolower($u['guid']);
            if ($links->contains(fn($l)=>strcasecmp($l->domain,$domain)===0 && strcasecmp($l->object_guid,$guid)===0)) continue;
            if (DB::table('ad_identity_exclusions')->where('domain',$domain)->where('object_guid',$guid)->exists()) continue;
            // Do not link a name candidate of an active pupil with a different login.
            if ($students->contains(fn($a)=>(int)$a->active===1 && (bool)AdIdentity::candidates([$u],(string)$a->voornaam,(string)$a->naam))) continue;
            $count+=DB::table('ad_student_links')->insertOrIgnore(['school_id'=>SchoolContext::id(),'student_id'=>$student->id,'domain'=>$domain,'object_guid'=>$guid,'actor_id'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
        }
        return $count;
    }

    /** Return candidates excluded by automatic registration, with hard blockers separate from name differences. */
    public static function exceptions(array $cfg,array $directory): array
    {
        $domain=strtolower($cfg['domain']);
        $years=array_values(array_intersect([1,2,3,4,5,6,7],array_map('intval',$cfg['years'])));
        $students=DB::table('leerlingen')->get(['id','schoolid','active','gebruikersnaam','voornaam','naam']);
        $byName=$students->groupBy(fn($s)=>mb_strtolower(trim((string)$s->gebruikersnaam)));
        $users=collect($directory['users']);
        $links=DB::table('ad_student_links')->get();
        $exclusions=DB::table('ad_identity_exclusions')->where('domain',$domain)->pluck('object_guid')->map(fn($g)=>strtolower($g))->all();
        $result=[];
        foreach ($users as $u) {
            if (!in_array(AdStudentPreview::campusYear($u['dn'],$cfg['student_ou']),$years,true)) continue;
            $username=mb_strtolower(trim((string)$u['sam']));
            $matches=$byName->get($username,collect());
            $inactive=$matches->filter(fn($s)=>(int)$s->schoolid===SchoolContext::id() && (int)$s->active===0);
            if ($inactive->isEmpty()) continue;
            $guid=strtolower($u['guid']);
            $student=$inactive->first();
            $link=$links->first(fn($l)=>(int)$l->school_id===SchoolContext::id() && (int)$l->student_id===(int)$student->id);
            if ($link && strcasecmp($link->domain,$domain)===0 && strcasecmp($link->object_guid,$guid)===0 && DB::table('ad_departure_tracking')->where('school_id',SchoolContext::id())->where('student_id',$student->id)->exists()) continue;
            $block=[];
            if ($matches->count()!==1) $block[]='Meerdere LVS-records met dezelfde gebruikersnaam';
            if (!preg_match('/^[a-z0-9._-]{1,20}$/D',$username)) $block[]='Ongeldige gebruikersnaam';
            if ($users->filter(fn($a)=>strcasecmp($a['sam'],$username)===0 || strcasecmp((string)$a['upn'],$username.'@'.$cfg['upn_suffix'])===0)->count()!==1) $block[]='Conflicterende AD-identiteit';
            if ($link && (strcasecmp($link->domain,$domain)!==0 || strcasecmp($link->object_guid,$guid)!==0)) $block[]='Leerling heeft een andere AD-koppeling';
            if ($links->contains(fn($l)=>strcasecmp($l->domain,$domain)===0 && strcasecmp($l->object_guid,$guid)===0 && ((int)$l->school_id!==SchoolContext::id() || (int)$l->student_id!==(int)$student->id))) $block[]='AD-account is al aan een andere leerling gekoppeld';
            if (in_array($guid,$exclusions,true)) $block[]='Eerdere beslissing: naamgenoot';
            if ($students->contains(fn($a)=>(int)$a->active===1 && (bool)AdIdentity::candidates([$u],(string)$a->voornaam,(string)$a->naam))) $block[]='Naam komt ook overeen met een actieve leerling';
            $reasons=$block;
            if (strcasecmp((string)$u['upn'],$username.'@'.$cfg['upn_suffix'])!==0) $reasons[]='UPN wijkt af';
            if (AdIdentity::normalize((string)($u['first']??''))!==AdIdentity::normalize((string)$student->voornaam) || AdIdentity::normalize((string)($u['last']??''))!==AdIdentity::normalize((string)$student->naam)) $reasons[]='Voornaam of achternaam wijkt af';
            $result[]=['id'=>(int)$student->id,'guid'=>$guid,'lvs_name'=>trim($student->voornaam.' '.$student->naam),'ad_name'=>trim(($u['first']??'').' '.($u['last']??''))?:$u['name'],'sam'=>$username,'upn'=>(string)$u['upn'],'dn'=>$u['dn'],'enabled'=>(bool)$u['enabled'],'reasons'=>$reasons?:['Nog niet geregistreerd'],'allowed'=>!$block];
        }
        return $result;
    }

    public static function waitingPeriodPassed(object $departure,string $cutoff,int $days): bool
    {
        return $departure->first_seen<=$cutoff && $departure->observations>=($days+1);
    }

    public static function observe(array $cfg,array $directory,string $day): array
    {
        $table=DB::table('ad_departure_tracking')->where('school_id',SchoolContext::id());
        $links=DB::table('ad_student_links')->where('school_id',SchoolContext::id())->where('domain',strtolower($cfg['domain']))->get();
        $users=collect($directory['users'])->keyBy(fn($u)=>strtolower($u['guid']));
        $eligible=[];
        foreach ($links as $link) {
            $student=DB::table('leerlingen')->where('schoolid',SchoolContext::id())->where('id',$link->student_id)->first();
            $existing=(clone $table)->where('student_id',$link->student_id)->first();
            if (!$student) continue;
            if ($student->active) {
                if ($existing && $existing->status!=='unconfirmed') (clone $table)->where('id',$existing->id)->update(['status'=>in_array($existing->status,['archived','returned'],true)?'returned':($existing->status==='disabled'?'review':($existing->status==='reactivated'?'reactivated':'cancelled')),'updated_at'=>now()]);
                continue;
            }
            $username=mb_strtolower(trim((string)$student->gebruikersnaam));
            $guid=strtolower($link->object_guid);
            $u=$users->get($guid);
            if (!$u || !preg_match('/^[a-z0-9._-]{1,100}$/D',$username) || !in_array(AdStudentPreview::campusYear($u['dn'],$cfg['student_ou']),[1,2,3,4,5,6,7],true) || !in_array(AdStudentPreview::campusYear($u['dn'],$cfg['student_ou']),array_map('intval',$cfg['years']),true) || (strcasecmp($u['sam'],$username)!==0 && strcasecmp((string)$u['upn'],$username.'@'.$cfg['upn_suffix'])!==0) || DB::table('leerlingen')->where('gebruikersnaam',$username)->count()!==1 || DB::table('ad_student_links')->where('domain',strtolower($cfg['domain']))->where('object_guid',$guid)->count()!==1) {
                if ($existing && $existing->status==='pending') (clone $table)->where('id',$existing->id)->update(['status'=>'review','updated_at'=>now()]);
                continue;
            }
            if (!$u['enabled'] && !$existing) {
                DB::table('ad_departure_tracking')->insertOrIgnore(['school_id'=>SchoolContext::id(),'student_id'=>$student->id,'domain'=>strtolower($cfg['domain']),'object_guid'=>$guid,'username'=>$username,'first_seen'=>$day,'last_seen'=>$day,'observations'=>1,'status'=>'disabled','created_at'=>now(),'updated_at'=>now()]);
                continue; // Manual archive only; never auto-enable an externally disabled account.
            }
            if (!$u['enabled']) continue;
            if (!$existing || $existing->status!=='pending' || $existing->object_guid!==$guid || $existing->username!==$username || $existing->domain!==strtolower($cfg['domain'])) {
                if ($existing && in_array($existing->status,['disabled','archived','returned','unconfirmed','deleted'],true)) continue;
                DB::table('ad_departure_tracking')->updateOrInsert(['school_id'=>SchoolContext::id(),'student_id'=>$student->id],['domain'=>strtolower($cfg['domain']),'object_guid'=>$guid,'username'=>$username,'first_seen'=>$day,'last_seen'=>$day,'observations'=>1,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]);
            } elseif ($existing->last_seen!==$day) {
                $consecutive=\Illuminate\Support\Carbon::parse($existing->last_seen)->addDay()->format('Y-m-d')===$day;
                (clone $table)->where('id',$existing->id)->update(['first_seen'=>$consecutive?$existing->first_seen:$day,'last_seen'=>$day,'observations'=>$consecutive?$existing->observations+1:1,'updated_at'=>now()]);
            }
            $eligible[]=$student->id;
        }
        // Interrupted observations restart the waiting period on the next valid observation.
        (clone $table)->where('status','pending')->whereNotIn('student_id',$eligible)->update(['status'=>'review','updated_at'=>now()]);
        return (clone $table)->where('status','pending')->whereIn('student_id',$eligible)->orderBy('first_seen')->get()->all();
    }

    public static function archiveStage(string $domain,string $guid,string $ou): string
    {
        return 'lvs-disabled:'.hash('sha256',strtolower($domain.'|'.$guid.'|'.$ou));
    }

    public static function disable(array $cfg,object $row,string $operation='archive'): array
    {
        if (!in_array($operation,['archive','delete'],true)) throw new \RuntimeException('operation');
        if (!SchoolContext::canRunSchool(SchoolContext::id()) || LocalSchoolDemo::enabled() || !app()->environment('production') || PHP_OS_FAMILY!=='Windows' || ($cfg['auth_mode']??'')!=='service') throw new \RuntimeException('departure gate');
        $student=DB::table('leerlingen')->where('schoolid',SchoolContext::id())->where('id',$row->student_id)->first();
        if (!$student || $student->active || strcasecmp(trim($student->gebruikersnaam),$row->username)!==0 || DB::table('leerlingen')->where('gebruikersnaam',$row->username)->count()!==1) throw new \RuntimeException('departure identity');
        if (DB::table('ad_student_links')->where('school_id',SchoolContext::id())->where('student_id',$row->student_id)->where('domain',$row->domain)->where('object_guid',$row->object_guid)->count()!==1 || DB::table('ad_student_links')->where('domain',$row->domain)->where('object_guid',$row->object_guid)->count()!==1 || $row->domain!==strtolower($cfg['domain'])) throw new \RuntimeException('departure link');
        $knownGroups=DB::table('klassen')->where('schoolid',SchoolContext::id())->pluck('klasnaam')->map(fn($c)=>$cfg['class_map'][$c]['group']??$c)->filter(fn($g)=>in_array(AdStudentPreview::classYear($g),array_map('intval',$cfg['years']),true) && !preg_match('/(?: LK|^[1-7]de)$/iD',$g))->unique()->values()->all();
        $data=['operation'=>$operation,'group_ou'=>$cfg['group_ou'],'known_groups'=>$knownGroups,'server'=>$cfg['server'],'domain_dn'=>implode(',',array_map(fn($p)=>'DC='.$p,explode('.',$cfg['domain']))),'student_ou'=>$cfg['student_ou'],'archive_ou'=>AdSchoolScope::archive($cfg,SchoolContext::id()),'years'=>array_values(array_intersect([1,2,3,4,5,6,7],array_map('intval',$cfg['years']))),'guid'=>$row->object_guid,'username'=>$row->username,'upn'=>$row->username.'@'.$cfg['upn_suffix']]+AdStudentPreview::credentials($cfg);
        AdSchoolScope::validate($cfg,SchoolContext::id());
        $p=new Process(['C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe','-NoProfile','-NonInteractive','-File',base_path('scripts/ad/student-departure.ps1')]);
        $p->setInput(json_encode($data,JSON_THROW_ON_ERROR));$p->setTimeout(60);$p->run();
        $r=json_decode($p->getOutput(),true);
        if ($operation==='archive' && ($r['status']??null)==='success') {
            $r['stage']=($r['was_enabled']??null)===true && strcasecmp($r['object_guid']??'',$row->object_guid)===0
                ? self::archiveStage($row->domain,$row->object_guid,$data['archive_ou']) : 'disable_unverified';
        }
        return is_array($r)&&isset($r['status'])?$r:['status'=>'unconfirmed','stage'=>'process'];
    }
}
