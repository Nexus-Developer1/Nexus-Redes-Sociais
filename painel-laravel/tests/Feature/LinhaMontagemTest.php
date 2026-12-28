<?php

namespace Tests\Feature;

use App\Models\ImagemBiblioteca;
use App\Services\MontagemVideo;
use App\Services\RitmoMusica;
use App\Support\LinhaMontagem;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** Os cortes das montagens (28 dez, "mais dinâmica"): os tempos, as transições e a batida da música. */
class LinhaMontagemTest extends TestCase
{
    /** Três cenas de 2 s: as duas primeiras são fotos, a última é um vídeo com 5 s. */
    private function linha(array $resto = [], ?array $ritmo = null, array $ultima = []): array
    {
        $cena = fn (int $id) => ['id' => $id, 'inicio' => 0.0, 'duracao' => 2.0, 'texto' => '', 'enquadramento' => 'centro'];
        $foto = fn (int $id) => (new ImagemBiblioteca)->forceFill(['id' => $id, 'tipo' => 'foto']);
        $itens = new Collection([1 => $foto(1), 2 => $foto(2), 3 => (new ImagemBiblioteca)->forceFill(['id' => 3, 'tipo' => 'video', 'duracao' => 5.0])]);

        return LinhaMontagem::fazer($resto + ['cenas' => [$cena(1), $cena(2), $ultima + $cena(3)]] + MontagemVideo::vazia(), $itens, $ritmo, 2.0, 3.0);
    }

    public function test_sem_musica_ficam_os_tempos_do_editor(): void
    {
        $l = $this->linha(['abertura' => 'Olá', 'fecho' => true]);

        $this->assertSame([0, 60, 120, 180, 240], array_column($l['partes'], 'de'));
        $this->assertSame([330, null, 2.0, 0.0], [$l['total'], $l['batida'], $l['compasso'], $l['musica']]);
        $this->assertSame([null, 'flash', 'zoom', 'cima', 'faixas'], array_column($l['partes'], 'transicao'));
        // as duas partes de uma transição veem-se ao mesmo tempo, metade para cada lado do corte
        $this->assertSame([55, 65], [$l['partes'][2]['entra'] - 60, $l['partes'][1]['sai'] - 60]);
    }

    public function test_com_musica_os_cortes_caem_na_batida(): void
    {
        $l = $this->linha(['abertura' => 'Olá'], ['bpm' => 90.0, 'forte' => 10.0]);

        $this->assertSame(3, count(array_filter($l['partes'], fn ($p) => $p['tipo'] === 'cena')));
        foreach (array_slice($l['partes'], 1, 3) as $k => $p) {
            $this->assertEqualsWithDelta(60 + $k * 60, $p['de'], 0.5); // 3 batidas de 2/3 s = 2 s
        }
        $this->assertSame(8.0, $l['musica']); // a parte forte (10 s) cai na primeira cena (2 s)
        // se a parte forte for logo no início, avança-se um compasso inteiro
        $this->assertEqualsWithDelta(1.667, $this->linha(['abertura' => 'Olá'], ['bpm' => 90.0, 'forte' => 1.0])['musica'], 0.001);
    }

    public function test_um_video_nunca_passa_do_fim_e_ha_tempo_para_ler(): void
    {
        $fim = fn (array $l) => ($l['partes'][2]['ate'] - $l['partes'][2]['de']) / 30;

        $this->assertEqualsWithDelta(1.5, $fim($this->linha([], ['bpm' => 60.0, 'forte' => 0.0], ['inicio' => 3.5, 'duracao' => 1.5])), 0.51);
        $this->assertEqualsWithDelta(3.3, $fim($this->linha([], null, ['texto' => 'uma frase com dez palavras para se ler com calma'])), 0.3);
        // nem para ler se inventa vídeo que não existe
        $this->assertEqualsWithDelta(1.0, $fim($this->linha([], null, ['inicio' => 4.0, 'duracao' => 1.0, 'texto' => 'uma frase com dez palavras para se ler com calma'])), 0.04);
    }

    public function test_as_transicoes_encolhem_nas_cenas_muito_curtas(): void
    {
        $l = $this->linha([], null, ['duracao' => 0.5]);
        $p = $l['partes'][2];

        $this->assertSame(3, $p['de'] - $p['entra']);
    }

    public function test_a_frase_entra_aos_bocados(): void
    {
        $this->assertSame(['Um ano', 'cheio', 'de projetos'], LinhaMontagem::blocos('Um ano cheio de projetos', 3));
        $this->assertSame(['Um ano cheio de projetos'], LinhaMontagem::blocos('Um ano cheio de projetos', 1));
        $this->assertSame([[], []], [LinhaMontagem::blocos(' ', 1), LinhaMontagem::blocos('', 3)]);
    }

    public function test_cada_estilo_so_usa_efeitos_que_existem(): void
    {
        $this->assertArrayHasKey(MontagemVideo::vazia()['estilo'], LinhaMontagem::ESTILOS);
        $campos = array_keys(LinhaMontagem::ESTILOS['dinamico']);
        foreach (LinhaMontagem::ESTILOS as $estilo) {
            $this->assertSame($campos, array_keys($estilo));
            $this->assertContains($estilo['frases'], ['bocados', 'suave', 'corte']);
            $this->assertContains($estilo['abertura'], ['rajada', 'mosaico', 'cartao']);
            foreach ([$estilo['primeira'], ...$estilo['transicoes']] as $t) {
                $this->assertArrayHasKey($t, LinhaMontagem::TRANSICOES);
            }
            foreach ($estilo['movimentos'] as $m) {
                $this->assertArrayHasKey($m, LinhaMontagem::MOVIMENTOS);
            }
        }
    }

    public function test_baralhar_muda_a_ordem_dos_efeitos_mas_nao_os_tempos(): void
    {
        $l = array_map(fn (int $v) => $this->linha(['variacao' => $v]), [0, 1, 2]);

        $this->assertSame(['esquerda', 'zoom', 'cima'], array_slice(array_column($l[0]['partes'], 'transicao'), -3));
        $this->assertNotSame(array_column($l[0]['partes'], 'transicao'), array_column($l[1]['partes'], 'transicao'));
        $this->assertNotSame(array_column($l[0]['partes'], 'movimento'), array_column($l[2]['partes'], 'movimento'));
        $this->assertSame(array_column($l[0]['partes'], 'de'), array_column($l[1]['partes'], 'de'));
        // em qualquer variação, a lista é toda usada antes de se repetir
        foreach (range(0, 20) as $v) {
            $this->assertCount(7, array_unique(array_map(fn (int $i) => LinhaMontagem::vez($i, 7, $v), range(0, 6))));
        }
    }

    public function test_no_estilo_album_tudo_aparece_em_molduras(): void
    {
        $cena = ['enquadramento' => 'centro'];
        $this->assertTrue(LinhaMontagem::inteiro(['estilo' => 'album'], $cena));
        $this->assertFalse(LinhaMontagem::inteiro(['estilo' => 'dinamico'], $cena));
        $this->assertTrue(LinhaMontagem::inteiro(['estilo' => 'dinamico'], ['enquadramento' => 'inteiro']));
    }

    public function test_descobre_a_batida_e_a_parte_forte_de_uma_musica(): void
    {
        // 20 s a 120 bpm, com o primeiro tempo de cada compasso mais marcado: os primeiros 8 s baixinho, depois forte
        $som = '';
        for ($i = 0; $i < 20 * 8000; $i++) {
            $t = $i / 8000;
            $f = fmod($t, 0.5);
            $som .= pack('s', (int) (($t < 8 ? 0.15 : 1) * (fmod($t, 2) < 0.5 ? 20000 : 12000) * exp(-14 * $f) * sin(2 * M_PI * 60 * $f)));
        }
        $r = RitmoMusica::medir($som);

        $this->assertEqualsWithDelta(120, $r['bpm'], 0.5);
        $this->assertEqualsWithDelta(8, $r['forte'], 0.1);
        $this->assertSame(['bpm' => null, 'forte' => 0.0], RitmoMusica::medir(str_repeat("\0", 20 * 16000)));
        $this->assertSame(['bpm' => null, 'forte' => 0.0], RitmoMusica::medir(''));
    }
}
