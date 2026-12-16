<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class StaffSyncSources
{
    public const TABLE='school_staff_sync_sources';

    public static function ready(): bool { return Schema::hasTable(self::TABLE); }

    public static function row(?int $school=null): ?object
    {
        return self::ready()?DB::table(self::TABLE)->where('school_id',($school??SchoolContext::id()))->first():null;
    }

    public static function active(array $defaults,?int $school=null): array
    {
        $json=self::row($school)?->active_groups;
        return $json===null?$defaults:json_decode($json,true,512,JSON_THROW_ON_ERROR);
    }

    public static function pending(?int $school=null): ?array
    {
        $json=self::row($school)?->pending_groups;
        return $json===null?null:json_decode($json,true,512,JSON_THROW_ON_ERROR);
    }

    public static function normalize(array $rows): array
    {
        $groups=[];$seen=[];
        foreach ($rows as $row) {
            $name=trim($row['name']);$role=$row['role'];
            if ($name==='' || mb_strlen($name)>200 || preg_match('/[\x00-\x1f\x7f]/',$name) || isset($seen[mb_strtolower($name)]) || !in_array($role,['leerkracht','administratie'],true)) {
                throw ValidationException::withMessages(['groups'=>'Gebruik unieke, geldige groepsnamen en kies een standaardrol.']);
            }
            $seen[mb_strtolower($name)]=true;$groups[$name]=$role;
        }
        if (!in_array('leerkracht',$groups,true) || !in_array('administratie',$groups,true)) throw ValidationException::withMessages(['groups'=>'Behoud minstens één groep voor elke standaardrol.']);
        return $groups;
    }

    public static function hash(array $groups): string { return hash('sha256',json_encode($groups,JSON_THROW_ON_ERROR)); }

    public static function stage(array $groups,?int $school=null): void
    {
        DB::table(self::TABLE)->updateOrInsert(['school_id'=>($school??SchoolContext::id())],[
            'pending_groups'=>json_encode($groups,JSON_THROW_ON_ERROR),'preview_hash'=>null,'preview_result'=>null,'updated_at'=>now(),
        ]);
    }

    public static function recordPreview(array $groups,string $result,?int $school=null): void
    {
        DB::table(self::TABLE)->where('school_id',($school??SchoolContext::id()))
            ->where('pending_groups',json_encode($groups,JSON_THROW_ON_ERROR))
            ->update(['preview_hash'=>self::hash($groups),'preview_result'=>$result,'updated_at'=>now()]);
    }

    public static function activate(?int $school=null): bool
    {
        $row=self::row($school);$groups=self::pending($school);
        if (!$row || !$groups || $row->preview_hash!==self::hash($groups)) return false;
        return DB::table(self::TABLE)->where('school_id',($school??SchoolContext::id()))
            ->where('preview_hash',$row->preview_hash)->where('pending_groups',$row->pending_groups)
            ->update(['active_groups'=>$row->pending_groups,'pending_groups'=>null,'preview_hash'=>null,'preview_result'=>null,'updated_at'=>now()])===1;
    }
}
