<?php
namespace App\Services;
use Symfony\Component\Process\Process;

final class AdClassStructure
{
    public static function run(array $config,bool $apply=false,?string $expected=null): array
    {
        if (!SchoolContext::canRunSchool(SchoolContext::id()) || LocalSchoolDemo::enabled() || PHP_OS_FAMILY!=='Windows' || ($config['auth_mode']??'')!=='service') throw new \RuntimeException('AD-structuurbeheer niet vrijgegeven.');
        AdSchoolScope::validate($config,SchoolContext::id());
        $years=array_values(array_intersect([1,2,3,4,5,6,7],array_map('intval',$config['years'])));
        $classes=AdManualStudent::students($config)->pluck('klasnaam')->unique()->sort()->values();
        $targets=[];
        foreach ($classes as $class) {
            $year=AdStudentPreview::classYear($class);
            if (!in_array($year,$years,true) || !preg_match('/^[1-7][\pL\pN ._-]+$/uD',$class) || preg_match('/(?: LK|^[1-7]de)$/iD',$class)) continue;
            $map=$config['class_map'][$class]??[];
            // Custom mappings are deliberately excluded from automatic creation.
            if ($map && (($map['ou']??'')!=='OU='.$class.',OU='.$year.'de,'.$config['student_ou'] || ($map['group']??'')!==$class)) continue;
            $targets[]=['class'=>$class,'year'=>$year];
        }
        $data=['server'=>$config['server'],'domain_dn'=>implode(',',array_map(fn($p)=>'DC='.$p,explode('.',$config['domain']))),'student_ou'=>$config['student_ou'],'archive_ou'=>AdSchoolScope::archive($config,SchoolContext::id()),'group_ou'=>$config['group_ou'],'years'=>$years,'targets'=>$targets,'apply'=>$apply,'expected'=>$expected]+AdStudentPreview::credentials($config);
        $p=new Process(['C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe','-NoProfile','-NonInteractive','-File',base_path('scripts/ad/class-structure.ps1')]);
        $p->setInput(json_encode($data,JSON_THROW_ON_ERROR));$p->setTimeout(120);$p->run();
        $result=json_decode($p->getOutput(),true);
        if (!is_array($result)||!isset($result['status'])) throw new \RuntimeException('Geen bevestigde structuurrespons.');
        return $result;
    }
}
