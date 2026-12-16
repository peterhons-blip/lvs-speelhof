<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('school_connections', function (Blueprint $table) {
            $table->unsignedBigInteger('school_id');
            $table->string('kind', 20);
            $table->text('payload');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
            $table->primary(['school_id','kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_connections');
    }
};
