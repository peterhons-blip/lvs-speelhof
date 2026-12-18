<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

final class AdStudentPreview
{
    public static function defaults(): array
    {
        return ['auth_mode'=>'windows','service_username'=>'','years'=>[3,4,5,6,7],'server'=>'SRV-AD.ad.atheneumsinttruiden.be','domain'=>'ad.atheneumsinttruiden.be',
            'student_ou'=>'OU=Leerlingen,DC=ad,DC=atheneumsinttruiden,DC=be',
            'group_ou'=>'OU=Groepen,DC=ad,DC=atheneumsinttruiden,DC=be',
            'upn_suffix'=>'atheneumsinttruiden.be','change_password'=>false,'password_never_expires'=>true,'cannot_change_password'=>false,'account_enabled'=>true,'account_expiry'=>null,'title'=>'Leerling','department'=>'Speelhof','company'=>'Atheneum Sint-Truiden','description'=>'','check_password_options'=>false,'check_organization'=>false,'class_map'=>[]];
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

    public static function classYear(string $name): ?int
    {
        return preg_match('/^([1-7])[\pL\pN ._-]+$/uD',$name,$m)?(int)$m[1]:null;
    }

    public static function credentials(array $config): array
    {
        if (($config['auth_mode']??'windows')!=='service') return [];
        $secret=DB::table('ad_sync_settings')->where('school_id',SchoolContext::id())->value('configuration');
        $stored=json_decode((string)$secret,true,512,JSON_THROW_ON_ERROR);
        if (empty($stored['service_password']) || empty($config['service_username']) || ($stored['server']??null)!==$config['server'] || ($stored['domain']??null)!==$config['domain'] || ($stored['service_username']??null)!==$config['service_username']) throw new \RuntimeException('Serviceaccount niet volledig ingesteld.');
        return ['credential_user'=>$config['service_username'],'credential_password'=>\Illuminate\Support\Facades\Crypt::decryptString($stored['service_password'])];
    }

    public static function readDirectory(array $config,bool $connectionOnly=true): array
    {
        if (!SchoolContext::canRunSchool(SchoolContext::id()) || LocalSchoolDemo::enabled() || PHP_OS_FAMILY!=='Windows') throw new \RuntimeException('AD-controle niet vrijgegeven op deze omgeving.');
        AdSchoolScope::validate($config,SchoolContext::id());
        $process=new Process(['C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe','-NoProfile','-NonInteractive','-File',base_path('scripts/ad/student-preview.ps1')]);
        $process->setInput(json_encode(['connection_only'=>$connectionOnly,'campus_scoped'=>SchoolContext::id()!==1,'archive_ou'=>AdSchoolScope::archive($config,SchoolContext::id()),'years'=>$config['years'],'server'=>$config['server'],'domain_dn'=>implode(',',array_map(fn($part)=>'DC='.$part,explode('.',$config['domain']))),'student_ou'=>$config['student_ou'],'group_ou'=>$config['group_ou']]+self::credentials($config),JSON_THROW_ON_ERROR));
        $process->setTimeout($connectionOnly?25:90);
        $process->run();
        if (!$process->isSuccessful()) throw new \RuntimeException('AD-opvraag mislukt. Controleer RSAT, DNS, verbinding en leesrechten van het Windows-serviceaccount.');
        $ad=json_decode($process->getOutput(),true,512,JSON_THROW_ON_ERROR);

        if (!is_array($ad)) throw new \RuntimeException('Geen geldige AD-respons.');
        return $ad;
    }

    public static function students()
    {
        return DB::table('leerlingen as l')->leftJoin('klassen as k',function($join){
            $join->on('k.id','=','l.klasid')->where('k.schoolid',SchoolContext::id());
        })->where('l.schoolid',SchoolContext::id())->where('l.active',1)->orderBy('l.id')->get(['l.id','l.gebruikersnaam','l.voornaam','l.naam','k.klasnaam']);
    }

    public static function compare(array $config): array
    {
        $years=array_map('intval',$config['years']??[]);
        if (!$years || array_diff($years,[1,2,3,4,5,6,7])) throw new \RuntimeException('Ongeldig schoolbereik.');
        if (!SchoolContext::canRunSchool(SchoolContext::id()) || LocalSchoolDemo::enabled()) throw new \RuntimeException('AD-controle niet vrijgegeven.');
        if (PHP_OS_FAMILY!=='Windows') throw new \RuntimeException('AD-controle vereist Windows met de ActiveDirectory PowerShell-module.');
        $students=self::students();
        if (!$students->count()) throw new \RuntimeException('Geen actieve leerlingen gevonden. Controle afgebroken.');
        return self::compareInventory($config,$years,$students,self::readDirectory($config,false));
    }

    private static function compareInventory(array $config,array $years,\Illuminate\Support\Collection $students,array $ad): array
    {
        if (!isset($ad['users'],$ad['ous'],$ad['groups']) || !is_array($ad['users']) || !is_array($ad['ous']) || !is_array($ad['groups'])) throw new \RuntimeException('AD gaf geen volledige inventaris terug.');
        $allUsers=collect($ad['users']);
        if (SchoolContext::id()!==1) $allUsers=$allUsers->filter(fn($u)=>in_array(self::campusYear($u['dn'],$config['student_ou']),$years,true));
        $campusUsers=$allUsers->filter(fn($u)=>in_array(self::campusYear($u['dn'],$config['student_ou']),$years,true));
        $tichelrij=$allUsers->filter(fn($u)=>self::campusYear($u['dn'],$config['student_ou'])!==null && !in_array(self::campusYear($u['dn'],$config['student_ou']),$years,true));
        $studentUsers=$allUsers->filter(fn($u)=>str_ends_with(mb_strtolower($u['dn']),','.mb_strtolower($config['student_ou'])));
        $otherOu=$studentUsers->count()-$campusUsers->count()-$tichelrij->count();
        $users=$allUsers->groupBy(fn($u)=>mb_strtolower($u['sam']));
        $upns=$allUsers->filter(fn($u)=>!empty($u['upn']))->groupBy(fn($u)=>mb_strtolower($u['upn']));
        $ous=collect($ad['ous'])->map(fn($u)=>mb_strtolower($u))->flip();
        $allGroups=collect($ad['groups'])->keyBy(fn($g)=>mb_strtolower($g['dn']));
        $classGroups=collect($ad['groups'])->filter(fn($g)=>($g['category']??'')==='Security' && in_array(self::classYear($g['name']),$years,true) && !preg_match('/(?: LK|^[1-7]de)$/iD',$g['name']))->values();
        $groups=$classGroups->groupBy(fn($g)=>mb_strtolower($g['name']));
        $knownClasses=$students->pluck('klasnaam')->filter(fn($c)=>in_array(self::classYear((string)$c),$years,true))->unique()->sort()->values()->all();
        $localCounts=$students->groupBy(fn($s)=>mb_strtolower(trim((string)$s->gebruikersnaam)))->map->count();
        $links=DB::table('ad_student_links')->where('school_id',SchoolContext::id())->get()->keyBy('student_id');
        $exclusions=DB::table('ad_identity_exclusions')->where('school_id',SchoolContext::id())->where('domain',strtolower($config['domain']))->get()->groupBy('student_id');
        $byGuid=$allUsers->keyBy(fn($u)=>strtolower($u['guid']));
        $result=[];
        foreach ($students as $student) {
            $username=mb_strtolower(trim((string)$student->gebruikersnaam));$class=(string)$student->klasnaam;
            $name=trim($student->voornaam.' '.$student->naam);
            $actions=[];$target='';$groupName='';$current='';$candidates=[];$candidateDetails=[];
            $year=self::classYear($class);
            if ($year!==null && !in_array($year,$years,true)) continue;
            if (!preg_match('/^[a-z0-9._-]{1,100}$/D',$username) || $localCounts[$username]!==1 || $year===null) {
                $actions[]='Handmatige controle: gebruikersnaam of klas';
            } else {
                $map=$config['class_map'][$class]??[];
                $target=$map['ou']??('OU='.$class.',OU='.$year.'de,'.$config['student_ou']);
                $groupName=$map['group']??$class;
                $adUsername=AdUsername::forStudent($username);
                $matches=$users->get($username,collect())
                    ->concat($users->get($adUsername,collect()))
                    ->concat($upns->get($username.'@'.mb_strtolower($config['upn_suffix']),collect()))
                    ->concat($upns->get($adUsername.'@'.mb_strtolower($config['upn_suffix']),collect()))
                    ->unique('dn')->values();$groupMatches=$groups->get(mb_strtolower($groupName),collect());
                if (!in_array(self::campusYear($target,$config['student_ou']),$years,true)) {
                    $actions[]='Doel-OU buiten schoolbereik: geen actie';
                    $result[]=['id'=>$student->id,'candidates'=>[],'name'=>$name,'username'=>$username,'class'=>$class,'target'=>$target,'group'=>$groupName,'current'=>$current,'actions'=>$actions];
                    continue;
                }
                if (!$ous->has(mb_strtolower($target))) $actions[]='Klas-OU ontbreekt';
                if ($groupMatches->count()!==1) $actions[]='Klasgroep ontbreekt of is dubbel';
                $link=$links->get($student->id);
                if ($link) {
                    $linked=strcasecmp($link->domain,$config['domain'])===0?$byGuid->get(strtolower($link->object_guid)):null;
                    if (!$linked || $matches->contains(fn($u)=>strcasecmp($u['guid'],$link->object_guid)!==0)) {
                        $actions[]='Opgeslagen AD-koppeling ontbreekt of conflicteert: handmatige controle';
                        $result[]=['id'=>$student->id,'name'=>$name,'username'=>$username,'class'=>$class,'target'=>$target,'group'=>$groupName,'current'=>$current,'actions'=>$actions,'candidates'=>[]];
                        continue;
                    }
                    $matches=collect([$linked]);
                }
                if (!$link && $matches->isEmpty()) {
                    $ignored=$exclusions->get($student->id,collect())->pluck('object_guid')->map(fn($g)=>strtolower($g))->all();
                    $candidates=array_values(array_filter(AdIdentity::candidates($allUsers->all(),(string)$student->voornaam,(string)$student->naam),fn($u)=>!in_array(strtolower($u['guid']),$ignored,true)));
                    if ($candidates) {
                        // Keep identity choices available while allowing a distinct new username.
                        $actions[]='Mogelijk bestaand AD-account op naam: andere gebruikersnaam';
                        $candidateDetails=array_map(fn($u)=>array_intersect_key($u,array_flip(['guid','name','sam','upn','dn'])),$candidates);
                    }
                }
                if ($matches->count()>1) $actions[]='Dubbele AD-identiteit';
                elseif ($matches->isEmpty()) $actions[]='Account niet gevonden in AD-domein';
                else {
                    $user=$matches->first();$current=$user['dn'];
                    if (!in_array(self::campusYear($current,$config['student_ou']),$years,true)) {
                        $sourceYear=self::campusYear($current,$config['student_ou']);
                        $action='AD-account buiten schoolbereik: handmatige controle, geen actie';
                        if (SchoolContext::id()===1 && in_array($year,[3,4,5,6,7],true)) {
                            if (!empty($user['enabled']) && in_array($sourceYear,[1,2],true)) {
                                $action='Campusovergang Tichelrij naar Speelhof: bestaande account verplaatsen (afzonderlijk goedkeuren)';
                            } elseif (!$actions && ($user['enabled']??null)===false) {
                                try {
                                    $plan=AdCampusTransfer::plan((int)$student->id,$username,$config['domain']);
                                    if (!empty($plan['archive_ou']) && $plan['guid']===strtolower($user['guid'])
                                        && str_ends_with(mb_strtolower($current),','.mb_strtolower($plan['archive_ou']))) {
                                        $action=AdNightlyCandidates::ARCHIVE_TRANSFER;
                                    }
                                } catch (\RuntimeException $e) {
                                    if ($e->getMessage()!==AdCampusTransfer::BLOCKED) throw $e;
                                }
                            }
                        }
                        $actions[]=$action;
                        $result[]=['id'=>$student->id,'candidates'=>[],'name'=>$name,'username'=>$username,'class'=>$class,'target'=>$target,'group'=>$groupName,'current'=>$current,'actions'=>$actions];
                        continue;
                    }
                    if (!str_ends_with(mb_strtolower($current),','.mb_strtolower($target))) $actions[]='OU controleren / verplaatsen';
                    if (!empty($config['check_password_options']) && isset($user['pwd_last_set'],$user['never_expires']) && ((bool)$user['never_expires']!==(bool)$config['password_never_expires'] || ((string)$user['pwd_last_set']==='0')!==(bool)$config['change_password'])) $actions[]='Wachtwoordopties corrigeren';
                    if (!$user['enabled']) $actions[]='AD-account uitgeschakeld';
                    if (!empty($config['check_organization'])) {
                        $expectedOrganization=['title'=>$config['title']??'','department'=>$config['department']??'','company'=>$config['company']??'','description'=>$name];
                        foreach (['title'=>'Functie','department'=>'Afdeling','company'=>'Bedrijf','description'=>'Beschrijving'] as $field=>$label) {
                            if (trim((string)$expectedOrganization[$field])!==trim((string)($user[$field]??''))) $actions[]=$label.' wijkt af';
                        }
                    }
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
                        // Indirect membership is valid; no correction proposed.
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
            $result[]=['id'=>$student->id,'name'=>$name,'username'=>$username,'class'=>$class,'target'=>$target,'group'=>$groupName,'current'=>$current,'actions'=>$actions,'candidates'=>$candidateDetails];
        }
        $inactive=DB::table('leerlingen')->where('schoolid',SchoolContext::id())->where('active',0)->pluck('gebruikersnaam')->map(fn($u)=>mb_strtolower(trim((string)$u)))->flip();
        $inactiveAdNames=$inactive->keys()->map(fn($u)=>AdUsername::forStudent((string)$u))->countBy();
        $activeAdNames=$students->groupBy(fn($s)=>AdUsername::forStudent((string)$s->gebruikersnaam))->map->count();
        $linkedGuids=$links->filter(fn($l)=>strcasecmp($l->domain,$config['domain'])===0 && $students->contains('id',$l->student_id))->pluck('object_guid')->map(fn($g)=>strtolower($g))->all();
        $upnLocal=fn($u)=>!empty($u['upn'])?mb_strtolower(explode('@',(string)$u['upn'])[0]):'';
        $hasActiveMatch=fn($u)=>$localCounts->has(mb_strtolower((string)$u['sam'])) || ($upnLocal($u)!=='' && $localCounts->has($upnLocal($u)))
            || ($activeAdNames[AdUsername::forStudent((string)$u['sam'])]??0)===1;
        $unmatchedUsers=$campusUsers->filter(fn($u)=>!in_array(strtolower($u['guid']),$linkedGuids,true) && !$hasActiveMatch($u));
        $isFormerMatch=fn($u)=>$inactive->has(mb_strtolower((string)$u['sam'])) || ($upnLocal($u)!=='' && $inactive->has($upnLocal($u)))
            || ($inactiveAdNames[AdUsername::forStudent((string)$u['sam'])]??0)===1;
        $unmatchedDetails=$unmatchedUsers->map(function($u) use ($config,$isFormerMatch) {
            return ['name'=>(string)($u['name']??''),'sam'=>(string)$u['sam'],'upn'=>(string)($u['upn']??''),'dn'=>(string)$u['dn'],'enabled'=>(bool)$u['enabled'],'year'=>self::campusYear($u['dn'],$config['student_ou']),'category'=>$isFormerMatch($u)?'former':'unknown'];
        })->sortBy('name',SORT_NATURAL|SORT_FLAG_CASE)->values()->all();
        $former=$unmatchedUsers->filter($isFormerMatch)->count();
        return ['rows'=>$result,'ad_count'=>$campusUsers->count(),'total_ad'=>$studentUsers->count(),'domain_accounts'=>$allUsers->count(),
            'tichelrij'=>$tichelrij->count(),'other_ou'=>$otherOu,'unmatched'=>$unmatchedUsers->count(),
            'former'=>$former,'unknown'=>$unmatchedUsers->count()-$former,'unmatched_details'=>$unmatchedDetails,
            'classes'=>$knownClasses,'ous'=>collect($ad['ous'])->filter(fn($dn)=>in_array(self::campusYear($dn,$config['student_ou']),$years,true))->values()->all(),
            'class_groups'=>$classGroups->pluck('name')->sort()->values()->all()];
    }
}
