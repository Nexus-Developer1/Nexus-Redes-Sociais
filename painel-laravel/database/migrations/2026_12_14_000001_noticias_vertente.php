<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notícias em três vertentes (IA, parceiros tecnológicos e cibersegurança): a coluna "vertente" substitui o
 * "parceiro" (verdadeiro/falso). As notícias que já existem ficam na vertente certa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('noticias_ia', function (Blueprint $table) {
            $table->string('vertente', 12)->default('ia')->index();
        });
        DB::table('noticias_ia')->where('parceiro', true)->update(['vertente' => 'parceiros']);
        Schema::table('noticias_ia', function (Blueprint $table) {
            $table->dropIndex(['parceiro']);
            $table->dropColumn('parceiro');
        });
    }

    public function down(): void
    {
        Schema::table('noticias_ia', function (Blueprint $table) {
            $table->boolean('parceiro')->default(false)->index();
        });
        DB::table('noticias_ia')->where('vertente', 'parceiros')->update(['parceiro' => true]);
        DB::table('noticias_ia')->where('vertente', 'ciber')->delete();
        Schema::table('noticias_ia', function (Blueprint $table) {
            $table->dropIndex(['vertente']);
            $table->dropColumn('vertente');
        });
    }
};
