<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Quién abrió cada ficha de Personal (haberes). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_admin')->create('personal_accesos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('situacion', 5);
            $table->unsignedInteger('legajo');
            $table->timestamp('created_at')->nullable();
            $table->index(['situacion', 'legajo']);
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_admin')->dropIfExists('personal_accesos');
    }
};
