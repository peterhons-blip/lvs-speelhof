<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('school_portal_settings')) throw new \RuntimeException('Schoolconfiguratietabel ontbreekt.');
        if (!Schema::hasColumn('school_portal_settings','portal_slug')) {
            Schema::table('school_portal_settings',fn(Blueprint $t)=>$t->string('portal_slug',80)->nullable()->unique('school_portal_slug_unique'));
        }
        // Existing host mappings remain intact, but a new central school needs no host.
        Schema::table('school_portal_settings',fn(Blueprint $t)=>$t->string('portal_host',253)->nullable()->change());
    }

    public function down(): void
    {
        throw new \RuntimeException('Bewaar schoollinks en configuratie; herstel via een gecontroleerde back-up.');
    }
};
