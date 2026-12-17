<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

final class AdUnknownAccounts
{
    private static function dateText(mixed $value): ?string
    {
        if (is_array($value) && count($value)===1) $value=reset($value);
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)?$value:null;
    }

    public static function inventory(array $cfg,array $directory): array
    {
        $domain=strtolower($cfg['domain']);
        $years=array_values(array_intersect([1,2,3,4,5,6,7],array_map('intval',$cfg['years'])));
        $students=DB::table('leerlingen')->get(['id','schoolid','active','gebruikersnaam','voornaam','naam']);
        $names=$students->groupBy(fn($s)=>mb_strtolower(trim((string)$s->gebruikersnaam)));
        $users=collect($directory['users']);
        $links=DB::table('ad_student_links')->where('domain',$domain)->pluck('object_guid')->map(fn($g)=>strtolower($g))->all();
        $decisions=DB::table('ad_unknown_accounts')->where('school_id',SchoolContext::id())->where('domain',$domain)->get()->keyBy('object_guid');
        $result=[];
        foreach ($users as $u) {
            $guid=strtolower($u['guid']);$sam=mb_strtolower(trim($u['sam']));$upn=mb_strtolower((string)$u['upn']);
            $decision=$decisions->get($guid);
            $year=AdStudentPreview::campusYear($u['dn'],$cfg['student_ou']);
            $archived=str_ends_with(mb_strtolower($u['dn']),','.mb_strtolower(AdSchoolScope::archive($cfg,SchoolContext::id())));
            if (!in_array($year,$years,true) && !($archived && $decision && $decision->status==='archived')) continue;
            $local=$names->get($sam,collect())->concat($names->get(explode('@',$upn)[0],collect()));
            // New AD accounts use the first 20 characters of a longer LVS username.
            // Treat one unique same-school match as already accounted for.
            $truncated=$students->filter(fn($s)=>(int)$s->schoolid===SchoolContext::id() && AdUsername::matchesLvsUser($sam,(string)$s->gebruikersnaam));
            $local=$local->concat($truncated)->unique('id');
            $sameSchool=$local->filter(fn($s)=>(int)$s->schoolid===SchoolContext::id());
            if ($sameSchool->count()===1 || in_array($guid,$links,true)) continue;
            $candidates=$students->filter(fn($a)=>(bool)AdIdentity::candidates([$u],(string)$a->voornaam,(string)$a->naam));
            $reasons=[];
            if (!preg_match('/^[a-z0-9._-]{1,20}$/D',$sam) || !AdUsername::matchesUpn($sam,$upn,(string)$cfg['upn_suffix'])) $reasons[]='Gebruikersnaam of UPN wijkt af';
            if ($users->filter(fn($a)=>strcasecmp($a['sam'],$sam)===0 || strcasecmp((string)$a['upn'],$upn)===0)->count()!==1) $reasons[]='Dubbele AD-identiteit';
            $uniqueInactive=$candidates->count()===1 && (int)$candidates->first()->schoolid===SchoolContext::id() && (int)$candidates->first()->active===0;
            if ($candidates->contains(fn($a)=>(int)$a->active!==0)) $reasons[]='Mogelijke overeenkomst met actieve LVS-leerling';
            elseif ($candidates->isNotEmpty() && !$uniqueInactive) $reasons[]='Meerdere naamovereenkomsten of andere campus';
            if ($uniqueInactive && DB::table('ad_student_links')->where('school_id',SchoolContext::id())->where('student_id',$candidates->first()->id)->exists()) $reasons[]='Inactieve leerling heeft al een AD-koppeling';
            if ($decision && $decision->username!==$sam) $reasons[]='Gebruikersnaam gewijzigd sinds beslissing';
            if ($decision && $decision->status==='unconfirmed') $reasons[]='Eerdere actie niet bevestigd';
            if ($decision && $decision->status==='archived' && (!$archived || $u['enabled'])) $reasons[]='Archiefstatus gewijzigd';
            $result[]=['guid'=>$guid,'sam'=>$sam,'name'=>(string)$u['name'],'upn'=>$upn,'dn'=>$u['dn'],'year'=>$year,'enabled'=>(bool)$u['enabled'],'created'=>self::dateText($u['created']??null),'last_logon'=>self::dateText($u['last_logon']??null),'matches'=>$candidates->map(fn($a)=>(int)$a->schoolid===SchoolContext::id()?trim($a->voornaam.' '.$a->naam).' ('.($a->active?'actief':'inactief').')':'Overeenkomst bij andere school')->values()->all(),'reasons'=>$reasons,'allowed'=>!$reasons,'status'=>$decision?->status??'new'];
        }
        return collect($result)->sortBy('name',SORT_NATURAL|SORT_FLAG_CASE)->values()->all();
    }

    public static function execute(array $cfg,array $candidate,string $operation): array
    {
        if (!SchoolContext::canRunSchool(SchoolContext::id()) || LocalSchoolDemo::enabled() || !app()->environment('production') || PHP_OS_FAMILY!=='Windows' || ($cfg['auth_mode']??'')!=='service' || !$candidate['allowed'] || !in_array($operation,['archive','delete'],true)) throw new \RuntimeException('gate');
        $groups=DB::table('klassen')->where('schoolid',SchoolContext::id())->pluck('klasnaam')->map(fn($c)=>$cfg['class_map'][$c]['group']??$c)->filter(fn($g)=>in_array(AdStudentPreview::classYear($g),array_map('intval',$cfg['years']),true)&&!preg_match('/(?: LK|^[1-7]de)$/iD',$g))->unique()->values()->all();
        $data=['operation'=>$operation,'group_ou'=>$cfg['group_ou'],'known_groups'=>$groups,'server'=>$cfg['server'],'domain_dn'=>implode(',',array_map(fn($p)=>'DC='.$p,explode('.',$cfg['domain']))),'student_ou'=>$cfg['student_ou'],'archive_ou'=>AdSchoolScope::archive($cfg,SchoolContext::id()),'years'=>array_values(array_intersect([1,2,3,4,5,6,7],array_map('intval',$cfg['years']))),'guid'=>$candidate['guid'],'username'=>$candidate['sam'],'upn'=>$candidate['upn'],'expected_dn'=>$candidate['dn']]+AdStudentPreview::credentials($cfg);
        AdSchoolScope::validate($cfg,SchoolContext::id());
        $p=new Process(['C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe','-NoProfile','-NonInteractive','-File',base_path('scripts/ad/student-departure.ps1')]);
        $p->setInput(json_encode($data,JSON_THROW_ON_ERROR));$p->setTimeout(60);$p->run();
        $r=json_decode($p->getOutput(),true);
        return is_array($r)&&isset($r['status'])?$r:['status'=>'unconfirmed','stage'=>'process'];
    }
}
