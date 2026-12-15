<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "Tenho interesse" / "Não tenho interesse" em cada notícia (15 dez): uma marca para a equipa, com quem e quando.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('noticias_ia', function (Blueprint $table) {
            $table->boolean('interesse')->nullable()->index(); // null = ainda ninguém disse
            $table->foreignId('interesse_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('interesse_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('noticias_ia', function (Blueprint $table) {
            $table->dropConstrainedForeignId('interesse_por');
            $table->dropColumn(['interesse', 'interesse_em']);
        });
    }
};
