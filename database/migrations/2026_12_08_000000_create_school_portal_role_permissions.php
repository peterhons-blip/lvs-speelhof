<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('school_portal_role_permissions')) {
            Schema::create('school_portal_role_permissions',function(Blueprint $t){
                $t->id();
                $t->unsignedBigInteger('school_id');
                $t->string('role',50);
                $t->string('permission',100);
                $t->timestamps();
                $t->unique(['school_id','role','permission'],'school_role_perm_unique');
            });
        }
        // Never copy school 1 permissions to other schools.
    }

    public function down(): void
    {
        throw new \RuntimeException('Schoolgebonden rechten kunnen gegevens bevatten. Herstel via gecontroleerde back-up.');
    }
};
