<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Organisational functions, not authentication roles or permissions. */
final class StaffFunctions
{
    public const LABELS=[
        'directeur'=>'Directeur',
        'adjunct'=>'Adjunct-directeur',
        'tac'=>'TAC',
        'pedagogisch'=>'Pedagogisch coördinator',
        'directiesecretariaat'=>'Directiesecretariaat',
        'lls'=>'Leerlingensecretariaat (LLS)',
        'llb'=>'Leerlingenbegeleiding (LLB)',
        'boekhouding'=>'Boekhouding',
        'planner'=>'Planner (planning en uurroosters)',
        'ict'=>'ICT-coördinator',
        'preventie'=>'Preventieadviseur',
        'bibliotheek'=>'Bibliotheekverantwoordelijke',
        'leerkracht'=>'Leerkracht',
        'administratie'=>'Administratief medewerker',
    ];

    public static function installed(): bool
    {
        return Schema::hasTable('school_staff_functions');
    }

    public static function map(int $school): array
    {
        if (!self::installed()) return [];
        return DB::table('school_staff_functions')->where('school_id',$school)
            ->orderBy('function_key')->orderBy('user_id')->get(['function_key','user_id'])
            ->groupBy('function_key')->map(fn($rows)=>$rows->pluck('user_id')->map(fn($id)=>(int)$id)->all())->all();
    }

    public static function forUser(array $map,int $id): array
    {
        return array_values(array_filter(array_keys(self::LABELS),fn($key)=>in_array($id,$map[$key]??[],true)));
    }

    public static function unique(array $map,string $key): ?int
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',$map[$key]??[]))));
        return count($ids)===1?$ids[0]:null;
    }

    public static function effectiveGroups(array $groups,array $map): array
    {
        foreach ($groups as &$group) {
            if (empty($group['responsible_id'])) {
                $group['responsible_id']=self::unique($map,$group['responsible_role']??'');
            }
        }
        unset($group);
        return $groups;
    }

    /** Exact, case-insensitive name lookup; both first-name orders are accepted. */
    public static function matchName(string $name,iterable $staff): array
    {
        $normalize=fn($value)=>mb_strtolower(trim((string)preg_replace('/\s+/u',' ',(string)$value)));
        $needle=$normalize($name);$ids=[];
        foreach ($staff as $person) {
            if ($needle!=='' && in_array($needle,[$normalize($person->voornaam.' '.$person->name),$normalize($person->name.' '.$person->voornaam)],true)) $ids[]=(int)$person->id;
        }
        return $ids;
    }

    public static function fingerprint(array $keys): string
    {
        sort($keys);
        return hash('sha256',json_encode(array_values($keys),JSON_THROW_ON_ERROR));
    }
}
