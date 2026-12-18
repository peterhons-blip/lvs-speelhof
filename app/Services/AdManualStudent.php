<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\Process\Process;

final class AdManualStudent
{
    public static function classes(array $config)
    {
        return DB::table('klassen')->where('schoolid',SchoolContext::id())->orderBy('klasnaam')->get(['id','klasnaam'])
            ->filter(fn($c)=>in_array(AdStudentPreview::classYear($c->klasnaam),array_intersect([1,2,3,4,5,6,7],array_map('intval',$config['years'])),true));
    }

    public static function students(array $config)
    {
        return DB::table('leerlingen as l')->join('klassen as k',function($join){
            $join->on('k.id','=','l.klasid')->where('k.schoolid',SchoolContext::id());
        })->where('l.schoolid',SchoolContext::id())->where('l.active',1)->orderBy('l.naam')->orderBy('l.voornaam')
          ->get(['l.id','l.gebruikersnaam','l.voornaam','l.naam','k.klasnaam'])
          ->filter(fn($s)=>in_array(AdStudentPreview::classYear($s->klasnaam),array_map('intval',$config['years']),true));
    }

    /** Unlinked resets must not rely on a username shared by another active
     * campus account or any other historical/current record in this school. */
    public static function hasUnlinkedResetCollision(int $id,string $sourceUsername): bool
    {
        $school=SchoolContext::id();
        $sam=AdUsername::forStudent($sourceUsername);
        return DB::table('leerlingen')->where('id','<>',$id)
            ->where(fn($q)=>$q->where('schoolid',$school)->orWhere('active',1))
            ->pluck('gebruikersnaam')->contains(fn($candidate)=>AdUsername::forStudent((string)$candidate)===$sam);
    }

    public static function run(array $config,int $id,string $operation,bool $apply=false,?string $expected=null,?array $external=null,#[\SensitiveParameter] ?string $customPassword=null,int $actor=0): array
    {
        if (!SchoolContext::canRunSchool(SchoolContext::id()) || LocalSchoolDemo::enabled() || PHP_OS_FAMILY!=='Windows') throw new \RuntimeException('Niet vrijgegeven.');
        AdSchoolScope::validate($config,SchoolContext::id());
        if (SchoolContext::id()!==1 && $operation==='transfer') throw new \RuntimeException('Ongeldige actie.');
        if (!in_array($operation,['create','move','password_options','transfer','reactivate','reset_password','password_status'],true)) throw new \RuntimeException('Ongeldige actie.');
        if ($operation==='password_status' && ($apply || $external!==null)) throw new \RuntimeException('Ongeldige actie.');
        if ($customPassword!==null && (!$apply || $operation!=='reset_password')) throw new \RuntimeException('Ongeldige actie.');
        if ($external!==null) {
            if ($operation!=='create' || $id!==0) throw new \RuntimeException('Ongeldige actie.');
            $class=DB::table('klassen')->where('schoolid',SchoolContext::id())->where('id',(int)$external['class_id'])->value('klasnaam');
            if (!$class) throw new \RuntimeException('Onbekende klas.');
            $student=(object)['gebruikersnaam'=>$external['username'],'voornaam'=>$external['first'],'naam'=>$external['last'],'klasnaam'=>$class];
        } else {
            $student=self::students($config)->firstWhere('id',$id);
        }
        if (!$student) throw new \RuntimeException('Leerling buiten bereik.');
        $sourceUsername=mb_strtolower(trim($student->gebruikersnaam));
        if (!preg_match('/^[a-z0-9._-]{1,100}$/D',$sourceUsername)) throw new \RuntimeException('Ongeldige gebruikersnaam.');
        $username=AdUsername::forStudent($sourceUsername);
        // Manual AD-only creation uses the submitted identity. Only the LVS
        // student workflow requires a unique matching local student record.
        if ($external===null) {
            $local=DB::table('leerlingen')->where('schoolid',SchoolContext::id())->where('gebruikersnaam',$sourceUsername)->get(['id']);
            if ($local->count()!==1 || (int)$local->first()->id!==$id) throw new \RuntimeException('Meerdere of tegenstrijdige LVS-identiteiten.');
        }
        if ($operation==='create' && $external===null) {
            $truncatedCollision=DB::table('leerlingen')->where('schoolid',SchoolContext::id())->where('id','<>',$id)
                ->pluck('gebruikersnaam')->contains(fn($candidate)=>AdUsername::forStudent((string)$candidate)===$username);
            if ($truncatedCollision) throw new \RuntimeException('Afgekorte gebruikersnaam komt al voor bij een andere LVS-leerling.');
        }
        // Domain-wide SAM/UPN collision checks remain mandatory in PowerShell.
        if ($operation==='transfer' && DB::table('leerlingen')->where('schoolid','<>',SchoolContext::id())->where('gebruikersnaam',$sourceUsername)->where('active',1)->exists()) throw new \RuntimeException('Leerling nog actief in andere school.');
        $class=$student->klasnaam;$year=AdStudentPreview::classYear($class);
        $map=$config['class_map'][$class]??[];
        $target=$map['ou']??('OU='.$class.',OU='.$year.'de,'.$config['student_ou']);
        $group=$map['group']??$class;
        $years=array_values(array_intersect([1,2,3,4,5,6,7],array_map('intval',$config['years'])));
        if ($operation!=='password_status' && (AdStudentPreview::campusYear($target,$config['student_ou'])!==$year || !in_array($year,$years,true) || AdStudentPreview::classYear($group)!==$year || preg_match('/(?: LK|^[1-7]de)$/iD',$group))) throw new \RuntimeException('Doel buiten bereik.');
        $knownGroups=$operation==='password_status'?[]:self::students($config)->pluck('klasnaam')->unique()->map(fn($c)=>$config['class_map'][$c]['group']??$c)->filter(fn($g)=>in_array(AdStudentPreview::classYear($g),$years,true)&&!preg_match('/(?: LK|^[1-7]de)$/iD',$g))->sort()->values()->all();
        $data=['school_id'=>SchoolContext::id(),'server'=>$config['server'],'domain_dn'=>implode(',',array_map(fn($p)=>'DC='.$p,explode('.',$config['domain']))),
            'student_ou'=>$config['student_ou'],'archive_ou'=>AdSchoolScope::archive($config,SchoolContext::id()),'group_ou'=>$config['group_ou'],'years'=>$years,'username'=>$username,
            'upn'=>$username.'@'.$config['upn_suffix'],'name'=>trim($student->voornaam.' '.$student->naam),'first'=>$student->voornaam,'last'=>$student->naam,
            'target'=>$target,'group'=>$group,'known_groups'=>$knownGroups,'operation'=>$operation,'apply'=>$apply,'expected'=>$expected,
            'title'=>$config['title'],'department'=>$config['department'],'company'=>$config['company'],'description'=>trim($student->voornaam.' '.$student->naam),
            'check_password_options'=>(bool)$config['check_password_options'],'check_organization'=>(bool)$config['check_organization'],'change_password'=>$config['change_password'],'never_expires'=>$config['password_never_expires'],'cannot_change'=>$config['cannot_change_password'],
            'enabled'=>$config['account_enabled'],'expiry'=>$config['account_expiry']];
        if ($operation==='password_options' && (empty($config['check_password_options']) || $external!==null)) throw new \RuntimeException('Wachtwoordcontrole niet ingeschakeld.');
        $link=$external===null?DB::table('ad_student_links')->where('school_id',SchoolContext::id())->where('student_id',$id)->first():null;
        if ($link && ($operation==='create' || strcasecmp($link->domain,$config['domain'])!==0)) throw new \RuntimeException('Bestaande AD-koppeling: handmatige controle nodig.');
        if (in_array($operation,['reset_password','password_status'],true)) {
            if ($external!==null || !app()->environment('production') || ($config['auth_mode']??'')!=='service')
                throw new \RuntimeException('Wachtwoordreset vereist het AD-serviceaccount in productie.');
            if ($link && DB::table('ad_student_links')->where('domain',$link->domain)->where('object_guid',$link->object_guid)->count()!==1)
                throw new \RuntimeException('Meerdere of tegenstrijdige LVS-identiteiten.');
            if (!$link && self::hasUnlinkedResetCollision($id,$sourceUsername))
                throw new \RuntimeException('Gebruikersnaam is niet uniek na afkapping of over de campussen. Koppel eerst het juiste AD-account.');
            $data['source_upn']=$sourceUsername.'@'.$config['upn_suffix'];
        }
        if ($operation==='reactivate') {
            if (!$link || $external!==null || !app()->environment('production') || ($config['auth_mode']??'')!=='service' || !$config['account_enabled']) throw new \RuntimeException('Heractivering niet vrijgegeven.');
            $row=DB::table('ad_departure_tracking')->where('school_id',SchoolContext::id())->where('student_id',$id)->where('domain',strtolower($config['domain']))->where('object_guid',$link->object_guid)->where('username',$username)->where('status','returned')->first();
            if (!$row || DB::table('leerlingen')->where('gebruikersnaam',$username)->count()!==1 || DB::table('ad_student_links')->where('domain',$row->domain)->where('object_guid',$row->object_guid)->count()!==1) throw new \RuntimeException('Heractivering: identiteit niet bevestigd.');
            $archive=DB::table('ad_batch_history')->where('school_id',SchoolContext::id())->where('student_id',$id)->where('operation','archive')->where('status','success')->where('created_at','>=',$row->created_at)->exists();
            if (!$archive) throw new \RuntimeException('Geen bevestigde LVS-archivering.');
            $data['check_password_options']=false;
        }
        $transfer=null;
        if ($operation==='create' && $external===null && SchoolContext::id()===1
            && DB::table('leerlingen as l')->join('ad_student_links as a','a.student_id','=','l.id')
                ->where('l.schoolid',2)->where('a.school_id',2)->whereRaw('LOWER(TRIM(l.gebruikersnaam)) = ?',[$sourceUsername])->exists()) {
            throw new \RuntimeException(AdCampusTransfer::BLOCKED);
        }
        if ($operation==='transfer') {
            $transfer=AdCampusTransfer::plan($id,$sourceUsername,$config['domain']);
            if ($transfer) {
                if ($year<3) throw new \RuntimeException(AdCampusTransfer::BLOCKED);
                $data['transfer_guid']=$transfer['guid'];
                $data['source_upn']=$sourceUsername.'@'.$config['upn_suffix'];
                $data['check_password_options']=false;
                $data['transfer_proof']=$transfer['proof'];
                if ($transfer['archive_ou']!==null) {
                    if (!app()->environment('production') || ($config['auth_mode']??'')!=='service' || empty($config['account_enabled'])) {
                        throw new \RuntimeException(AdCampusTransfer::BLOCKED);
                    }
                    $data['transfer_archive_ou']=$transfer['archive_ou'];
                }
            }
        }
        $data['linked_guid']=$link?->object_guid;
        $data['ignored_guids']=$external===null?DB::table('ad_identity_exclusions')->where('school_id',SchoolContext::id())->where('student_id',$id)->where('domain',strtolower($config['domain']))->orderBy('object_guid')->pluck('object_guid')->all():[];
        $data['reserved_guids']=DB::table('ad_student_links')->where('domain',strtolower($config['domain']))->when($transfer,fn($q)=>$q->where('id','<>',$transfer['link_id']))->where(function($q) use ($id){$q->where('school_id','<>',SchoolContext::id())->orWhere('student_id','<>',$id);})->orderBy('object_guid')->pluck('object_guid')->all();
        $encrypted=in_array($operation,['create','reset_password'],true)?DB::table('ad_sync_settings')->where('school_id',SchoolContext::id())->value('initial_password'):null;
        $data['config_hash']=hash('sha256',json_encode([array_diff_key($data,array_flip(['apply','expected'])),hash('sha256',(string)$encrypted),$config['auth_mode']??'windows',$config['service_username']??''],JSON_THROW_ON_ERROR));
        if (in_array($operation,['create','reset_password'],true)) {
            if (!$encrypted && ($operation==='create' || ($apply && $customPassword===null))) throw new \RuntimeException('Stel eerst een wachtwoordsjabloon in.');
            if ($apply) {
                // Existing users can have an individual password policy. The
                // PowerShell reset checks the actual account's current policy
                // after identity preflight, before writing; creation keeps
                // the default-domain policy check.
                $minimum=$operation==='create'?(int)AdStudentPreview::readDirectory($config)['min_length']:1;
                if ($customPassword!==null) {
                    if (!AdPasswordTemplate::validCustom($customPassword,$minimum)) throw new \RuntimeException('Het eigen wachtwoord is leeg, te lang of bevat ongeldige tekens.');
                    $data['password']=$customPassword;
                } else {
                    $yearStart=now()->month>=9?now()->year:now()->year-1;
                    $data['password']=AdPasswordTemplate::render(Crypt::decryptString($encrypted),(array)$student,$yearStart.'-'.($yearStart+1),$minimum);
                }
            }
        }
        if ($apply && ($config['auth_mode']??'windows')!=='service') throw new \RuntimeException('Stel eerst een afzonderlijk AD-serviceaccount in voor schrijfoperaties.');
        $data+=AdStudentPreview::credentials($config);
        if ($apply && $transfer) {
            return AdCampusTransfer::apply($transfer,$sourceUsername,$config['domain'],$actor,
                fn()=>self::execute($data,$operation));
        }
        return self::execute($data,$operation);
    }

    private static function execute(#[\SensitiveParameter] array $data,string $operation): array
    {
        $process=new Process(['C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe','-NoProfile','-NonInteractive','-File',base_path('scripts/ad/student-manual.ps1')]);
        $process->setInput(json_encode($data,JSON_THROW_ON_ERROR));
        $process->setTimeout($operation==='password_status'?20:60);$process->run();
        $result=json_decode($process->getOutput(),true);
        if (!is_array($result)||!isset($result['status'])) {
            // Never disclose raw process output: it may contain student or credential data.
            $stderr=$process->getErrorOutput();
            $kind='Geen geldige JSON-respons';
            if (preg_match('/ParserError|ParseException|UnexpectedToken|MissingEnd|InvalidVariableReference|MissingExpression/i',$stderr)) $kind='PowerShell-syntaxisfout';
            elseif (preg_match('/PSSecurityException|UnauthorizedAccess|execution policy/i',$stderr)) $kind='PowerShell-uitvoeringsbeleid of toegang';
            elseif (preg_match('/CommandNotFoundException|ModuleNotFound/i',$stderr)) $kind='PowerShell-module of opdracht ontbreekt';
            elseif (trim($process->getOutput())==='') $kind='PowerShell gaf geen uitvoer';
            return ['status'=>'failed','stage'=>'process','error_type'=>$kind,'error_id'=>'Exitcode '.(string)$process->getExitCode()];
        }
        return $result;
    }
}
