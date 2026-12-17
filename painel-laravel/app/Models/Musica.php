<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\File;

/**
 * Uma música para os Reels (17 dez). A equipa carrega músicas livres de direitos (ex.: Pixabay Music ou a biblioteca
 * de áudio do YouTube); o editor escolhe uma por Reel. As músicas do próprio Instagram não se podem usar pela API.
 * Ficheiros em public/imagens-posts/musicas/ (nome aleatório).
 */
class Musica extends Model
{
    protected $table = 'musicas';

    protected $fillable = ['nome', 'origem', 'ficheiro', 'user_id'];

    protected static function booted(): void
    {
        // Ao remover, o ficheiro sai também; os Reels já feitos ficam iguais (o som está dentro do vídeo).
        static::deleted(fn (Musica $m) => File::delete($m->caminho()));
    }

    public static function pasta(): string
    {
        return public_path('imagens-posts/musicas');
    }

    public function caminho(): string
    {
        return self::pasta().'/'.basename($this->ficheiro);
    }

    public function url(): string
    {
        return asset('imagens-posts/musicas/'.basename($this->ficheiro));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Quantos posts por publicar a têm escolhida. */
    public function emUso(): int
    {
        return Post::whereNotNull('design')->whereNotIn('status', [Post::PUBLISHED, Post::REJECTED])->get(['id', 'design'])
            ->filter(fn (Post $p) => (int) ($p->design['reel']['musica'] ?? 0) === $this->id)->count();
    }
}
