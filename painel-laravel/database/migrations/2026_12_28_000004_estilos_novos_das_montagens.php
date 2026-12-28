<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Os estilos das montagens passaram a ser outros (28 dez): cada montagem guardada fica com o mais parecido. */
return new class extends Migration
{
    private const NOVOS = [
        'dinamico' => 'batida', 'energico' => 'batida', 'secos' => 'letras', 'neon' => 'tres', 'contraste' => 'revista',
        'elegante' => 'revista', 'calmo' => 'cinema', // o "album" e o "cinema" mantêm o nome
    ];

    public function up(): void
    {
        foreach (DB::table('posts')->whereNotNull('montagem')->get(['id', 'montagem']) as $post) {
            $montagem = json_decode($post->montagem, true);
            $novo = self::NOVOS[$montagem['estilo'] ?? 'dinamico'] ?? null;
            if ($novo) {
                DB::table('posts')->where('id', $post->id)->update(['montagem' => json_encode(['estilo' => $novo] + $montagem)]);
            }
        }
    }
};
