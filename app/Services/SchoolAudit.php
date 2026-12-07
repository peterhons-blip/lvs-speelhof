<?php

namespace App\Services;

use App\Support\LegacyDatabaseSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Legacy unclassified log entries are never assumed to belong to a released tenant. */
final class SchoolAudit
{
    private const TABLES=['portal_sent_items','scheduled_task_runs','birthday_18_privacy_audit'];

    public static function hasSchool(string $table): bool
    {
        if (!in_array($table,self::TABLES,true)) throw new LogicException('Unregistered audit table.');
        return LegacyDatabaseSchema::hasColumn($table,'school_id');
    }

    public static function table(string $table): Builder
    {
        $query=DB::table($table);
        $school=SchoolContext::id();
        $legacy=$school===1 && !config('portal_tenancy.enabled');
        if (!self::hasSchool($table)) return $legacy?$query:$query->whereRaw('1=0');
        return $query->where(function($q)use($school,$legacy){
            $q->where('school_id',$school);
            if ($legacy) $q->orWhereNull('school_id');
        });
    }

    public static function attributes(string $table,array $values): array
    {
        if (array_key_exists('school_id',$values)) throw new LogicException('School ID must not be supplied to audit writer.');
        if (self::hasSchool($table)) return $values+['school_id'=>SchoolContext::id()];
        if (SchoolContext::id()!==1 || config('portal_tenancy.enabled')) throw new LogicException('School audit migration missing.');
        return $values;
    }

    public static function insert(string $table,array $values): bool
    {
        return DB::table($table)->insert(self::attributes($table,$values));
    }

    public static function insertGetId(string $table,array $values): int
    {
        return (int)DB::table($table)->insertGetId(self::attributes($table,$values));
    }
}
