<?php

use App\Services\SchoolData;
use App\Support\LegacyDatabaseSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!config('portal_tenancy.legacy_lvs_school_verified')) throw new \RuntimeException('Bevestig eerst de eigenaar van alle historische LVS-, kalender- en auditgegevens op een gecontroleerde kopie.');
        $this->assertReady();
        foreach (SchoolData::CORE_TABLES as $table) {
            if (!LegacyDatabaseSchema::hasColumn($table,'school_id')) Schema::table($table,fn(Blueprint $t)=>$t->unsignedBigInteger('school_id')->default(1)->index('tenant_'.$table));
        }
        $columns=['school_id','school_year','name','source'];
        if (!collect($this->indexes('school_calendar_closures'))->contains(fn($i)=>$i['unique'] && $i['columns']===$columns)) {
            Schema::table('school_calendar_closures',fn(Blueprint $t)=>$t->unique($columns,'tenant_calendar_closure_unique'));
        }
        foreach ($this->indexes('school_calendar_closures') as $name=>$index) {
            if ($name==='PRIMARY' || !$index['unique'] || $index['columns']!==['school_year','name','source']) continue;
            if (!preg_match('/\A[a-zA-Z0-9_]+\z/D',$name)) throw new \RuntimeException('Onverwachte indexnaam.');
            Schema::table('school_calendar_closures',fn(Blueprint $t)=>$t->dropUnique($name));
        }
    }

    /** Read-only checks; shared with the deployment preflight. */
    public function assertReady(): void
    {
        if (!in_array(DB::connection()->getDriverName(),['mysql','mariadb'],true)) throw new \RuntimeException('Deze datamigratie vereist MariaDB/MySQL.');
        foreach (SchoolData::CORE_TABLES as $table) {
            if (!Schema::hasTable($table)) throw new \RuntimeException('Ontbrekende tabel: '.$table);
            if (LegacyDatabaseSchema::hasColumn($table,'school_id') && DB::table($table)->where(fn($q)=>$q->whereNull('school_id')->orWhere('school_id','<>',1))->exists()) {
                throw new \RuntimeException('Onbevestigde schoolkoppeling in '.$table);
            }
        }
        // Never reassign a historical incident of another school.
        if (DB::table('meldingen as m')->leftJoin('leerlingen as p','p.id','=','m.leerlingId')
            ->where(fn($q)=>$q->whereNull('p.id')->orWhereNull('p.schoolid')->orWhere('p.schoolid','<>',1))->exists()) {
            throw new \RuntimeException('Niet alle meldingen zijn aantoonbaar van school 1. Een aparte gegevensmigratie is vereist.');
        }
        foreach ([
            ['meldingen','meldingssoortId','meldingssoorten',false],
            ['meldingssoorten','meldingscategorieId','meldingscategorien',false],
            ['lvs_followup_rules','category_id','meldingscategorien',true],
            ['lvs_followup_rules','type_id','meldingssoorten',true],
            ['lvs_followup_events','melding_id','meldingen',false],
            ['lvs_followup_events','rule_id','lvs_followup_rules',false],
            ['lvs_followup_events','leerling_id','leerlingen',false],
        ] as [$child,$key,$parent,$nullable]) {
            $missing=DB::table($child.' as c')->leftJoin($parent.' as p','p.id','=','c.'.$key)->whereNull('p.id');
            if ($nullable) $missing->whereNotNull('c.'.$key);
            if ($missing->exists()) throw new \RuntimeException('Onvolledige relatie in '.$child);
        }
        if (DB::table('lvs_followup_events as e')->join('meldingen as m','m.id','=','e.melding_id')->whereColumn('e.leerling_id','<>','m.leerlingId')->exists()) {
            throw new \RuntimeException('Opvolghistoriek verwijst naar een andere leerling dan de melding.');
        }
        // Legacy taxonomy DDL is not completely available in the repository.
        // Do not guess which custom unique indexes may be safely removed.
        foreach (['meldingscategorien','meldingssoorten'] as $table) {
            foreach ($this->indexes($table) as $name=>$index) {
                if ($name!=='PRIMARY' && $index['unique'] && !in_array('school_id',$index['columns'],true)
                    && !in_array('id',$index['columns'],true)) {
                    throw new \RuntimeException('Onverwachte globale unieke sleutel '.$name.' in '.$table.'; beoordeel de echte schema-inventaris.');
                }
            }
        }
    }

    private function indexes(string $table): array
    {
        $rows=DB::select('SELECT INDEX_NAME AS name,NON_UNIQUE AS non_unique,COLUMN_NAME AS col FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX',[$table]);
        $out=[];
        foreach ($rows as $row) {
            $out[$row->name]['unique']=!(int)$row->non_unique;
            $out[$row->name]['columns'][]=$row->col;
        }
        return $out;
    }

    public function down(): void
    {
        throw new \RuntimeException('Schoolgebonden gegevens niet samenvoegen. Herstel een gecontroleerde back-up.');
    }
};
