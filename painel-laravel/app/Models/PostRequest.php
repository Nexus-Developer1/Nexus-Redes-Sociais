<?php

namespace App\Models;

use App\Services\FotoDeUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PostRequest extends Model
{
    public const LABELS = [
        'new' => 'Novo',
        'in_progress' => 'Em criação',
        'done' => 'Feito',
        'failed' => 'Falhou',
    ];

    protected $fillable = ['topic', 'publish_at', 'carrossel', 'status', 'user_id', 'post_id', 'error', 'noticia_id'];

    protected function casts(): array
    {
        return ['publish_at' => 'datetime', 'carrossel' => 'boolean'];
    }

    /** Pedido para a IA fazer o post de uma ideia do calendário (tema + notas + data da ideia). */
    public static function paraIdeia(Post $ideia, ?int $userId = null): self
    {
        $notas = $ideia->change_request ?: $ideia->source;

        return self::create([
            'topic' => mb_substr($ideia->title.($notas ? '. Notas: '.$notas : ''), 0, 2000),
            'publish_at' => $ideia->scheduled_at?->isFuture() ? $ideia->scheduled_at : null,
            'user_id' => $userId,
            'post_id' => $ideia->id,
        ]);
    }

    /**
     * Pedidos que ainda contam (a fazer, ou feitos com o post ainda lá): uma notícia com um destes mostra "Post pedido"
     * e não aceita outro. Os que falharam ou cujo post foi eliminado não contam.
     */
    public function scopeAtivos($q)
    {
        return $q->where(fn ($q) => $q->whereIn('status', ['new', 'in_progress'])
            ->orWhere(fn ($q) => $q->where('status', 'done')->whereHas('post')));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function noticia(): BelongsTo
    {
        return $this->belongsTo(NoticiaIa::class, 'noticia_id');
    }

    /** O endereço da notícia que deu origem ao pedido: a da página Notícias, ou o link escrito no tema. */
    public function linkDaNoticia(): ?string
    {
        $link = $this->noticia?->link ?: FotoDeUrl::primeiroEndereco((string) $this->topic);

        return $link && ! FotoDeUrl::googleNoticias($link) ? $link : null;
    }

    /** Nome curto para a barra lateral ("A IA está a fazer"): o título da notícia ou o início do tema. */
    public function nomeCurto(): string
    {
        $texto = $this->noticia?->tituloLegivel() ?: (string) $this->topic;

        return Str::limit(trim(preg_replace('/\s+/', ' ', $texto)), 60);
    }
}
