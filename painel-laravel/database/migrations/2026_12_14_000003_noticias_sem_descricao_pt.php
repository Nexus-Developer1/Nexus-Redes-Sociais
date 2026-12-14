<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** As descrições já não se traduzem (limite de tokens por minuto da IA): só o título (`titulo_pt`). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('noticias_ia', function (Blueprint $table) {
            $table->dropColumn('descricao_pt');
        });
    }

    public function down(): void
    {
        Schema::table('noticias_ia', function (Blueprint $table) {
            $table->text('descricao_pt')->nullable();
        });
    }
};
