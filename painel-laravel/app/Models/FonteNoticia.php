<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Uma fonte de notícias acrescentada no painel (17 dez): nome e feed RSS/Atom, numa vertente (NoticiaIa::IA, PARCEIROS
 * ou CIBER). O agente lê-a como as de config/ia.php, mas sempre por App\Support\EnderecoPublico (só sites da internet).
 */
class FonteNoticia extends Model
{
    protected $table = 'fontes_noticias';

    protected $fillable = ['vertente', 'nome', 'url', 'site', 'user_id'];

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
