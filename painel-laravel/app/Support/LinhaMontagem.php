<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * A linha do tempo de uma montagem (28 dez): quando começa cada parte, que movimento tem e como se passa para a seguinte.
 * O ensaio do editor (public/js/montagem-ensaio.js) faz as mesmas contas com estas tabelas: mudar aqui é mudar nos dois.
 *
 * Tudo em quadros (30 por segundo). Uma parte vê-se de "de" a "ate"; "entra" e "sai" incluem metade da transição com a
 * parte anterior e com a seguinte, em que se veem as duas.
 */
final class LinhaMontagem
{
    public const FPS = 30;

    /**
     * foto: segundos de cada foto nova; pulso: quanto a imagem "bate" com a música; entrada: o empurrão ao aparecer;
     * frases: como entram (bocados = de lado, suave = a aparecer, corte = de repente) e em quantos blocos;
     * abertura: o que está por trás do título (rajada, mosaico ou cartao); cor: contraste e saturação;
     * borda: a moldura dos vídeos (lados, baixo, cor); moldura: tudo em molduras; cores: as cores a fugir em cada corte.
     * O aspeto das letras e das molduras está em public/modelos/montagem.css, na classe "e-" + a chave.
     */
    public const ESTILOS = [
        'dinamico' => ['nome' => 'Dinâmico', 'descricao' => 'Transições variadas e movimento.', 'foto' => 2.0, 'pulso' => 0.05, 'entrada' => 0.16,
            'primeira' => 'flash', 'transicoes' => ['esquerda', 'zoom', 'cima', 'faixas', 'direita', 'circulo', 'baixo'],
            'movimentos' => ['aproxima', 'esquerda', 'afasta', 'cima', 'direita', 'baixo'],
            'frases' => 'bocados', 'blocos' => 3, 'abertura' => 'rajada', 'cor' => [1.06, 1.18], 'borda' => [6, 6, 'white'], 'moldura' => false, 'cores' => false],
        'energico' => ['nome' => 'Enérgico', 'descricao' => 'Muito rápido, a bater com a música.', 'foto' => 1.2, 'pulso' => 0.09, 'entrada' => 0.28,
            'primeira' => 'flash', 'transicoes' => ['zoom', 'esquerda', 'faixas', 'cima', 'flash', 'direita', 'zoom', 'baixo'],
            'movimentos' => ['aproxima', 'direita', 'afasta', 'esquerda', 'cima', 'baixo'],
            'frases' => 'bocados', 'blocos' => 3, 'abertura' => 'rajada', 'cor' => [1.06, 1.18], 'borda' => [6, 6, 'white'], 'moldura' => false, 'cores' => true],
        'secos' => ['nome' => 'Cortes secos', 'descricao' => 'Sem transições, letras grandes ao centro.', 'foto' => 0.8, 'pulso' => 0.12, 'entrada' => 0.08,
            'primeira' => 'corte', 'transicoes' => ['corte', 'corte', 'corte', 'flash', 'corte'],
            'movimentos' => ['aproxima', 'afasta', 'mergulha'],
            'frases' => 'corte', 'blocos' => 3, 'abertura' => 'rajada', 'cor' => [1.1, 1.1], 'borda' => [0, 0, 'white'], 'moldura' => false, 'cores' => false],
        'neon' => ['nome' => 'Néon', 'descricao' => 'Tecnológico, com luz verde e linhas de ecrã.', 'foto' => 1.8, 'pulso' => 0.07, 'entrada' => 0.12,
            'primeira' => 'desfoca', 'transicoes' => ['desfoca', 'esquerda', 'abre', 'corte', 'zoom', 'direita', 'abre_alto'],
            'movimentos' => ['mergulha', 'esquerda', 'subida', 'afasta', 'direita'],
            'frases' => 'corte', 'blocos' => 3, 'abertura' => 'rajada', 'cor' => [1.14, 0.8], 'borda' => [6, 6, '0x3dff7a'], 'moldura' => false, 'cores' => true],
        'contraste' => ['nome' => 'Preto e verde', 'descricao' => 'Imagens a preto e branco, letras fortes.', 'foto' => 2.0, 'pulso' => 0.04, 'entrada' => 0.0,
            'primeira' => 'abre_alto', 'transicoes' => ['limpa_esquerda', 'limpa_cima', 'abre', 'limpa_direita', 'corte', 'abre_alto'],
            'movimentos' => ['subida', 'aproxima', 'esquerda', 'descida', 'afasta', 'direita'],
            'frases' => 'bocados', 'blocos' => 3, 'abertura' => 'mosaico', 'cor' => [1.16, 0.0], 'borda' => [0, 0, 'white'], 'moldura' => false, 'cores' => false],
        'album' => ['nome' => 'Álbum', 'descricao' => 'Tudo em fotografias impressas. Bom para a equipa.', 'foto' => 2.4, 'pulso' => 0.02, 'entrada' => 0.1,
            'primeira' => 'cima', 'transicoes' => ['esquerda', 'cima', 'direita', 'baixo'],
            'movimentos' => ['aproxima', 'afasta'],
            'frases' => 'bocados', 'blocos' => 2, 'abertura' => 'mosaico', 'cor' => [1.02, 1.08], 'borda' => [24, 90, 'white'], 'moldura' => true, 'cores' => false],
        'elegante' => ['nome' => 'Elegante', 'descricao' => 'Limpo e discreto. Bom para o LinkedIn.', 'foto' => 2.6, 'pulso' => 0.0, 'entrada' => 0.0,
            'primeira' => 'limpa_cima', 'transicoes' => ['limpa_direita', 'desfoca', 'limpa_esquerda', 'abre', 'limpa_cima'],
            'movimentos' => ['aproxima', 'direita', 'afasta', 'esquerda'],
            'frases' => 'suave', 'blocos' => 2, 'abertura' => 'mosaico', 'cor' => [1.02, 1.05], 'borda' => [6, 6, 'white'], 'moldura' => false, 'cores' => false],
        'cinema' => ['nome' => 'Cinema', 'descricao' => 'Barras pretas, cores de filme, passagens pelo preto.', 'foto' => 3.0, 'pulso' => 0.0, 'entrada' => 0.0,
            'primeira' => 'preto', 'transicoes' => ['preto', 'fundir', 'desfoca', 'preto', 'fundir'],
            'movimentos' => ['mergulha', 'esquerda', 'afasta', 'subida', 'direita'],
            'frases' => 'suave', 'blocos' => 1, 'abertura' => 'cartao', 'cor' => [1.1, 0.72], 'borda' => [0, 0, 'white'], 'moldura' => false, 'cores' => false],
        'calmo' => ['nome' => 'Calmo', 'descricao' => 'Passagens suaves e zoom lento.', 'foto' => 3.0, 'pulso' => 0.0, 'entrada' => 0.0,
            'primeira' => 'fundir', 'transicoes' => ['fundir'], 'movimentos' => ['aproxima', 'afasta'],
            'frases' => 'suave', 'blocos' => 1, 'abertura' => 'cartao', 'cor' => [1.0, 1.0], 'borda' => [6, 6, 'white'], 'moldura' => false, 'cores' => false],
    ];

    /** Quantos quadros dura cada transição (par). As faixas tapam o ecrã durante o corte. */
    public const TRANSICOES = ['esquerda' => 8, 'direita' => 8, 'cima' => 8, 'baixo' => 8, 'zoom' => 10, 'circulo' => 10, 'flash' => 8, 'fundir' => 14, 'faixas' => 2,
        'corte' => 2, 'preto' => 16, 'desfoca' => 12, 'abre' => 12, 'abre_alto' => 12, 'limpa_esquerda' => 10, 'limpa_direita' => 10, 'limpa_cima' => 10];

    /** Uma cena com frase fica pelo menos o tempo de a ler: estes segundos, mais estes por palavra. */
    public const LER = [0.8, 0.25];

    /** De que lado entra cada bocado de frase, em píxeis: o jeito muda de cena para cena; o último é o da abertura e do fecho. */
    public const ENTRADAS = [
        [[1100, 0], [1100, 0], [1100, 0]],
        [[0, 900], [0, 900], [0, 900]],
        [[-1000, 0], [1100, 0], [0, 900]],
    ];

    /** Zoom no início e no fim, e que parte da imagem se vê (0 = um lado, 1 = o outro; o meio é 0.5). */
    public const MOVIMENTOS = [
        'aproxima' => ['zoom' => [1.03, 1.17], 'x' => [0.5, 0.5], 'y' => [0.5, 0.5]],
        'afasta' => ['zoom' => [1.18, 1.04], 'x' => [0.5, 0.5], 'y' => [0.5, 0.5]],
        'esquerda' => ['zoom' => [1.16, 1.16], 'x' => [0.95, 0.05], 'y' => [0.5, 0.5]],
        'direita' => ['zoom' => [1.16, 1.16], 'x' => [0.05, 0.95], 'y' => [0.5, 0.5]],
        'cima' => ['zoom' => [1.16, 1.16], 'x' => [0.5, 0.5], 'y' => [0.95, 0.05]],
        'baixo' => ['zoom' => [1.16, 1.16], 'x' => [0.5, 0.5], 'y' => [0.05, 0.95]],
        'mergulha' => ['zoom' => [1.02, 1.32], 'x' => [0.5, 0.5], 'y' => [0.5, 0.42]],
        'subida' => ['zoom' => [1.2, 1.2], 'x' => [0.05, 0.95], 'y' => [0.95, 0.05]],
        'descida' => ['zoom' => [1.2, 1.2], 'x' => [0.95, 0.05], 'y' => [0.05, 0.95]],
    ];

    /**
     * @param  array  $m  montagem já limpa (MontagemVideo::limpar)
     * @param  Collection  $itens  os vídeos e fotos das cenas, por id
     * @param  ?array{bpm: ?float, forte: float}  $ritmo  o da música escolhida, se os cortes forem ao ritmo
     * @return array{partes: list<array<string, mixed>>, total: int, batida: ?float, compasso: float, musica: float}
     *                                                                                                               batida: segundos entre batidas; compasso: o segundo do vídeo em que começam; musica: de onde se toca a música
     */
    public static function fazer(array $m, Collection $itens, ?array $ritmo, float $abertura, float $fecho): array
    {
        $estilo = self::ESTILOS[$m['estilo'] ?? ''] ?? self::ESTILOS['dinamico'];
        $variacao = (int) ($m['variacao'] ?? 0);
        $um = fn (array $lista, int $i): string => $lista[self::vez($i, count($lista), $variacao)];
        $batida = ! empty($ritmo['bpm']) ? 60 / $ritmo['bpm'] : null;

        $partes = [];
        $t = 0.0;
        if ($m['abertura'] !== '') {
            $partes[] = ['tipo' => 'abertura', 'de' => 0, 'ate' => (int) round($abertura * self::FPS)];
            $t = $abertura;
        }
        $compasso = $t;
        foreach ($m['cenas'] as $i => $c) {
            $dura = (float) $c['duracao'];
            $item = $itens->get($c['id']);
            if ($palavras = count(self::blocos($c['texto'], 99))) {
                $dura = max($dura, self::LER[0] + self::LER[1] * $palavras);
            }
            if ($item?->eVideo()) {
                $dura = min($dura, max((float) $c['duracao'], (float) $item->duracao - $c['inicio']));
            }
            if ($batida) {
                $n = max(1, (int) round($dura / $batida));
                if ($item?->eVideo()) {
                    while ($n > 1 && (float) $item->duracao < $c['inicio'] + $n * $batida) {
                        $n--;
                    }
                }
                $dura = $n * $batida;
            }
            $de = (int) round($t * self::FPS);
            $t += $dura;
            $partes[] = ['tipo' => 'cena', 'cena' => $i, 'de' => $de, 'ate' => (int) round($t * self::FPS),
                'movimento' => $um($estilo['movimentos'], $i)];
        }
        if ($m['fecho']) {
            $de = (int) round($t * self::FPS);
            $t += $fecho;
            $partes[] = ['tipo' => 'fecho', 'de' => $de, 'ate' => (int) round($t * self::FPS)];
        }

        foreach ($partes as $k => &$p) {
            [$p['entra'], $p['sai'], $p['transicao']] = [$p['de'], $p['ate'], null];
            if ($k === 0) {
                continue;
            }
            $antes = &$partes[$k - 1];
            $p['transicao'] = $antes['tipo'] === 'abertura' ? $estilo['primeira'] : $um($estilo['transicoes'], $k - 1);
            // Numa cena muito curta a transição encolhe, para se ver alguma coisa entre duas.
            $meia = min(intdiv(self::TRANSICOES[$p['transicao']], 2), max(1, intdiv(min($p['ate'] - $p['de'], $antes['ate'] - $antes['de']), 4)));
            $p['entra'] -= $meia;
            $antes['sai'] += $meia;
            unset($antes);
        }
        unset($p);

        // A música começa de forma a que a parte forte caia na primeira cena, logo a seguir ao título.
        $musica = (float) ($ritmo['forte'] ?? 0) - $compasso;
        while ($musica < 0) {
            $musica = $batida ? $musica + 4 * $batida : 0.0;
        }

        return ['partes' => $partes, 'total' => $partes ? end($partes)['ate'] : 0, 'batida' => $batida, 'compasso' => $compasso, 'musica' => round($musica, 3)];
    }

    /**
     * O efeito número $i de uma lista de $n. A variação ("Baralhar efeitos") começa noutro sítio da lista e, nas ímpares,
     * anda ao contrário: o mesmo estilo dá vídeos diferentes, e o ensaio e o vídeo final fazem a mesma escolha.
     */
    public static function vez(int $i, int $n, int $variacao): int
    {
        $k = ($i + intdiv($variacao, 2)) % $n;

        return $variacao % 2 ? $n - 1 - $k : $k;
    }

    /** Se a cena aparece numa moldura: porque se escolheu, ou porque o estilo põe tudo em molduras. */
    public static function inteiro(array $m, array $cena): bool
    {
        return self::ESTILOS[$m['estilo']]['moldura'] || $cena['enquadramento'] === 'inteiro';
    }

    /**
     * A frase aos bocados, que entram um a seguir ao outro ("blocos" de cada estilo).
     *
     * @return list<string>
     */
    public static function blocos(string $texto, int $maximo): array
    {
        $palavras = preg_split('/\s+/u', trim($texto), -1, PREG_SPLIT_NO_EMPTY);
        $n = count($palavras);
        $k = min($maximo, $n);
        $blocos = [];
        for ($j = 0; $j < $k; $j++) {
            $de = (int) round($j * $n / $k);
            $blocos[] = implode(' ', array_slice($palavras, $de, (int) round(($j + 1) * $n / $k) - $de));
        }

        return $blocos;
    }
}
