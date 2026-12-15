<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\Process\Process;

final class AdManualStudent
{
    public static function classes(array $config)
    {
        return DB::table('klassen')->where('schoolid',1)->orderBy('klasnaam')->get(['id','klasnaam'])
            ->filter(fn($c)=>in_array(AdStudentPreview::classYear($c->klasnaam),array_intersect([3,4,5,6,7],array_map('intval',$config['years'])),true));
    }

    public static function students(array $config)
    {
        return DB::table('leerlingen as l')->join('klassen as k',function($join){
            $join->on('k.id','=','l.klasid')->where('k.schoolid',1);
        })->where('l.schoolid',1)->where('l.active',1)->orderBy('l.naam')->orderBy('l.voornaam')
          ->get(['l.id','l.gebruikersnaam','l.voornaam','l.naam','k.klasnaam'])
          ->filter(fn($s)=>in_array(AdStudentPreview::classYear($s->klasnaam),array_map('intval',$config['years']),true));
    }

    public static function run(array $config,int $id,string $operation,bool $apply=false,?string $expected=null,?array $external=null): array
    {
        if (SchoolContext::id()!==1 || !SchoolContext::canRunSchool(1) || LocalSchoolDemo::enabled() || PHP_OS_FAMILY!=='Windows') throw new \RuntimeException('Niet vrijgegeven.');
        if (!in_array($operation,['create','move'],true)) throw new \RuntimeException('Ongeldige actie.');
        if ($external!==null) {
            if ($operation!=='create' || $id!==0) throw new \RuntimeException('Ongeldige actie.');
            $class=DB::table('klassen')->where('schoolid',1)->where('id',(int)$external['class_id'])->value('klasnaam');
            if (!$class) throw new \RuntimeException('Onbekende klas.');
            $student=(object)['gebruikersnaam'=>$external['username'],'voornaam'=>$external['first'],'naam'=>$external['last'],'klasnaam'=>$class];
        } else {
            $student=self::students($config)->firstWhere('id',$id);
        }
        if (!$student) throw new \RuntimeException('Leerling buiten bereik.');
        $username=mb_strtolower(trim($student->gebruikersnaam));
        if (!preg_match('/^[a-z0-9._-]{1,100}$/D',$username)) throw new \RuntimeException('Ongeldige gebruikersnaam.');
        $local=DB::table('leerlingen')->where('schoolid',1)->where('gebruikersnaam',$username)->get(['id','voornaam','naam','klasid','active']);
        if ($local->count()>1 || ($external===null && ($local->count()!==1 || (int)$local->first()->id!==$id))) throw new \RuntimeException('Meerdere of tegenstrijdige LVS-identiteiten.');
        if ($external!==null && $local->count()===1) {
            $existing=$local->first();
            $sameName=mb_strtolower(trim($existing->voornaam))===mb_strtolower(trim($external['first'])) && mb_strtolower(trim($existing->naam))===mb_strtolower(trim($external['last']));
            if (!$sameName || !(bool)$existing->active || (int)$existing->klasid!==(int)$external['class_id']) throw new \RuntimeException('Gebruikersnaam bestaat in LVS met andere gegevens. Selecteer de bestaande leerling.');
        }
        // A matching LVS record is not an AD collision. The PowerShell preflight
        // checks the entire AD domain for an existing SAM or UPN before creation.
        if ($operation==='create' && strlen($username)>20) throw new \RuntimeException('SAM-naam te lang.');
        $class=$student->klasnaam;$year=AdStudentPreview::classYear($class);
        $map=$config['class_map'][$class]??[];
        $target=$map['ou']??('OU='.$class.',OU='.$year.'de,'.$config['student_ou']);
        $group=$map['group']??$class;
        $years=array_values(array_intersect([3,4,5,6,7],array_map('intval',$config['years'])));
        if (AdStudentPreview::campusYear($target,$config['student_ou'])!==$year || !in_array($year,$years,true) || AdStudentPreview::classYear($group)!==$year || preg_match('/(?: LK|^[1-7]de)$/iD',$group)) throw new \RuntimeException('Doel buiten bereik.');
        $knownGroups=self::students($config)->pluck('klasnaam')->unique()->map(fn($c)=>$config['class_map'][$c]['group']??$c)->filter(fn($g)=>in_array(AdStudentPreview::classYear($g),$years,true)&&!preg_match('/(?: LK|^[1-7]de)$/iD',$g))->sort()->values()->all();
        $data=['server'=>$config['server'],'domain_dn'=>implode(',',array_map(fn($p)=>'DC='.$p,explode('.',$config['domain']))),
            'student_ou'=>$config['student_ou'],'group_ou'=>$config['group_ou'],'years'=>$years,'username'=>$username,
            'upn'=>$username.'@'.$config['upn_suffix'],'name'=>trim($student->voornaam.' '.$student->naam),'first'=>$student->voornaam,'last'=>$student->naam,
            'target'=>$target,'group'=>$group,'known_groups'=>$knownGroups,'operation'=>$operation,'apply'=>$apply,'expected'=>$expected,
            'title'=>$config['title'],'department'=>$config['department'],'company'=>$config['company'],'description'=>$config['description'],
            'change_password'=>$config['change_password'],'never_expires'=>$config['password_never_expires'],'cannot_change'=>$config['cannot_change_password'],
            'enabled'=>$config['account_enabled'],'expiry'=>$config['account_expiry']];
        $encrypted=$operation==='create'?DB::table('ad_sync_settings')->where('school_id',1)->value('initial_password'):null;
        $data['config_hash']=hash('sha256',json_encode([array_diff_key($data,array_flip(['apply','expected'])),hash('sha256',(string)$encrypted)],JSON_THROW_ON_ERROR));
        if ($operation==='create') {
            if (!$encrypted) throw new \RuntimeException('Stel eerst een wachtwoordsjabloon in.');
            if ($apply) {
                $policy=AdStudentPreview::readDirectory($config);
                $yearStart=now()->month>=9?now()->year:now()->year-1;
                $data['password']=AdPasswordTemplate::render(Crypt::decryptString($encrypted),(array)$student,$yearStart.'-'.($yearStart+1),(int)$policy['min_length']);
            }
        }
        $process=new Process(['C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe','-NoProfile','-NonInteractive','-File',base_path('scripts/ad/student-manual.ps1')]);
        $process->setInput(json_encode($data,JSON_THROW_ON_ERROR));
        $process->setTimeout(60);$process->run();
        $result=json_decode($process->getOutput(),true);
        if (!is_array($result)||!isset($result['status'])) throw new \RuntimeException('Geen bevestigde AD-respons.');
        return $result;
    }
}
