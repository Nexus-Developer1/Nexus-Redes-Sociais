<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Papéis no painel (16 dez): admin (tudo), aprovador (aprova, rejeita, pede alterações) e editor (cria, edita e pede
 * posts à IA, mas não decide). Com o portal ligado o papel vem da Gestão do portal (acessos.papel da app redes-sociais).
 * Quem já cá estava fica como estava: administradores = admin, os outros = aprovador (até hoje todos aprovavam).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('papel', 20)->nullable()->after('is_admin');
        });
        DB::table('users')->where('is_admin', true)->update(['papel' => 'admin']);
        DB::table('users')->where('is_admin', false)->update(['papel' => 'aprovador']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('papel');
        });
    }
};
