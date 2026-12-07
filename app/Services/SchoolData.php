<?php

namespace App\Services;

use App\Support\LegacyDatabaseSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use LogicException;

/** Explicit school ownership; not a substitute for record-level authorization. */
final class SchoolData
{
    public const LIBRARY_TABLES=[
        'library_books','library_copies','library_loans','library_loan_events',
        'library_loan_notifications','library_loan_escalations','library_settings',
        'library_message_templates','library_import_batches','library_import_items',
        'library_inventory_runs','library_inventory_items','library_copy_events',
        'library_catalog_events','external_library_requests',
    ];
    public const CORE_TABLES=['meldingen','meldingscategorien','meldingssoorten','lvs_followup_rules','lvs_followup_events','school_calendar_closures','portal_permission_audit'];
    private array $columns=[];

    public static function tableParts(string $table): array
    {
        if (!preg_match('/\A([a-z_]+)(?: as ([a-z_][a-z0-9_]*))?\z/iD',$table,$matches)
            || !in_array($matches[1],array_merge(self::LIBRARY_TABLES,self::CORE_TABLES),true)) {
            throw new LogicException('Table is not registered as school-owned data.');
        }
        return [$matches[1],$matches[2]??$matches[1]];
    }

    public static function hasOwnership(string $table): bool
    {
        [$name]=self::tableParts($table);
        $service=app(self::class);
        $exists=$service->columns[$name]??=LegacyDatabaseSchema::hasColumn($name,'school_id');
        if (!$exists && (SchoolContext::id()!==1 || config('portal_tenancy.enabled'))) {
            throw new LogicException('School ownership column is missing for '.$name);
        }
        return $exists;
    }

    public static function constrain(Builder $query,string $table): Builder
    {
        [, $alias]=self::tableParts($table);
        if (self::hasOwnership($table)) $query->where($alias.'.school_id',SchoolContext::id());
        return $query;
    }

    public static function table(string $table): Builder
    {
        return self::constrain(DB::table($table),$table);
    }

    public static function joinOn(JoinClause $join,string $table,string $first,string $operator,string $second): JoinClause
    {
        [, $alias]=self::tableParts($table);
        $join->on($first,$operator,$second);
        if (self::hasOwnership($table)) $join->where($alias.'.school_id',SchoolContext::id());
        return $join;
    }

    public static function attributes(string $table,array $values): array
    {
        if (array_key_exists('school_id',$values)) {
            if ($values['school_id']!==SchoolContext::id()) throw new LogicException('Cannot write for a different school.');
            unset($values['school_id']);
        }
        if (self::hasOwnership($table)) $values['school_id']=SchoolContext::id();
        return $values;
    }

    private static function records(string $table,array $values): array
    {
        if (!$values) return [];
        if (array_is_list($values) && is_array($values[0])) return array_map(fn($row)=>self::attributes($table,$row),$values);
        return self::attributes($table,$values);
    }

    public static function insert(string $table,array $values): bool
    {
        return self::table($table)->insert(self::records($table,$values));
    }

    public static function insertGetId(string $table,array $values): int
    {
        return (int)self::table($table)->insertGetId(self::attributes($table,$values));
    }

    public static function insertOrIgnore(string $table,array $values): int
    {
        return self::table($table)->insertOrIgnore(self::records($table,$values));
    }

    public static function updateOrInsert(string $table,array $attributes,array $values=[]): bool
    {
        return self::table($table)->updateOrInsert(self::attributes($table,$attributes),self::attributes($table,$values));
    }

    public static function exists(string $table,string $column): \Illuminate\Validation\Rules\Exists
    {
        $rule=Rule::exists($table,$column);
        if (self::hasOwnership($table)) $rule->where('school_id',SchoolContext::id());
        return $rule;
    }

    public static function unique(string $table,string $column): Unique
    {
        $rule=Rule::unique($table,$column);
        if (self::hasOwnership($table)) $rule->where('school_id',SchoolContext::id());
        return $rule;
    }
}
