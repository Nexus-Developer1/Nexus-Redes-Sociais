<?php

namespace Tests\Feature;

use App\Models\ImagemBiblioteca;
use App\Models\Post;
use App\Services\MontagemVideo;
use App\Services\RitmoMusica;
use App\Support\LinhaMontagem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/** Os cortes das montagens (28 dez, "mais dinâmica"): os tempos e a batida da música. */
class LinhaMontagemTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_os_estilos_sao_os_do_motor_e_tem_amostra(): void
    {
        // O motor desenha o ensaio e o vídeo: um estilo que ele não conheça não dava vídeo nenhum.
        $motor = file_get_contents(public_path('modelos/montagem-motor.js'));
        $estilos = substr($motor, strpos($motor, 'var ESTILOS = {'));
        preg_match_all('/^    (\w+): function \(g, x\)/m', $estilos, $m);

        $this->assertSame(array_keys(LinhaMontagem::ESTILOS), $m[1]);
        $this->assertArrayHasKey(MontagemVideo::vazia()['estilo'], LinhaMontagem::ESTILOS);
        foreach (array_keys(LinhaMontagem::ESTILOS) as $estilo) {
            $this->assertFileExists(public_path("img/estilos/{$estilo}.jpg"));
        }
    }

    public function test_as_montagens_antigas_ficam_com_o_estilo_mais_parecido(): void
    {
        $ids = [];
        foreach (['energico' => 'batida', 'neon' => 'tres', 'calmo' => 'cinema', 'album' => 'album'] as $antigo => $novo) {
            $post = Post::create(['title' => $antigo, 'networks' => ['Reels'], 'status' => Post::CREATING, 'montagem' => ['estilo' => $antigo, 'variacao' => 7] + MontagemVideo::vazia()]);
            $ids[$post->id] = $novo;
        }
        (require database_path('migrations/2026_12_28_000004_estilos_novos_das_montagens.php'))->up();

        foreach ($ids as $id => $novo) {
            $this->assertSame([$novo, 7], [Post::find($id)->montagem['estilo'], Post::find($id)->montagem['variacao']]);
        }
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
