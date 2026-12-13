<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

final class AdStudentPreview
{
    public static function defaults(): array
    {
        return ['server'=>'SRV-AD.ad.atheneumsinttruiden.be','domain'=>'ad.atheneumsinttruiden.be',
            'student_ou'=>'OU=Leerlingen,DC=ad,DC=atheneumsinttruiden,DC=be',
            'group_ou'=>'OU=Groepen,DC=ad,DC=atheneumsinttruiden,DC=be',
            'upn_suffix'=>'atheneumsinttruiden.be','change_password'=>true,'class_map'=>[]];
    }

    // Campus boundary: only direct year branches 3de through 7de are managed.
    public static function campusYear(string $dn,string $root): ?int
    {
        $suffix=','.mb_strtolower($root);
        $dn=mb_strtolower($dn);
        if (!str_ends_with($dn,$suffix)) return null;
        $relative=substr($dn,0,-strlen($suffix));
        if (preg_match('/(?:^|(?<!\\\\),)ou=([1-7])de$/D',$relative,$m)) return (int)$m[1];
        return null;
    }

    public static function compare(array $config): array
    {
        if (SchoolContext::id()!==1 || !SchoolContext::canRunSchool(1) || LocalSchoolDemo::enabled()) throw new \RuntimeException('AD-controle niet vrijgegeven.');
        if (PHP_OS_FAMILY!=='Windows') throw new \RuntimeException('AD-controle vereist Windows met de ActiveDirectory PowerShell-module.');
        $students=DB::table('leerlingen as l')->leftJoin('klassen as k',function($join){
            $join->on('k.id','=','l.klasid')->where('k.schoolid',1);
        })->where('l.schoolid',1)->where('l.active',1)->orderBy('l.id')->get(['l.id','l.gebruikersnaam','l.voornaam','l.naam','k.klasnaam']);
        if (!$students->count()) throw new \RuntimeException('Geen actieve leerlingen gevonden. Controle afgebroken.');
        $process=new Process(['C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe','-NoProfile','-NonInteractive','-File',base_path('scripts/ad/student-preview.ps1')]);
        $process->setInput(json_encode(['server'=>$config['server'],'domain_dn'=>implode(',',array_map(fn($part)=>'DC='.$part,explode('.',$config['domain']))),'student_ou'=>$config['student_ou'],'group_ou'=>$config['group_ou']],JSON_THROW_ON_ERROR));
        $process->setTimeout(90);
        $process->run();
        if (!$process->isSuccessful()) throw new \RuntimeException('AD-opvraag mislukt. Controleer RSAT, DNS, verbinding en leesrechten van het Windows-serviceaccount.');
        $ad=json_decode($process->getOutput(),true,512,JSON_THROW_ON_ERROR);
        if (!isset($ad['users'],$ad['ous'],$ad['groups']) || !is_array($ad['users']) || !is_array($ad['ous']) || !is_array($ad['groups'])) throw new \RuntimeException('AD gaf geen volledige inventaris terug.');
        $allUsers=collect($ad['users']);
        $campusUsers=$allUsers->filter(fn($u)=>in_array(self::campusYear($u['dn'],$config['student_ou']),[3,4,5,6,7],true));
        $tichelrij=$allUsers->filter(fn($u)=>in_array(self::campusYear($u['dn'],$config['student_ou']),[1,2],true));
        $otherOu=$allUsers->count()-$campusUsers->count()-$tichelrij->count();
        $users=$allUsers->groupBy(fn($u)=>mb_strtolower($u['sam']));
        $ous=collect($ad['ous'])->map(fn($u)=>mb_strtolower($u))->flip();
        $allGroups=collect($ad['groups'])->keyBy(fn($g)=>mb_strtolower($g['dn']));
        $classGroups=collect($ad['groups'])->filter(fn($g)=>($g['category']??'')==='Security' && preg_match('/^[3-7][\\pL\\pN ._-]+$/uD',$g['name']) && !preg_match('/(?: LK|^[1-7]de)$/iD',$g['name']))->values();
        $groups=$classGroups->groupBy(fn($g)=>mb_strtolower($g['name']));
        $knownClasses=$students->pluck('klasnaam')->filter(fn($c)=>preg_match('/^[3-7][\\pL\\pN ._-]+$/uD',(string)$c))->unique()->sort()->values()->all();
        $localCounts=$students->groupBy(fn($s)=>mb_strtolower(trim((string)$s->gebruikersnaam)))->map->count();
        $result=[];
        foreach ($students as $student) {
            $username=mb_strtolower(trim((string)$student->gebruikersnaam));$class=(string)$student->klasnaam;
            $name=trim($student->voornaam.' '.$student->naam);
            $actions=[];$target='';$groupName='';$current='';
            if (preg_match('/^[12]/D',$class)) { continue; }
            if (!preg_match('/^[a-z0-9._-]{1,20}$/D',$username) || $localCounts[$username]!==1 || !preg_match('/^([3-7])[\pL\pN ._-]+$/uD',$class,$m)) {
                $actions[]='Handmatige controle: gebruikersnaam of klas';
            } else {
                $map=$config['class_map'][$class]??[];
                $target=$map['ou']??('OU='.$class.',OU='.$m[1].'de,'.$config['student_ou']);
                $groupName=$map['group']??$class;
                $matches=$users->get($username,collect());$groupMatches=$groups->get(mb_strtolower($groupName),collect());
                if (!in_array(self::campusYear($target,$config['student_ou']),[3,4,5,6,7],true)) {
                    $actions[]='Doel-OU buiten Speelhof: geen actie';
                    $result[]=['name'=>$name,'username'=>$username,'class'=>$class,'target'=>$target,'group'=>$groupName,'current'=>$current,'actions'=>$actions];
                    continue;
                }
                if (!$ous->has(mb_strtolower($target))) $actions[]='Klas-OU ontbreekt';
                if ($groupMatches->count()!==1) $actions[]='Klasgroep ontbreekt of is dubbel';
                if ($matches->count()>1) $actions[]='Dubbele AD-identiteit';
                elseif ($matches->isEmpty()) $actions[]='Account niet gevonden in leerlingen-OU (domeincontrole nodig)';
                else {
                    $user=$matches->first();$current=$user['dn'];
                    if (!in_array(self::campusYear($current,$config['student_ou']),[3,4,5,6,7],true)) {
                        $actions[]='AD-account buiten Speelhof: handmatige controle, geen actie';
                        $result[]=['name'=>$name,'username'=>$username,'class'=>$class,'target'=>$target,'group'=>$groupName,'current'=>$current,'actions'=>$actions];
                        continue;
                    }
                    if (!str_ends_with(mb_strtolower($current),','.mb_strtolower($target))) $actions[]='OU controleren / verplaatsen';
                    if (!$user['enabled']) $actions[]='AD-account uitgeschakeld';
                    $direct=array_map('mb_strtolower',$user['groups']);
                    $effective=[];$pending=$direct;
                    while ($pending) {
                        $dn=array_pop($pending);
                        if (isset($effective[$dn])) continue;
                        $effective[$dn]=true;
                        foreach (($allGroups->get($dn)['parents']??[]) as $parent) $pending[]=mb_strtolower($parent);
                    }
                    if ($groupMatches->count()===1) {
                        $groupDn=mb_strtolower($groupMatches->first()['dn']);
                        if (!isset($effective[$groupDn])) $actions[]='Klaslidmaatschap controleren / toevoegen';
                        elseif (!in_array($groupDn,$direct,true)) $actions[]='Indirect klaslidmaatschap via groepsnesting (behouden)';
                    }
                    // Only report memberships of known class groups; never propose removal of unrelated groups.
                    foreach ($knownClasses as $other) {
                        $otherName=$config['class_map'][$other]['group']??$other;
                        if (strcasecmp($otherName,$groupName)===0) continue;
                        $old=$groups->get(mb_strtolower($otherName),collect());
                        if ($old->count()===1 && in_array(mb_strtolower($old->first()['dn']),array_map('mb_strtolower',$user['groups']),true)) $actions[]='Oude klasgroep controleren: '.$otherName;
                    }
                }
            }
            $result[]=['name'=>$name,'username'=>$username,'class'=>$class,'target'=>$target,'group'=>$groupName,'current'=>$current,'actions'=>$actions];
        }
        $inactive=DB::table('leerlingen')->where('schoolid',1)->where('active',0)->pluck('gebruikersnaam')->map(fn($u)=>mb_strtolower(trim((string)$u)))->flip();
        $unmatchedUsers=$campusUsers->filter(fn($u)=>!$localCounts->has(mb_strtolower($u['sam'])));
        $former=$unmatchedUsers->filter(fn($u)=>$inactive->has(mb_strtolower($u['sam'])))->count();
        return ['rows'=>$result,'ad_count'=>$campusUsers->count(),'total_ad'=>$allUsers->count(),
            'tichelrij'=>$tichelrij->count(),'other_ou'=>$otherOu,'unmatched'=>$unmatchedUsers->count(),
            'former'=>$former,'unknown'=>$unmatchedUsers->count()-$former,
            'classes'=>$knownClasses,'ous'=>collect($ad['ous'])->filter(fn($dn)=>in_array(self::campusYear($dn,$config['student_ou']),[3,4,5,6,7],true))->values()->all(),
            'class_groups'=>$classGroups->pluck('name')->sort()->values()->all()];
    }
}
