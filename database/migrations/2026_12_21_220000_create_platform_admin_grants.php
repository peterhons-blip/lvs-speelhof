<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('platform_admin_grants',function(Blueprint $t){
            $t->unsignedBigInteger('staff_id')->primary();
            $t->string('fingerprint',64);
            $t->unsignedBigInteger('granted_by');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        throw new \RuntimeException('Trek portaalrechten gecontroleerd in voordat deze tabel wordt verwijderd.');
    }
};
