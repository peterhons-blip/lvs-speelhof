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
        if (!config('portal_tenancy.legacy_library_school_verified')) {
            throw new \RuntimeException('Controleer eerst de eigenaar van alle bestaande bibliotheekgegevens in een geïsoleerde kopie. Deze migratie vereist expliciete bevestiging.');
        }
        $this->assertReady();
        foreach (SchoolData::LIBRARY_TABLES as $table) {
            if (!LegacyDatabaseSchema::hasColumn($table,'school_id')) {
                // Transitional default preserves the verified school-1 data.
                Schema::table($table,fn(Blueprint $t)=>$t->unsignedBigInteger('school_id')->default(1)->index('tenant_'.$table));
            }
        }
        foreach (['library_books'=>'isbn','library_copies'=>'barcode'] as $table=>$key) {
            $indexes=$this->indexes($table);
            if (!collect($indexes)->contains(fn($i)=>$i['unique'] && $i['columns']===['school_id',$key])) {
                Schema::table($table,fn(Blueprint $t)=>$t->unique(['school_id',$key],'tenant_'.$table.'_'.$key.'_unique'));
            }
            foreach ($this->indexes($table) as $name=>$index) {
                if ($name==='PRIMARY' || !$index['unique'] || $index['columns']!==[$key]) continue;
                if (!preg_match('/\A[a-zA-Z0-9_]+\z/D',$name)) throw new \RuntimeException('Onverwachte indexnaam.');
                Schema::table($table,fn(Blueprint $t)=>$t->dropUnique($name));
            }
        }
        foreach (['library_settings'=>'key','library_message_templates'=>'type'] as $table=>$key) {
            if (($this->indexes($table)['PRIMARY']['columns']??[])===[$key]) {
                DB::statement('ALTER TABLE '.$table.' DROP PRIMARY KEY, ADD PRIMARY KEY (school_id, '.chr(96).$key.chr(96).')');
            }
        }
    }

    /** Read-only checks; shared with the deployment preflight. */
    public function assertReady(): void
    {
        if (!in_array(DB::connection()->getDriverName(),['mysql','mariadb'],true)) throw new \RuntimeException('Deze datamigratie vereist MariaDB/MySQL.');
        foreach (SchoolData::LIBRARY_TABLES as $table) {
            if (!Schema::hasTable($table)) throw new \RuntimeException('Ontbrekende bibliotheektabel: '.$table);
            if (LegacyDatabaseSchema::hasColumn($table,'school_id') && DB::table($table)->where(fn($q)=>$q->whereNull('school_id')->orWhere('school_id','<>',1))->exists()) {
                throw new \RuntimeException('Onbevestigde schoolkoppeling in '.$table.'; niets wijzigen.');
            }
        }
        // Check all borrower relations before any DDL, including historic records.
        foreach (['library_loans','external_library_requests'] as $table) {
            $invalid=DB::table($table.' as r')
                ->leftJoin('leerlingen as p','p.id','=','r.leerling_id')
                ->leftJoin('users as u','u.id','=','r.staff_user_id')
                ->where(function($q){
                    $q->where(fn($x)=>$x->whereNotNull('r.leerling_id')->whereNotNull('r.staff_user_id'))
                      ->orWhere(fn($x)=>$x->whereNull('r.leerling_id')->whereNull('r.staff_user_id'))
                      ->orWhere(fn($x)=>$x->whereNotNull('r.leerling_id')->where(fn($y)=>$y->whereNull('p.id')->orWhereNull('p.schoolid')->orWhere('p.schoolid','<>',1)))
                      ->orWhere(fn($x)=>$x->whereNotNull('r.staff_user_id')->where(fn($y)=>$y->whereNull('u.id')->orWhereNull('u.schoolid')->orWhere('u.schoolid','<>',1)));
                })->exists();
            if ($invalid) throw new \RuntimeException('Ontleners in '.$table.' zijn niet allemaal aantoonbaar van school 1. Controleer eigendom vóór migratie.');
        }
        foreach ([
            ['library_copies','book_id','library_books'],
            ['library_loans','copy_id','library_copies'],
            ['library_loan_events','loan_id','library_loans'],
            ['library_loan_notifications','loan_id','library_loans'],
            ['library_loan_escalations','loan_id','library_loans'],
            ['library_import_items','batch_id','library_import_batches'],
            ['library_copy_events','copy_id','library_copies'],
            ['library_inventory_items','run_id','library_inventory_runs'],
            ['library_inventory_items','copy_id','library_copies'],
        ] as [$child,$key,$parent]) {
            if (DB::table($child.' as c')->leftJoin($parent.' as p','p.id','=','c.'.$key)->whereNull('p.id')->exists()) {
                throw new \RuntimeException('Onvolledige relatie in '.$child.'; controleer de bestaande gegevens.');
            }
        }
        // Preflight legacy uniqueness before any DDL.
        foreach (['library_settings'=>'key','library_message_templates'=>'type'] as $table=>$key) {
            $primary=$this->indexes($table)['PRIMARY']['columns']??[];
            if ($primary!==[$key] && $primary!==['school_id',$key]) throw new \RuntimeException('Onverwachte primaire sleutel: '.$table);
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
        throw new \RuntimeException('Schoolgebonden bibliotheekgegevens mogen niet via rollback worden samengevoegd. Herstel een gecontroleerde back-up.');
    }
};
