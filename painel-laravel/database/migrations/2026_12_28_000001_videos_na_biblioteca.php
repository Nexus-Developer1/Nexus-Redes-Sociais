<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vídeos na biblioteca (tipo "video"): convertidos em segundo plano por biblioteca:videos.
        Schema::table('imagens_biblioteca', function (Blueprint $table) {
            $table->string('estado', 20)->default('pronto')->index(); // pronto | a_preparar | falhou
            $table->string('erro', 300)->nullable();
            $table->string('enviado')->nullable();                   // o ficheiro enviado, até ser convertido
            $table->string('capa')->nullable();
            $table->decimal('duracao', 7, 2)->nullable();             // segundos
            $table->unsignedInteger('largura')->nullable();
            $table->unsignedInteger('altura')->nullable();
            $table->unsignedTinyInteger('tentativas')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('imagens_biblioteca', function (Blueprint $table) {
            $table->dropIndex(['estado']);
        });
        Schema::table('imagens_biblioteca', function (Blueprint $table) {
            $table->dropColumn(['estado', 'erro', 'enviado', 'capa', 'duracao', 'largura', 'altura', 'tentativas']);
        });
    }
};
