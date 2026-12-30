<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Até quando uma pessoa que não é administradora no portal pode abrir "Ligar redes" (php artisan ligacoes:acesso). */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('ligacoes_ate')->nullable()->after('is_admin');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('ligacoes_ate');
        });
    }
};
