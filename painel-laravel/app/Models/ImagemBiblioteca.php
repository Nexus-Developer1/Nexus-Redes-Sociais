<?php

namespace App\Models;

use App\Services\PostRenderer;
use App\Services\VideosBiblioteca;
use App\Support\Miniatura;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\File;

/** Uma imagem da biblioteca da NEXUS (foto própria, foto oficial de produto ou logótipo de parceiro) ou, desde 28 dez, um vídeo. */
class ImagemBiblioteca extends Model
{
    protected $table = 'imagens_biblioteca';

    public const TIPOS = [
        'foto' => 'Fotos',
        'produto' => 'Produtos',
        'logo' => 'Logótipos de parceiros',
    ];

    /** Os vídeos entram por outro caminho (VideosBiblioteca) e não servem para os campos dos posts. */
    public const VIDEO = 'video';

    /** Tudo o que há na biblioteca, para os filtros da página. */
    public const SECCOES = self::TIPOS + [self::VIDEO => 'Vídeos'];

    /** Estados de um vídeo (as imagens estão sempre prontas). */
    public const PRONTO = 'pronto';

    public const A_PREPARAR = 'a_preparar';

    public const FALHOU = 'falhou';

    /** Que tipo de imagem serve para cada campo do post. */
    public const PARA_CAMPO = ['foto' => 'foto', 'produto' => 'produto', 'parceiro' => 'logo'];

    protected $fillable = ['tipo', 'descricao', 'ficheiro', 'user_id', 'estado', 'erro', 'enviado', 'capa', 'duracao', 'largura', 'altura'];

    protected $attributes = ['estado' => self::PRONTO];

    public function eVideo(): bool
    {
        return $this->tipo === self::VIDEO;
    }

    /** "0:08", "1:25" */
    public function duracaoTexto(): string
    {
        $s = max(1, (int) round((float) $this->duracao));

        return intdiv($s, 60).':'.str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT);
    }

    /** Largura a dividir pela altura, tal como se vê (0.8 é um post 4:5). */
    public function razao(): float
    {
        [$l, $a] = $this->largura && $this->altura ? [$this->largura, $this->altura]
            : ((@getimagesize($this->eVideo() ? self::pasta().'/'.$this->capa : $this->caminho())) ?: [1, 1]);

        return $l / max(1, $a);
    }

    public static function pasta(): string
    {
        return public_path('imagens-posts/biblioteca');
    }

    public function caminho(): string
    {
        return self::pasta().'/'.$this->ficheiro;
    }

    public function url(): string
    {
        return asset('imagens-posts/biblioteca/'.$this->ficheiro);
    }

    /** A imagem de capa de um vídeo, em tamanho grande ("" nas fotos). */
    public function capaUrl(): string
    {
        return $this->eVideo() && $this->capa ? asset('imagens-posts/biblioteca/'.$this->capa) : '';
    }

    /** Para a grelha da biblioteca: as fotos em miniatura; logótipos e produtos (PNG transparentes) como estão. */
    public function miniaturaUrl(): string
    {
        if ($this->eVideo()) {
            return $this->capa ? Miniatura::url('imagens-posts/biblioteca/'.$this->capa, 600) : '';
        }

        return $this->tipo === 'foto'
            ? Miniatura::url('imagens-posts/biblioteca/'.$this->ficheiro, 600)
            : $this->url();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Copia a imagem para a pasta do post (os modelos só usam ficheiros dessa pasta). Devolve o nome. */
    public function copiarPara(Post $post): string
    {
        $ext = pathinfo($this->ficheiro, PATHINFO_EXTENSION);
        $nome = 'bib-'.$this->id.'.'.$ext;
        File::ensureDirectoryExists(PostRenderer::pasta($post));
        File::copy($this->caminho(), PostRenderer::pasta($post).'/'.$nome);

        return $nome;
    }

    protected static function booted(): void
    {
        // Ao remover da biblioteca, o ficheiro sai também (os posts já feitos têm a sua cópia).
        static::deleted(function (self $img) {
            File::delete($img->caminho());
            if ($img->capa) {
                File::delete(self::pasta().'/'.$img->capa);
            }
            if ($img->enviado) {
                File::delete(VideosBiblioteca::pasta().'/'.basename($img->enviado));
            }
        });
    }
}
