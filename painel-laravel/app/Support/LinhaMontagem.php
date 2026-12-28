<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * A linha do tempo de uma montagem (28 dez): quando começa e acaba cada parte, com os cortes na batida da música.
 * O que se vê em cada instante é desenhado pelo motor (public/modelos/montagem-motor.js), igual no ensaio do editor e no
 * vídeo final. A função "linha" do motor faz estas mesmas contas: mudar aqui é mudar lá.
 */
final class LinhaMontagem
{
    /** Quadros por segundo: todos os tempos da linha são em quadros. */
    public const FPS = 30;

    /**
     * Os estilos, com as mesmas chaves do motor. foto: segundos de cada foto nova; quadro: se o enquadramento escolhido
     * em cada cena conta (nos outros, é o estilo que recorta as imagens para as janelas dele).
     */
    public const ESTILOS = [
        'batida' => ['nome' => 'Batida', 'descricao' => 'Aos saltos com a música.', 'foto' => 1.2, 'quadro' => true],
        'dividido' => ['nome' => 'Ecrã dividido', 'descricao' => 'Várias imagens ao mesmo tempo.', 'foto' => 2.2, 'quadro' => false],
        'parede' => ['nome' => 'Parede de fotos', 'descricao' => 'A câmara voa de foto em foto.', 'foto' => 1.8, 'quadro' => false],
        'tres' => ['nome' => 'Néon 3D', 'descricao' => 'Painéis a rodar no espaço.', 'foto' => 1.8, 'quadro' => false],
        'glitch' => ['nome' => 'Glitch', 'descricao' => 'Cassete estragada e computador antigo.', 'foto' => 1.6, 'quadro' => true],
        'letras' => ['nome' => 'Letras gigantes', 'descricao' => 'A imagem dentro das palavras.', 'foto' => 2.0, 'quadro' => true],
        'pelicula' => ['nome' => 'Rolo de filme', 'descricao' => 'Película antiga a correr.', 'foto' => 2.0, 'quadro' => false],
        'album' => ['nome' => 'Fotos na mesa', 'descricao' => 'Fotos impressas a cair.', 'foto' => 1.6, 'quadro' => false],
        'revista' => ['nome' => 'Revista', 'descricao' => 'Páginas claras e elegantes.', 'foto' => 2.2, 'quadro' => false],
        'telemovel' => ['nome' => 'No telemóvel', 'descricao' => 'Com gostos e mensagens.', 'foto' => 2.0, 'quadro' => false],
        'cinema' => ['nome' => 'Cinema', 'descricao' => 'Lento, com barras pretas.', 'foto' => 3.0, 'quadro' => true],
    ];

    /** Uma cena com frase dura pelo menos o tempo de a ler: isto mais isto por palavra. */
    public const LER = [0.8, 0.25];

    /**
     * @param  array  $m  a montagem (MontagemVideo::vazia)
     * @param  Collection  $itens  os vídeos e fotos das cenas, pelo id
     * @param  array{bpm: ?float, forte: float}|null  $ritmo  a batida da música, quando se corta ao ritmo
     * @return array{partes: list<array>, total: int, batida: ?float, compasso: float, musica: float}
     *                                                                                                batida: segundos entre batidas; compasso: o segundo do vídeo em que começam; musica: de onde se toca a música
     */
    public static function fazer(array $m, Collection $itens, ?array $ritmo, float $abertura, float $fecho): array
    {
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
            if ($palavras = count(preg_split('/\s+/u', trim($c['texto']), -1, PREG_SPLIT_NO_EMPTY))) {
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
            $partes[] = ['tipo' => 'cena', 'cena' => $i, 'de' => $de, 'ate' => (int) round($t * self::FPS)];
        }
        if ($m['fecho']) {
            $de = (int) round($t * self::FPS);
            $t += $fecho;
            $partes[] = ['tipo' => 'fecho', 'de' => $de, 'ate' => (int) round($t * self::FPS)];
        }

        // A música começa de forma a que a parte forte caia na primeira cena, logo a seguir ao título.
        $musica = (float) ($ritmo['forte'] ?? 0) - $compasso;
        while ($musica < 0) {
            $musica = $batida ? $musica + 4 * $batida : 0.0;
        }

        return ['partes' => $partes, 'total' => $partes ? end($partes)['ate'] : 0, 'batida' => $batida, 'compasso' => $compasso, 'musica' => round($musica, 3)];
    }
}
