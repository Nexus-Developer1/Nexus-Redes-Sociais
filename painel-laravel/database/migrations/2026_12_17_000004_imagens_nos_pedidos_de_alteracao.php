<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Imagens (prints ou fotos) anexadas ao "Pedir alteração" (17 dez): os nomes dos ficheiros na pasta do post. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('post_reviews', function (Blueprint $t) {
            $t->json('imagens')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('post_reviews', function (Blueprint $t) {
            $t->dropColumn('imagens');
        });
    }
};
