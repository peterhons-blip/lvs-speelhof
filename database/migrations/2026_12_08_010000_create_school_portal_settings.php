<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('school_portal_settings')) Schema::create('school_portal_settings',function(Blueprint $t){
            $t->unsignedBigInteger('school_id')->primary();
            $t->string('portal_host',253)->unique();
            $t->string('school_name',180);
            $t->string('campus',120)->nullable();
            $t->string('city',120);
            $t->string('portal_name',120)->default('Schoolportaal');
            $t->string('smartschool_host',253);
            $t->string('oauth_client_id',200)->nullable();
            $t->text('oauth_client_secret')->nullable();
            $t->text('soap_accesscode')->nullable();
            $t->string('soap_path',200)->nullable();
            $t->string('smartschool_sender',120)->nullable();
            $t->longText('modules');
            $t->boolean('external_messages_enabled')->default(false);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('school_portal_audit')) Schema::create('school_portal_audit',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('school_id')->index();
            $t->unsignedBigInteger('actor_id');
            $t->string('event',80);
            $t->text('changed_fields');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        throw new \RuntimeException('Schoolconfiguratie en auditgegevens vereisen een gecontroleerde back-up.');
    }
};
