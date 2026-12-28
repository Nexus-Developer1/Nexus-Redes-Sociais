<?php

namespace App\Services;

use App\Models\Musica;
use App\Support\Ffmpeg;
use Illuminate\Support\Facades\Process;

/**
 * A batida de uma música (28 dez), para os cortes das montagens caírem no ritmo. Sem IA nem serviços de fora: o ffmpeg
 * dá o som em números e procura-se o andamento em que as subidas de volume mais se repetem.
 */
class RitmoMusica
{
    /** Medidas por segundo. */
    private const MEDIDAS = 100;

    private const HZ = 8000;

    /** Só se analisa o início: chega para qualquer Reel. */
    private const SEGUNDOS = 180;

    /**
     * @return array{bpm: ?float, forte: float} o andamento (null se a música não tiver uma batida clara) e o segundo em
     *                                          que começa a parte mais forte, já em cima de uma batida
     */
    public function analisar(Musica $musica): array
    {
        $r = Process::timeout(60)->run([Ffmpeg::caminho(), '-nostdin', '-hide_banner', '-loglevel', 'error', ...$musica->opcoesFfmpeg(),
            '-i', $musica->caminho(), '-map', '0:a:0', '-t', (string) self::SEGUNDOS, '-ac', '1', '-ar', (string) self::HZ, '-f', 's16le', 'pipe:1']);

        return $r->successful() ? self::medir($r->output()) : ['bpm' => null, 'forte' => 0.0];
    }

    /**
     * @param  string  $som  16 bits, mono, a 8000 Hz
     * @return array{bpm: ?float, forte: float}
     */
    public static function medir(string $som): array
    {
        $passo = intdiv(self::HZ, self::MEDIDAS);
        $total = intdiv(strlen($som), 2 * $passo);
        $nada = ['bpm' => null, 'forte' => 0.0];
        if ($total < 10 * self::MEDIDAS) {
            return $nada;
        }

        // Volume de cada centésimo de segundo: tudo, e só os graves (bombo e baixo), que são os que marcam a batida.
        $volume = $graves = $subidas = [];
        $grave = $antesTudo = $antesGrave = 0.0;
        for ($i = 0; $i < $total; $i++) {
            $tudo = $baixo = 0.0;
            foreach (unpack('s*', substr($som, $i * 2 * $passo, 2 * $passo)) as $v) {
                $grave += 0.11 * ($v - $grave);
                $tudo += $v * $v;
                $baixo += $grave * $grave;
            }
            $volume[] = $tudo / $passo;
            $graves[] = $baixo / $passo;
            $tudo = log(1 + $tudo / $passo / 1e4);
            $baixo = log(1 + $baixo / $passo / 1e4);
            $subidas[] = $i ? max(0.0, $tudo - $antesTudo) + 1.5 * max(0.0, $baixo - $antesGrave) : 0.0;
            [$antesTudo, $antesGrave] = [$tudo, $baixo];
        }
        $media = array_sum($subidas) / $total;
        if ($media <= 0) {
            return $nada;
        }

        // Quanto as subidas caem em cima de uma batida com este intervalo e que passa por este momento.
        $nota = function (float $intervalo, float $momento, int $de, int $ate) use ($subidas): float {
            $soma = $n = 0;
            for ($x = $momento - floor(($momento - $de) / $intervalo) * $intervalo; $x < $ate - 2; $x += $intervalo) {
                $j = (int) round($x);
                $soma += max($subidas[$j], $subidas[$j + 1], $j ? $subidas[$j - 1] : 0.0);
                $n++;
            }

            return $n ? $soma / $n : 0.0;
        };
        // Primeiro num bocado de 15 segundos do meio; depois afina-se com a música toda (um erro pequeno soma-se a cada batida).
        $largo = min($total, 15 * self::MEDIDAS);
        $meio = intdiv($total - $largo, 2);
        $melhor = [0.0, 0.0, 0.0];
        for ($intervalo = 37.5; $intervalo <= 75; $intervalo += 0.05) {
            $gosto = exp(-0.5 * (log(6000 / $intervalo / 118, 2) / 0.7) ** 2);
            for ($d = 0; $d < $intervalo; $d += 2) {
                $n = $nota($intervalo, $meio + $d, $meio, $meio + $largo) * $gosto;
                if ($n > $melhor[0]) {
                    $melhor = [$n, $intervalo, $meio + $d];
                }
            }
        }
        foreach ([[60 * self::MEDIDAS, 0.05, 0.01], [$total, 0.012, 0.002]] as [$largo, $margem, $fino]) {
            [, $base, $momento] = $melhor;
            $de = max(0, intdiv($total - $largo, 2));
            $melhor[0] = 0.0;
            for ($intervalo = $base - $margem; $intervalo <= $base + $margem; $intervalo += $fino) {
                for ($d = -4; $d <= 4; $d++) {
                    if (($n = $nota($intervalo, $momento + $d, $de, min($total, $de + $largo))) > $melhor[0]) {
                        $melhor = [$n, $intervalo, $momento + $d];
                    }
                }
            }
        }
        [$n, $intervalo, $momento] = $melhor;
        $comeco = fmod($momento, $intervalo);
        $temBatida = $n / $media > 2.2;
        if (! $temBatida) {
            [$intervalo, $comeco] = [50.0, 0.0]; // só para escolher a parte forte
        }

        return [
            'bpm' => $temBatida ? round(60 * self::MEDIDAS / $intervalo, 2) : null,
            'forte' => round(self::parteForte($volume, $graves, $intervalo, $comeco) / self::MEDIDAS, 3),
        ];
    }

    /**
     * Onde a música "arranca": o compasso com mais volume a seguir e a maior subida em relação ao que vinha antes.
     * Deixa pelo menos 35 segundos de música (ou metade, nas mais curtas).
     */
    private static function parteForte(array $volume, array $graves, float $intervalo, float $comeco): float
    {
        $total = count($volume);
        // o primeiro tempo do compasso (de 4) é o que tem as batidas mais marcadas
        $forca = [0.0, 0.0, 0.0, 0.0];
        for ($k = 0; ($j = (int) round($comeco + $k * $intervalo)) < $total - 2; $k++) {
            $forca[$k % 4] += array_sum(array_slice($graves, $j, 8));
        }
        $comeco += array_search(max($forca), $forca, true) * $intervalo;

        $compassos = [];
        for ($x = $comeco; $x + 4 * $intervalo < $total; $x += 4 * $intervalo) {
            $bocado = array_slice($volume, (int) round($x), (int) round(4 * $intervalo));
            $compassos[] = 10 * log10(1 + array_sum($bocado) / count($bocado));
        }
        $ultimo = max(0, max($total - 35 * self::MEDIDAS, $total / 2) - $comeco) / (4 * $intervalo);
        [$melhor, $escolhido] = [-INF, 0];
        foreach ($compassos as $k => $db) {
            if ($k > $ultimo) {
                break;
            }
            $depois = array_slice($compassos, $k, 4);
            $antes = array_slice($compassos, max(0, $k - 2), min(2, $k)) ?: [$db];
            $depois = array_sum($depois) / count($depois);
            $n = $depois + 0.6 * min(12, $depois - array_sum($antes) / count($antes));
            if ($n > $melhor + 0.3) { // em caso de empate, o mais cedo
                [$melhor, $escolhido] = [$n, $k];
            }
        }

        return $comeco + $escolhido * 4 * $intervalo;
    }
}
