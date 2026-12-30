<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A ligação às contas da Meta (Facebook e Instagram), feita por um administrador na página "Ligar redes". Uma só linha. */
    public function up(): void
    {
        Schema::create('ligacoes_meta', function (Blueprint $table) {
            $table->id();
            $table->string('app_id', 40)->nullable();
            $table->text('app_segredo')->nullable();      // cifrado
            $table->string('configuracao_id', 40)->nullable();
            $table->string('pagina_id', 40)->nullable();
            $table->string('pagina_nome')->nullable();
            $table->text('pagina_chave')->nullable();     // cifrado
            $table->string('instagram_id', 40)->nullable();
            $table->string('instagram_nome')->nullable();
            $table->boolean('facebook')->default(false);  // publicar aqui
            $table->boolean('instagram')->default(false);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('ligada_em')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ligacoes_meta');
    }
};
