<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Uma notícia recolhida de um feed (RSS/Atom), numa de três vertentes: Inteligência Artificial, parceiros tecnológicos
 * da NEXUS (e então `fonte` = a marca) ou cibersegurança. O texto vem de fora: só se mostra como texto.
 */
class NoticiaIa extends Model
{
    public const IA = 'ia';

    public const PARCEIROS = 'parceiros';

    public const CIBER = 'ciber';

    protected $table = 'noticias_ia';

    protected $fillable = ['fonte', 'titulo', 'link', 'descricao', 'publicada_em', 'vertente'];

    protected function casts(): array
    {
        return ['publicada_em' => 'datetime'];
    }

    public function scopeDeIa($q)
    {
        return $q->where('vertente', self::IA);
    }

    public function scopeDeParceiros($q)
    {
        return $q->where('vertente', self::PARCEIROS);
    }

    public function scopeDeCiber($q)
    {
        return $q->where('vertente', self::CIBER);
    }
}
