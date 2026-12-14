<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cada vertente das notícias (IA, parceiros tecnológicos, cibersegurança) tem os seus resumos. Os que já havia são de IA. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resumos_ia', function (Blueprint $table) {
            $table->string('vertente', 20)->default('ia')->index();
        });
    }

    public function down(): void
    {
        Schema::table('resumos_ia', function (Blueprint $table) {
            $table->dropIndex(['vertente']);
            $table->dropColumn('vertente');
        });
    }
};
