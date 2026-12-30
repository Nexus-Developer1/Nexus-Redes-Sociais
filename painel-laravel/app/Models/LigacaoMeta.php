<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Once;

/**
 * A ligação do painel às contas da Meta (30 dez): a app da NEXUS na Meta e, depois do login de um administrador, a página
 * de Facebook e a conta de Instagram onde se publica. Uma só linha. O segredo da app e a chave da página ficam cifrados.
 */
class LigacaoMeta extends Model
{
    protected $table = 'ligacoes_meta';

    protected $fillable = ['app_id', 'app_segredo', 'configuracao_id', 'pagina_id', 'pagina_nome', 'pagina_chave',
        'instagram_id', 'instagram_nome', 'facebook', 'instagram', 'user_id', 'ligada_em'];

    protected $hidden = ['app_segredo', 'pagina_chave'];

    protected function casts(): array
    {
        return ['app_segredo' => 'encrypted', 'pagina_chave' => 'encrypted', 'facebook' => 'boolean', 'instagram' => 'boolean',
            'ligada_em' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Once::flush());
    }

    /** A ligação atual (ou uma vazia, por gravar). Lida uma só vez por pedido: os cartões dos posts perguntam todos. */
    public static function atual(): self
    {
        return once(fn () => self::query()->oldest('id')->first() ?? new self);
    }

    public function temApp(): bool
    {
        return filled($this->app_id) && filled($this->attributes['app_segredo'] ?? null);
    }

    /** Há contas ligadas? (vê só se a chave existe, sem a decifrar: pergunta-se em todos os cartões) */
    public function ligada(): bool
    {
        return filled($this->pagina_id) && filled($this->attributes['pagina_chave'] ?? null);
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
