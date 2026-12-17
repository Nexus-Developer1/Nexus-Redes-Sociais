<?php

namespace App\Support;

/**
 * As notícias só entram em português ou inglês (17 dez, a pedido: o blog da VMware trazia notícias em japonês e o da DataCore
 * em francês e italiano). Sem IA: outra escrita (japonês, chinês, cirílico…) fica logo de fora; entre as línguas com o
 * alfabeto latino, contam-se as palavras pequenas mais comuns de cada uma.
 */
final class Idioma
{
    /** Letras de outras escritas: bastam 3 para a notícia não entrar. */
    private const OUTRAS_ESCRITAS = '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Cyrillic}\p{Arabic}\p{Hebrew}\p{Thai}\p{Greek}\p{Devanagari}]/u';

    /** Palavras pequenas muito comuns de cada língua (só as que não existem nas outras com o mesmo uso). */
    private const PALAVRAS = [
        'en' => ['the', 'and', 'of', 'to', 'in', 'for', 'with', 'is', 'on', 'how', 'your', 'new', 'you', 'are', 'from', 'at', 'it', 'this', 'that', 'can', 'will', 'what', 'why'],
        'pt' => ['o', 'os', 'do', 'da', 'em', 'para', 'com', 'que', 'não', 'uma', 'um', 'dos', 'das', 'no', 'na', 'ao', 'pelo', 'pela', 'mais', 'como', 'são'],
        'es' => ['el', 'los', 'las', 'del', 'y', 'con', 'por', 'una', 'es', 'su', 'más', 'cómo', 'qué', 'sus', 'al'],
        'fr' => ['le', 'les', 'des', 'et', 'du', 'une', 'pour', 'est', 'avec', 'sur', 'dans', 'au', 'aux', 'vous', 'votre', 'ce', 'qui'],
        'de' => ['der', 'die', 'das', 'und', 'mit', 'für', 'ist', 'ein', 'eine', 'von', 'zu', 'auf', 'im', 'den', 'dem', 'nicht', 'sie', 'wie'],
        'it' => ['il', 'gli', 'della', 'per', 'che', 'di', 'del', 'sono', 'nel', 'nella', 'alla', 'delle', 'dei', 'come', 'più', 'lo'],
    ];

    /** True se o texto parece português ou inglês (ou se não há palavras que cheguem para saber). */
    public static function portuguesOuIngles(string $texto): bool
    {
        if (preg_match_all(self::OUTRAS_ESCRITAS, $texto) >= 3) {
            return false;
        }
        $palavras = preg_split('/[^\p{L}]+/u', mb_strtolower($texto), -1, PREG_SPLIT_NO_EMPTY);
        $conta = [];
        foreach (self::PALAVRAS as $lingua => $lista) {
            $conta[$lingua] = count(array_intersect($palavras, $lista));
        }
        $nossas = $conta['en'] + $conta['pt'];
        unset($conta['en'], $conta['pt']);
        $outra = max($conta);

        // outra língua só com sinais claros: pelo menos 3 palavras dela e mais do dobro das de português e inglês
        return ! ($outra >= 3 && $outra > 2 * $nossas);
    }
}
