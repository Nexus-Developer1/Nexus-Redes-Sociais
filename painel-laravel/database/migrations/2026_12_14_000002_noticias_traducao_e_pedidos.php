<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notícias: o título e a descrição traduzidos para português de Portugal (pela IA, depois de cada recolha)
 * e, em cada pedido de post, a notícia de onde veio (para a notícia mostrar "Post pedido" e não se pedir duas vezes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('noticias_ia', function (Blueprint $table) {
            $table->string('titulo_pt', 400)->nullable();
            $table->text('descricao_pt')->nullable();
        });
        Schema::table('post_requests', function (Blueprint $table) {
            // sem chave estrangeira: se a notícia sair, o pedido e o post ficam
            $table->unsignedBigInteger('noticia_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('post_requests', function (Blueprint $table) {
            $table->dropIndex(['noticia_id']);
            $table->dropColumn('noticia_id');
        });
        Schema::table('noticias_ia', function (Blueprint $table) {
            $table->dropColumn(['titulo_pt', 'descricao_pt']);
        });
    }
};
