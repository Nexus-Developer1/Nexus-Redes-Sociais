<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Resumo das notícias de uma vertente (IA, parceiros tecnológicos ou cibersegurança) num período, escrito pela IA.
 * conteudo = ['titulo', 'introducao', 'destaques' => [['titulo', 'resumo', 'nivel', 'acao'?, 'noticias' => [ids]]],
 *             'para_a_nexus', 'ideias_posts' => [...]]
 * Os destaques vêm por ordem de prioridade (na cibersegurança, de perigo): `nivel` = critico, alto, medio ou baixo
 * (os resumos antigos não o têm). `acao` só na cibersegurança: o que as empresas devem fazer.
 */
class ResumoIa extends Model
{
    protected $table = 'resumos_ia';

    protected $fillable = ['vertente', 'inicio', 'fim', 'conteudo', 'n_noticias', 'modelo'];

    /** Os níveis, do mais urgente para o menos. "critico" só existe na cibersegurança. */
    public const NIVEIS = ['critico', 'alto', 'medio', 'baixo'];

    protected function casts(): array
    {
        return ['inicio' => 'datetime', 'fim' => 'datetime', 'conteudo' => 'array'];
    }

    public function scopeDaVertente($q, string $vertente)
    {
        return $q->where('vertente', $vertente);
    }

    /** Notícias citadas nos destaques, por id (para os links). */
    public function noticias(): \Illuminate\Support\Collection
    {
        $ids = collect($this->conteudo['destaques'] ?? [])->pluck('noticias')->flatten()->filter()->unique()->all();

        return NoticiaIa::whereIn('id', $ids)->get()->keyBy('id');
    }

    /** Etiqueta do nível de um destaque: "Perigo crítico", "Prioridade alta"… (null nos resumos antigos). */
    public static function etiquetaNivel(?string $nivel, string $vertente): ?string
    {
        if (! in_array($nivel, self::NIVEIS, true)) {
            return null;
        }
        if ($vertente === NoticiaIa::CIBER) {
            return 'Perigo '.['critico' => 'crítico', 'alto' => 'alto', 'medio' => 'médio', 'baixo' => 'baixo'][$nivel];
        }

        return 'Prioridade '.['critico' => 'alta', 'alto' => 'alta', 'medio' => 'média', 'baixo' => 'baixa'][$nivel];
    }
}
