<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Diz se dois títulos de notícias falam do mesmo tema, pelas palavras importantes que têm em comum (sem IA: não gasta
 * o limite da Groq). Serve para não trazer outra vez notícias parecidas com as marcadas "Não tenho interesse"
 * (15 dez): a mesma história noutro site, ou a continuação dela.
 *
 * Regra: pelo menos MIN_COMUNS palavras importantes em comum e que sejam pelo menos 60% das do título mais curto (com 50% juntava temas só parecidos, como duas fugas de dados de empresas diferentes).
 * Palavras vazias (o, the, de, new, says…) e números curtos não contam.
 */
class TemaParecido
{
    public const MIN_COMUNS = 3;

    public const PROPORCAO = 0.6;

    /** Palavras que aparecem em quase todos os títulos e não dizem o tema (inglês e português). */
    private const VAZIAS = [
        'the', 'and', 'for', 'with', 'from', 'that', 'this', 'what', 'your', 'you', 'are', 'was', 'were', 'has', 'have', 'had',
        'its', 'his', 'her', 'their', 'our', 'about', 'into', 'over', 'after', 'before', 'than', 'then', 'now', 'just', 'more',
        'most', 'how', 'why', 'who', 'when', 'where', 'can', 'could', 'will', 'would', 'should', 'may', 'might', 'not', 'all',
        'new', 'says', 'said', 'say', 'gets', 'get', 'got', 'make', 'makes', 'here', 'there', 'out', 'off', 'year', 'years',
        'week', 'today', 'first', 'one', 'two', 'way', 'ways', 'via', 'amid', 'also', 'still', 'some', 'any', 'other', 'others',
        'para', 'com', 'que', 'dos', 'das', 'nos', 'nas', 'uma', 'uns', 'umas', 'por', 'pelo', 'pela', 'pelos', 'pelas', 'mais',
        'como', 'sobre', 'entre', 'sem', 'seu', 'sua', 'seus', 'suas', 'este', 'esta', 'isto', 'esse', 'essa', 'novo', 'nova',
        'novos', 'novas', 'diz', 'ano', 'anos', 'agora', 'ainda', 'tambem', 'ate', 'apos', 'quando', 'onde', 'porque',
    ];

    /** As palavras importantes de um título: minúsculas, sem acentos, sem as vazias, sem o "s" do plural. */
    public static function palavras(string $titulo): array
    {
        $texto = Str::lower(Str::ascii($titulo));
        $partes = preg_split('/[^a-z0-9]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $palavras = [];
        foreach ($partes as $p) {
            if (strlen($p) < 3 || in_array($p, self::VAZIAS, true) || (ctype_digit($p) && strlen($p) < 4)) {
                continue;
            }
            if (strlen($p) > 4 && str_ends_with($p, 's') && ! str_ends_with($p, 'ss')) {
                $p = substr($p, 0, -1); // agents = agent, chips = chip
            }
            $palavras[$p] = true;
        }

        return array_keys($palavras);
    }

    /** Os dois conjuntos de palavras (de palavras()) são do mesmo tema? */
    public static function mesmoTema(array $a, array $b): bool
    {
        if (! $a || ! $b) {
            return false;
        }
        $comuns = count(array_intersect($a, $b));
        $menor = min(count($a), count($b));
        // título curto (4 palavras ou menos): têm de estar todas (senão "Alerta de Vulnerabilidade - Microsoft IIS" e
        // "... - Microsoft Windows BitLocker" eram o mesmo tema)
        if ($menor <= 4) {
            return $comuns >= self::MIN_COMUNS && $comuns === $menor;
        }

        return $comuns >= self::MIN_COMUNS && $comuns / $menor >= self::PROPORCAO;
    }

    /** O título é do mesmo tema de algum destes (listas de palavras já feitas)? */
    public static function pareceAlgum(string $titulo, array $listas): bool
    {
        $minhas = self::palavras($titulo);
        foreach ($listas as $outras) {
            if (self::mesmoTema($minhas, $outras)) {
                return true;
            }
        }

        return false;
    }
}
