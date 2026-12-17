<?php

use App\Models\NoticiaIa;
use App\Support\Idioma;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fontes de notícias acrescentadas no painel (17 dez), além das de config/ia.php. E as notícias já recolhidas que não estão
 * em português nem em inglês (o blog da VMware em japonês, o da DataCore em francês e italiano) saem.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fontes_noticias', function (Blueprint $t) {
            $t->id();
            $t->string('vertente', 20);
            $t->string('nome', 60);
            $t->string('url', 700); // o feed RSS/Atom (encontrado a partir do site, se foi o site que se escreveu)
            $t->string('site', 700)->nullable(); // o que a pessoa escreveu
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['vertente', 'nome']);
        });

        DB::table('noticias_ia')->select(['id', 'titulo', 'descricao'])->orderBy('id')->chunk(500, function ($lista) {
            $sair = $lista->reject(fn ($n) => Idioma::portuguesOuIngles($n->titulo.' '.$n->descricao))->pluck('id');
            if ($sair->isNotEmpty()) {
                NoticiaIa::whereIn('id', $sair)->delete();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fontes_noticias');
    }
};
