<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('school_birthday_settings')) Schema::create('school_birthday_settings',function(Blueprint $table){
            $table->unsignedBigInteger('school_id');
            $table->string('setting_key',120);
            $table->text('setting_value');
            $table->primary(['school_id','setting_key']);
        });
    }
    public function down(): void { throw new RuntimeException('Schoolinstellingen mogen niet automatisch verwijderd worden.'); }
};
