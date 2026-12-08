<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RestoreLegacySchoolAudit extends Command
{
    protected $signature='portal:restore-legacy-audit {--apply : Bevestig dat alle historische niet-gekoppelde logs eigendom zijn van school 1 en herstel de koppeling}';
    protected $description='Voorbeeld of herstel van historische auditrecords op een aantoonbaar een-schooldatabank';
    private const TABLES=['portal_sent_items','scheduled_task_runs','birthday_18_privacy_audit'];

    public function handle(): int
    {
        $apply=(bool)$this->option('apply');
        try {
            $counts=DB::transaction(function()use($apply){
                if (!Schema::hasTable('scholen')) throw new \RuntimeException('Schooltabel ontbreekt.');
                $school=DB::table('scholen')->where('id',1);
                // Registration also locks this row. Prevent concurrent registration while applying.
                if ($apply) $school->lockForUpdate();
                if (!$school->first(['id']) || DB::table('scholen')->where('id','<>',1)->exists()) {
                    throw new \RuntimeException('Herstel vereist uitsluitend school 1.');
                }
                foreach (['users','leerlingen','klassen'] as $table) {
                    if (DB::table($table)->where(fn($q)=>$q->whereNull('schoolid')->orWhere('schoolid','<>',1))->exists()) {
                        throw new \RuntimeException('Niet alle bestaande accounts en klassen zijn van school 1.');
                    }
                }
                $counts=[];
                foreach (self::TABLES as $table) {
                    if (!Schema::hasColumn($table,'school_id')) throw new \RuntimeException('Schoolkolom ontbreekt in '.$table);
                    if (DB::table($table)->whereNotNull('school_id')->where('school_id','<>',1)->exists()) {
                        throw new \RuntimeException('Andere schoolgegevens gevonden in '.$table);
                    }
                    $counts[$table]=DB::table($table)->whereNull('school_id')->count();
                }
                if ($apply) foreach (self::TABLES as $table) {
                    $counts[$table]=DB::table($table)->whereNull('school_id')->update(['school_id'=>1]);
                }
                return $counts;
            });
            $this->info('Databank: '.DB::connection()->getDatabaseName());
            foreach ($counts as $table=>$count) $this->line($table.': '.$count.' '.($apply?'gekoppeld aan school 1':'historische records zonder schoolkoppeling'));
            $this->info($apply?'Herstel voltooid. Geen andere records gewijzigd.':'Preview: niets gewijzigd. Gebruik --apply uitsluitend na bevestiging dat deze historische logs van school 1 zijn.');
            return self::SUCCESS;
        } catch (\Illuminate\Database\QueryException) {
            $this->error('Databankcontrole of herstel mislukt; controleer de databank en het schema.');
            return self::FAILURE;
        } catch (\RuntimeException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
