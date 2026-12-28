<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A batida de cada música (28 dez), para os cortes das montagens caírem no ritmo: {"bpm", "forte"}. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('musicas', fn (Blueprint $t) => $t->json('ritmo')->nullable());
    }

    public function down(): void
    {
        Schema::table('musicas', fn (Blueprint $t) => $t->dropColumn('ritmo'));
    }
};
