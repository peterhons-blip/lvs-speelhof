<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class LegacyBootstrapMigrationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default'=>'sqlite',
            'database.connections.sqlite.database'=>':memory:',
            'database.connections.sqlite.url'=>null,
            'database.connections.sqlite.prefix'=>'',
        ]);
        DB::purge('sqlite');
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    private function migration(string $suffix)
    {
        return require database_path('migrations/0001_01_01_'.$suffix.'.php');
    }

    public function test_existing_tables_and_data_are_preserved_while_missing_tables_are_created(): void
    {
        $users=$this->migration('000000_create_users_table');
        $jobs=$this->migration('000002_create_jobs_table');
        $cache=$this->migration('000001_create_cache_table');
        $users->up();
        $jobs->up();
        Schema::table('users',fn(Blueprint $t)=>$t->unsignedInteger('schoolid')->nullable());
        DB::table('users')->insert(['id'=>1,'name'=>'Fictieve medewerker','email'=>'test@example.invalid','password'=>'unused','schoolid'=>1]);
        DB::table('sessions')->insert(['id'=>'test-session','payload'=>'example','last_activity'=>1]);
        DB::table('jobs')->insert(['id'=>1,'queue'=>'test','payload'=>'example','attempts'=>0,'available_at'=>1,'created_at'=>1]);

        // Recreate only the missing auxiliary tables on this isolated database.
        foreach (['password_reset_tokens','job_batches','failed_jobs'] as $table) Schema::drop($table);
        $users->up(); $cache->up(); $jobs->up();
        foreach (['users','sessions','jobs','password_reset_tokens','cache','cache_locks','job_batches','failed_jobs'] as $table) {
            self::assertTrue(Schema::hasTable($table));
        }
        self::assertSame(1,(int)DB::table('users')->where('id',1)->value('schoolid'));
        self::assertSame('example',DB::table('sessions')->where('id','test-session')->value('payload'));
        self::assertSame('example',DB::table('jobs')->where('id',1)->value('payload'));
        $users->up(); $cache->up(); $jobs->up();
        self::assertSame(1,DB::table('users')->count());
        self::assertSame(1,DB::table('sessions')->count());
        self::assertSame(1,DB::table('jobs')->count());
    }

    public function test_incompatible_existing_table_stops_before_creating_other_tables(): void
    {
        Schema::create('users',fn(Blueprint $table)=>$table->id());
        try {
            $this->migration('000000_create_users_table')->up();
            self::fail('Incompatible legacy table was silently accepted.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('mist vereiste kolommen',$exception->getMessage());
        }
        self::assertFalse(Schema::hasTable('sessions'));
        self::assertFalse(Schema::hasTable('password_reset_tokens'));
    }

    public function test_class_name_length_migration_preserves_existing_campus_classes(): void
    {
        Schema::create('klassen',function(Blueprint $t){
            $t->id();
            $t->unsignedInteger('schoolid');
            $t->string('klasnaam',8);
            $t->string('smartschool_code',64);
            $t->unique(['schoolid','smartschool_code']);
        });
        DB::table('klassen')->insert(['id'=>1,'schoolid'=>1,'klasnaam'=>'5 WEWI','smartschool_code'=>'test']);
        $migration=require database_path('migrations/2026_12_16_235000_expand_class_name_length.php');
        $migration->up();
        DB::table('klassen')->insert(['id'=>2,'schoolid'=>2,'klasnaam'=>'2A MAWE 1','smartschool_code'=>'test']);
        $migration->down();
        self::assertSame('5 WEWI',DB::table('klassen')->where('id',1)->value('klasnaam'));
        self::assertSame('2A MAWE 1',DB::table('klassen')->where('id',2)->value('klasnaam'));
        self::assertSame(2,DB::table('klassen')->count());
    }

    public function test_rollback_cannot_drop_adopted_tables(): void
    {
        $migration=$this->migration('000000_create_users_table');
        $migration->up();
        try {
            $migration->down();
            self::fail('Rollback must never drop adopted users.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('niet automatisch verwijderen',$exception->getMessage());
        }
        self::assertTrue(Schema::hasTable('users'));
    }
}
