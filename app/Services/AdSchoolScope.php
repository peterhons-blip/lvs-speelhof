<?php
namespace App\Services;

use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;

/** All AD operations use the bound school's own profile, never another school's credentials. */
final class AdSchoolScope
{
    public static function defaults(int $school): array
    {
        $base=AdStudentPreview::defaults()+['archive_ou'=>''];
        return $school===1?$base:array_replace($base,['server'=>'','domain'=>'','student_ou'=>'','group_ou'=>'','upn_suffix'=>'','years'=>[],'department'=>'','company'=>'','archive_ou'=>'']);
    }

    public static function archive(array $config,int $school): string
    {
        return trim((string)($config['archive_ou']??'')) ?: ('OU=Uitgeschreven leerlingen'.($school===1?'':' school '.$school).','.$config['student_ou']);
    }

    private static function normal(string $dn): string
    {
        return mb_strtolower(implode(',',array_map('trim',explode(',',$dn))));
    }

    private static function nested(string $a,string $b): bool
    {
        return $a===$b || str_ends_with($a,','.$b) || str_ends_with($b,','.$a);
    }

    public static function validate(array $cfg,int $school): void
    {
        $fail=fn($message)=>throw ValidationException::withMessages(['ad'=>$message]);
        $years=array_map('intval',$cfg['years']??[]);
        if (!$years || array_diff($years,[1,2,3,4,5,6,7]) || count($years)!==count(array_unique($years))) $fail('Kies geldige leerjaren voor deze school.');
        $domain=strtolower((string)($cfg['domain']??''));
        if (!filter_var($domain,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME) || empty($cfg['server']) || empty($cfg['upn_suffix'])) $fail('Vul eerst het eigen AD-profiel in.');
        $domainDn=implode(',',array_map(fn($p)=>'dc='.$p,explode('.',$domain)));
        $root=self::normal((string)$cfg['student_ou']);$group=self::normal((string)$cfg['group_ou']);$archive=self::normal(self::archive($cfg,$school));
        foreach ([$root,$group,$archive] as $dn) {
            if (!str_ends_with($dn,','.$domainDn) || !preg_match('/^(?:ou=[^,\\\\+"=;<>]+,)+'.preg_quote($domainDn,'/').'$/uD',$dn)) $fail('Gebruik volledige, ondubbelzinnige OU-paden in het ingestelde AD-domein.');
        }
        if (!str_ends_with($archive,','.$root) || $archive===$root) $fail('De archief-OU moet een afzonderlijke OU onder de leerlingen-OU zijn.');
        $branches=array_map(fn($year)=>'ou='.$year.'de,'.$root,$years);
        foreach ($branches as $branch) if (self::nested($archive,$branch) || self::nested($group,$branch)) $fail('Archief- en groepen-OU mogen geen actieve leerlingentak overlappen.');
        $others=[1=>self::defaults(1)];
        if (Schema::hasTable('ad_sync_settings')) foreach (DB::table('ad_sync_settings')->get() as $row) {
            $id=(int)$row->school_id;
            $others[$id]=array_replace(self::defaults($id),json_decode($row->configuration,true,512,JSON_THROW_ON_ERROR));
        }
        if ($school!==1 && ($cfg['auth_mode']??'windows')==='windows' && (strcasecmp($others[1]['domain'],$domain)!==0 || strcasecmp($others[1]['server'],$cfg['server'])!==0)) $fail('Een andere AD-server of domein vereist een eigen serviceaccount.');
        foreach ($others as $id=>$other) {
            if ((int)$id===$school || strcasecmp((string)$other['domain'],$domain)!==0 || empty($other['student_ou'])) continue;
            $otherRoot=self::normal($other['student_ou']);$otherGroup=self::normal($other['group_ou']);$otherArchive=self::normal(self::archive($other,(int)$id));
            $otherYears=array_map('intval',$other['years']);
            $otherBranches=array_map(fn($year)=>'ou='.$year.'de,'.$otherRoot,$otherYears);
            foreach ([...$branches,$archive] as $branch) foreach ([...$otherBranches,$otherArchive] as $peer) if (self::nested($branch,$peer)) $fail('Het AD-leerlingenbereik of archief overlapt met een andere school.');
            if ($otherGroup && self::nested($group,$otherGroup) && array_intersect($years,$otherYears)) $fail('Overlappende groepen-OU en leerjaren bij een andere school.');
            foreach ([...$branches,$archive] as $branch) if ($otherGroup && self::nested($branch,$otherGroup)) $fail('Leerlingentak overlapt met de groepen-OU van een andere school.');
            foreach ([...$otherBranches,$otherArchive] as $branch) if (self::nested($branch,$group)) $fail('Groepen-OU overlapt met een leerlingentak van een andere school.');
        }
    }

    public static function lockKey(): string
    {
        // Serialize across schools: shared domains and campus transitions can touch the same account.
        return 'ad-manual-school-1';
    }
}
