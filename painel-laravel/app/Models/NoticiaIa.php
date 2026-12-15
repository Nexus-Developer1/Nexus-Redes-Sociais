<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma notícia recolhida de um feed (RSS/Atom), numa de três vertentes: Inteligência Artificial, parceiros tecnológicos
 * da NEXUS (e então `fonte` = a marca) ou cibersegurança. O texto vem de fora: só se mostra como texto.
 * `titulo_pt`: o título traduzido pela IA para português de Portugal (null enquanto não for feito).
 */
class NoticiaIa extends Model
{
    public const IA = 'ia';

    public const PARCEIROS = 'parceiros';

    public const CIBER = 'ciber';

    protected $table = 'noticias_ia';

    protected $fillable = ['fonte', 'titulo', 'link', 'descricao', 'publicada_em', 'vertente', 'titulo_pt'];

    protected function casts(): array
    {
        return ['publicada_em' => 'datetime', 'interesse' => 'boolean', 'interesse_em' => 'datetime'];
    }

    /** Quem carregou em "Tenho interesse" / "Não tenho interesse" (a marca é da equipa: a última escolha vale). */
    public function interessePor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'interesse_por');
    }

    /** A descrição sem o texto que alguns feeds acrescentam (também nas notícias guardadas antes desta limpeza). */
    protected function descricao(): Attribute
    {
        return Attribute::get(fn (?string $v) => self::limparDescricao($v));
    }

    /** Título para mostrar: o traduzido, se já houver. */
    public function tituloLegivel(): string
    {
        return $this->titulo_pt ?: $this->titulo;
    }

    /**
     * Tira o que alguns feeds põem no fim da descrição: "The post … appeared first on SecurityWeek.", "Continue reading…"
     * e o "[…]" de texto cortado (passa a "…").
     */
    public static function limparDescricao(?string $t): ?string
    {
        if ($t === null) {
            return null;
        }
        $t = preg_replace('/\s*The post\s.{1,400}?\sappeared first on\s.{1,120}$/su', '', $t);
        $t = preg_replace('/\s*Continue reading\b.{0,120}$/su', '', $t);
        $t = preg_replace('/\s*\[(…|\.\.\.)\]\s*$/u', '…', $t);
        $t = trim(preg_replace('/([.!?])…$/u', '$1', $t));

        return $t === '' ? null : $t;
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
