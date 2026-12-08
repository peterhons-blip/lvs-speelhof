<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class AuditSchoolSchema extends Command
{
    protected $signature='portal:school-schema';
    protected $description='Toon uitsluitend MariaDB/MySQL-schemametadata, geen rijen of instellingen';

    public function handle(): int
    {
        if (!in_array(DB::connection()->getDriverName(),['mysql','mariadb'],true)) {
            $this->error('Deze audit vereist MariaDB of MySQL.');
            return self::FAILURE;
        }
        $tables=DB::select('SELECT TABLE_NAME AS table_name,ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME');
        $columns=DB::select('SELECT TABLE_NAME AS table_name,COLUMN_NAME AS column_name,COLUMN_TYPE AS column_type,IS_NULLABLE AS nullable,DATA_TYPE AS data_type,COLUMN_KEY AS column_key,EXTRA AS extra,CHARACTER_MAXIMUM_LENGTH AS max_length,(COLUMN_DEFAULT IS NOT NULL) AS has_default FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION');
        $indexes=DB::select('SELECT TABLE_NAME AS table_name,INDEX_NAME AS index_name,NON_UNIQUE AS non_unique,SEQ_IN_INDEX AS sequence_no,COLUMN_NAME AS column_name FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX');
        $relations=DB::select('SELECT TABLE_NAME AS table_name,CONSTRAINT_NAME AS constraint_name,COLUMN_NAME AS column_name,REFERENCED_TABLE_NAME AS parent_table,REFERENCED_COLUMN_NAME AS parent_column FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL AND REFERENCED_TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION');
        $this->line(json_encode(['tables'=>$tables,'columns'=>$columns,'indexes'=>$indexes,'relations'=>$relations],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
