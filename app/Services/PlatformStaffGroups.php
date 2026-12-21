<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class PlatformStaffGroups
{
    /** Configured school, never a context switch or a deployment. */
    public function groups(int $school): array
    {
        if ($school===1) return app(SchoolPortalSettings::class)->syncForSchool(1)['groups'];
        $sync=DB::table('school_sync_settings')->where('school_id',$school)->first();
        if (!$sync || !$sync->teacher_group || !$sync->administration_group) throw new \RuntimeException('Configureer de hoofdgroepen eerst.');
        return StaffSyncSources::active([$sync->teacher_group=>'leerkracht',$sync->administration_group=>'administratie'],$school);
    }

    public function preview(int $school,array $groups): string
    {
        if (LocalSchoolDemo::enabled() || app()->environment('testing')) throw new \RuntimeException();
        [$client,$code,$sync]=SchoolReadiness::syncSource($school);
        return $this->check($client,$code,$sync,$groups);
    }

    public function check(object $client,#[\SensitiveParameter] string $code,object $sync,array $groups): string
    {
        $byRole=['leerkracht'=>[],'administratie'=>[]];$counts=[];
        foreach ($groups as $group=>$role) {
            $raw=$client->getAllAccountsExtended($code,(string)$group,'1');
            $rows=is_array($raw)?$raw:json_decode(str_replace(':"""',':""',(string)$raw),true,512,JSON_THROW_ON_ERROR);
            if (!is_array($rows) || !array_is_list($rows) || !$rows) throw new \RuntimeException('Ongeldige of lege personeelsgroep.');
            $names=[];
            foreach ($rows as $row) {
                if (!is_array($row) || !is_string($row['gebruikersnaam']??null)) throw new \RuntimeException();
                $name=mb_strtolower(trim($row['gebruikersnaam']));
                $type=mb_strtolower(trim((string)($row['basisrol']??'')));
                if (!$name || mb_strlen($name)>50 || in_array($type,['1','leerling','student','ouder','coaccount','co-account'],true)) throw new \RuntimeException();
                $names[$name]=true;
            }
            $byRole[$role]+=$names;
            $counts[]=(string)$group.': '.count($names).' unieke accounts';
        }
        $total=count($byRole['leerkracht']+$byRole['administratie']);
        if (count($byRole['leerkracht'])<(int)$sync->min_teachers || count($byRole['administratie'])<(int)$sync->min_administration || $total<(int)$sync->min_total) throw new \RuntimeException('Veiligheidsdrempels niet gehaald.');
        return implode("\n",$counts)."\nTotaal: ".$total." unieke accounts. De veiligheidsdrempels zijn gehaald. Er zijn geen accounts gewijzigd.";
    }
}
