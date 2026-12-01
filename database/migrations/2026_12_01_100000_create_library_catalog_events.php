<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        if (Schema::hasTable('library_catalog_events')) return;
        Schema::create('library_catalog_events',function(Blueprint $t){
            $t->id();
            $t->unsignedBigInteger('book_id')->nullable();
            $t->unsignedBigInteger('copy_id')->nullable();
            $t->string('title',255);
            $t->string('barcode',60)->nullable();
            $t->string('actor',120)->nullable();
            $t->string('action',80);
            $t->text('detail')->nullable();
            $t->timestamp('created_at')->index();
        });
    }
    public function down(): void { Schema::dropIfExists('library_catalog_events'); }
};
