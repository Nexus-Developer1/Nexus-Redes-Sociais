<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Posts em vídeo: a montagem com os vídeos e fotos da biblioteca, feita em segundo plano por post:montagens.
        Schema::table('posts', function (Blueprint $table) {
            $table->json('montagem')->nullable();                      // cenas, abertura, fecho, música e som
            $table->string('montagem_estado', 20)->nullable()->index(); // a_fazer | pronto | falhou (null = ainda sem cenas)
            $table->string('montagem_pedido', 40)->nullable();          // muda em cada "Guardar": o vídeo de um pedido antigo não serve
            $table->string('montagem_erro', 300)->nullable();
            $table->unsignedTinyInteger('montagem_tentativas')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex(['montagem_estado']);
        });
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn(['montagem', 'montagem_estado', 'montagem_pedido', 'montagem_erro', 'montagem_tentativas']);
        });
    }
};
