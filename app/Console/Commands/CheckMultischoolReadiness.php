<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only preflight for an existing single-school database. No migrations, writes, credentials or personal data in output. */
final class CheckMultischoolReadiness extends Command
{
    protected $signature='portal:multischool-preflight';
    protected $description='Controleer de bestaande databank vóór multischoolmigratie (alleen lezen)';

    private const CHECKS=[
        '2026_12_08_020000_prepare_school_owned_library_data'=>'assertReady',
        '2026_12_08_030000_prepare_school_owned_lvs_data'=>'assertReady',
        '2026_12_08_060000_scope_staff_account_identities'=>'plannedClauses',
    ];

    public function handle(): int
    {
        if (!in_array(DB::connection()->getDriverName(),['mysql','mariadb'],true)) {
            $this->error('Deze controle vereist MySQL/MariaDB.');
            return self::FAILURE;
        }
        try {
            // Read only; do not instantiate migration repository or invoke migrate.
            $actual=DB::selectOne('SELECT DATABASE() AS db',[],false);
            $this->info('Databank: '.$actual->db.' (alleen-lezen controle)');
            $applied=DB::table('migrations')->pluck('migration')->all();
            $failed=false;
            foreach (glob(database_path('migrations/*.php'))?:[] as $file) {
                $name=basename($file,'.php');
                if (str_starts_with($name,'2026_12_08_')) continue;
                if (!in_array($name,$applied,true)) {
                    $this->error('Ontbrekende voorafgaande migratie: '.$name);
                    $failed=true;
                }
            }
            // Only classify a legacy database as a single-school candidate if
            // all existing people and classes belong to school 1. No ownership guesses.
            if (!DB::table('scholen')->where('id',1)->exists()) {
                $this->error('De bestaande school 1 ontbreekt.');
                $failed=true;
            }
            foreach (['users','leerlingen','klassen'] as $table) {
                $invalid=DB::table($table)->where(fn($q)=>$q->whereNull('schoolid')->orWhere('schoolid','<>',1))->count();
                if ($invalid) {
                    $this->error($table.': '.$invalid.' record(s) niet aantoonbaar van school 1.');
                    $failed=true;
                } else {
                    $this->info($table.': alle bestaande records gekoppeld aan school 1.');
                }
            }
            if (DB::table('scholen')->where('id','<>',1)->exists()) {
                $this->error('Er zijn andere schoolrecords. Bevestig eerst afzonderlijk de bestaande gegevensverdeling.');
                $failed=true;
            }
            $invalidClasses=DB::table('leerlingen as p')->leftJoin('klassen as k','k.id','=','p.klasid')
                ->whereNotNull('p.klasid')->where(fn($q)=>$q->whereNull('k.id')->orWhereColumn('k.schoolid','<>','p.schoolid'))->count();
            if ($invalidClasses) {
                $this->error('Leerling-klasrelaties: '.$invalidClasses.' onvolledige of niet-schoolgebonden koppeling(en).');
                $failed=true;
            }
            foreach (['portal_sent_items','scheduled_task_runs','birthday_18_privacy_audit'] as $table) {
                if (!Schema::hasTable($table)) {
                    $this->error('Ontbrekende audittabel '.$table);
                    $failed=true;
                }
            }
            foreach (self::CHECKS as $migration=>$method) {
                if (in_array($migration,$applied,true)) {
                    $this->line($migration.': reeds uitgevoerd; niet opnieuw als legacymigratie gecontroleerd.');
                    continue;
                }
                try {
                    $instance=require database_path('migrations/'.$migration.'.php');
                    $instance->$method();
                    $this->info($migration.': voorcontroles OK.');
                } catch (\Illuminate\Database\QueryException) {
                    $this->error($migration.': databankcontrole mislukt. Controleer het schema en de leesrechten.');
                    $failed=true;
                } catch (\RuntimeException $exception) {
                    // The migration guards emit fixed schema/ownership descriptions only.
                    $this->error($migration.': '.$exception->getMessage());
                    $failed=true;
                }
            }
            if ($failed) {
                $this->error('STOP: eerst de gemelde afwijkingen onderzoeken. Niets gewijzigd.');
                return self::FAILURE;
            }
            $this->info('Voorcontroles OK. Geen wijzigingen uitgevoerd. Controleer ook een herstelbare back-up, eigendom van historische data en een daadwerkelijke migratie op een afgeschermde kopie.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Voorcontrole niet voltooid. Controleer de databankverbinding, leesrechten en de bestaande tabelstructuur. Niets gewijzigd.');
            return self::FAILURE;
        }
    }
}
