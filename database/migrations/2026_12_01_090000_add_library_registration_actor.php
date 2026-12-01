<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['library_books','library_copies'] as $name) {
            if (!Schema::hasColumn($name,'registered_by')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->string('registered_by',120)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['library_copies','library_books'] as $name) {
            if (Schema::hasColumn($name,'registered_by')) {
                Schema::table($name, fn(Blueprint $table)=>$table->dropColumn('registered_by'));
            }
        }
    }
};
