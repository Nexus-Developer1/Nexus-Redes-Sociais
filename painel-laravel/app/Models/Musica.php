<?php

namespace App\Models;

use App\Services\RitmoMusica;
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
    /** As maiores vão aos bocados, como os vídeos: o servidor só aceita 20 MB por pedido. */
    public const MAX_BYTES = 100 * 1024 * 1024;

    protected $table = 'musicas';

    protected $fillable = ['nome', 'origem', 'ficheiro', 'user_id', 'ritmo'];

    protected function casts(): array
    {
        return ['ritmo' => 'array'];
    }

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

    /**
     * Opções do ffmpeg para ler esta música: diz-lhe o formato (pela extensão, que vem do tipo verdadeiro do ficheiro) e
     * só o deixa abrir ficheiros. Se fosse ele a adivinhar, um ficheiro com uma lista lá dentro fazia-o abrir outros.
     *
     * @return list<string>
     */
    public function opcoesFfmpeg(): array
    {
        $formato = ['mp3' => 'mp3', 'm4a' => 'mov', 'aac' => 'aac', 'wav' => 'wav', 'ogg' => 'ogg'][pathinfo($this->ficheiro, PATHINFO_EXTENSION)] ?? 'mp3';

        return ['-protocol_whitelist', 'file', '-f', $formato];
    }

    /**
     * O andamento e a parte mais forte (RitmoMusica). Mede-se uma vez, ao carregar ou na primeira montagem que a usar.
     *
     * @return ?array{bpm: ?float, forte: float}
     */
    public function batida(): ?array
    {
        if ($this->ritmo === null && is_file($this->caminho())) {
            try {
                $this->update(['ritmo' => app(RitmoMusica::class)->analisar($this)]);
            } catch (\Throwable $e) {
                report($e); // sem a batida, os cortes ficam nos tempos do editor
            }
        }

        return $this->ritmo;
    }

    public function url(): string
    {
        return asset('imagens-posts/musicas/'.basename($this->ficheiro));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
