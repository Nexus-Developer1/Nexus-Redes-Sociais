<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Só administradores (17 dez, a pedido): os papéis Aprovador e Editor saem. Quem tem acesso ao painel é administrador.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->update(['is_admin' => true]);
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('papel');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('papel', 20)->nullable()->after('is_admin');
        });
    }
};
