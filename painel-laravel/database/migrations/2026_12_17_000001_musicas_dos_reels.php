<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Músicas para os Reels (17 dez): carregadas pela equipa, livres de direitos. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('musicas', function (Blueprint $t) {
            $t->id();
            $t->string('nome', 120);
            $t->string('origem', 200)->nullable(); // de onde veio e a licença (ex.: "Pixabay Music, uso livre")
            $t->string('ficheiro', 80);
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('musicas');
    }
};
