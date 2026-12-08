<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $clauses=$this->plannedClauses();
        // One ALTER, new scoped keys first. Existing numeric IDs and permissions remain intact.
        if ($clauses) DB::statement('ALTER TABLE users '.implode(', ',$clauses));
    }

    /** Read-only checks; returns the clauses, never executes them. */
    public function plannedClauses(): array
    {
        if (!in_array(DB::connection()->getDriverName(),['mysql','mariadb'],true)) {
            throw new \RuntimeException('Schoolgebonden personeelsidentiteiten vereisen MariaDB/MySQL.');
        }
        if (!Schema::hasColumns('users',['id','schoolid','email','gebruikersnaam','smartschool_gebruikersnaam'])
            || !Schema::hasTable('scholen')) {
            throw new \RuntimeException('Onvolledige legacy-personeelsstructuur.');
        }
        // Never guess the owner of existing accounts or resolve duplicates by merging them.
        if (DB::table('users as u')->leftJoin('scholen as s','s.id','=','u.schoolid')
            ->where(fn($q)=>$q->whereNull('s.id')->orWhere('u.schoolid','<',1))->exists()) {
            throw new \RuntimeException('Personeelsaccounts zonder geldige school. Controleer eigendom vóór migratie.');
        }
        $targets=[
            'tenant_users_email_unique'=>'email',
            'tenant_users_username_unique'=>'gebruikersnaam',
            'tenant_users_ss_username_unique'=>'smartschool_gebruikersnaam',
        ];
        $indexes=collect(Schema::getIndexes('users'))->keyBy('name');
        $clauses=[];
        foreach ($targets as $name=>$column) {
            if (DB::table('users')->select('schoolid',$column)->whereNotNull($column)
                ->groupBy('schoolid',$column)->havingRaw('COUNT(*) > 1')->exists()) {
                throw new \RuntimeException('Dubbele personeelsidentiteit binnen dezelfde school: '.$column.'. Niets samenvoegen.');
            }
            $existing=$indexes->get($name);
            if ($existing && (!$existing['unique'] || $existing['columns']!==['schoolid',$column])) {
                throw new \RuntimeException('Onverwachte bestaande index '.$name);
            }
            if (!$existing) $clauses[]='ADD UNIQUE INDEX '.$name.' (schoolid, '.$column.')';
        }
        foreach ($indexes as $name=>$index) {
            if (!$index['unique'] || $index['primary'] || in_array('schoolid',$index['columns'],true)
                || in_array('id',$index['columns'],true)) continue;
            // Only remove the two global indexes confirmed by the schema audit.
            if (($name==='email' && $index['columns']===['email'])
                || ($name==='gebruikersnaam' && $index['columns']===['gebruikersnaam'])) {
                $clauses[]='DROP INDEX '.$name;
            } else {
                throw new \RuntimeException('Onverwachte globale unieke personeelsindex: '.$name);
            }
        }
        // Prevent new unowned accounts. The inspected column is signed INT.
        $column=DB::selectOne("SELECT COLUMN_TYPE AS column_type,IS_NULLABLE AS nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='schoolid'");
        if (!$column || !preg_match('/\Aint(?:\(\d+\))?\z/iD',$column->column_type)) {
            throw new \RuntimeException('Onverwacht type voor users.schoolid.');
        }
        if ($column->nullable==='YES') $clauses[]='MODIFY COLUMN schoolid INT NOT NULL';
        return $clauses;
    }

    public function down(): void
    {
        throw new \RuntimeException('Personeelsaccounts van verschillende scholen mogen niet worden samengevoegd. Herstel een gecontroleerde back-up.');
    }
};
