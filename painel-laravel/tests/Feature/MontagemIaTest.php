<?php

namespace Tests\Feature;

use App\Models\ImagemBiblioteca;
use App\Models\Post;
use App\Models\User;
use App\Services\Ia\MontagemIa;
use App\Services\MontagemVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** "A IA monta" (28 dez): propõe ordem, cortes, frases e abertura para as cenas que a pessoa escolheu. */
class MontagemIaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private ImagemBiblioteca $video;

    private ImagemBiblioteca $foto;

    protected function setUp(): void
    {
        parent::setUp();
        Process::fake();
        Sleep::fake();
        config(['ia.chave' => 'chave-de-teste', 'ia.endereco' => 'https://ia.teste/v1', 'services.render.ffmpeg' => PHP_BINARY]);
        $this->user = User::factory()->create();
        $this->video = $this->item('video', 'Bastidor novo', 10);
        $this->foto = $this->item('foto', 'Jantar de Natal', null);
    }

    protected function tearDown(): void
    {
        ImagemBiblioteca::all()->each->delete();
        parent::tearDown();
    }

    private function item(string $tipo, string $descricao, ?float $duracao): ImagemBiblioteca
    {
        return ImagemBiblioteca::create(['tipo' => $tipo, 'descricao' => $descricao, 'duracao' => $duracao, 'user_id' => $this->user->id,
            'ficheiro' => 'ia-teste-'.uniqid().($tipo === 'video' ? '.mp4' : '.jpg')]);
    }

    /** @param  array<string, mixed>  $dados */
    private function montagem(array $dados = []): Post
    {
        return Post::create($dados + ['title' => 'Recap', 'networks' => Post::REDES_VIDEO, 'status' => Post::CREATING, 'enviar_parceiros' => false,
            'montagem' => MontagemVideo::vazia()]);
    }

    /** @return array<string, mixed> */
    private function noEditor(): array
    {
        return ['cenas' => [
            ['id' => $this->video->id, 'inicio' => 0, 'duracao' => 3, 'texto' => 'Frase antiga', 'enquadramento' => 'centro'],
            ['id' => $this->foto->id, 'inicio' => 0, 'duracao' => 3, 'texto' => '', 'enquadramento' => 'centro'],
        ], 'abertura' => 'Abertura antiga', 'fecho' => false, 'som' => true] + MontagemVideo::vazia();
    }

    /** @param  array<string, mixed>  $resto */
    private function pedir(Post $post, array $resto = []): TestResponse
    {
        return $this->actingAs($this->user)->postJson(route('posts.montagem.ia', $post),
            $resto + ['montagem' => $this->noEditor(), 'pedido' => 'Recap alegre', 'segundos' => 30, 'nome' => 'Recap']);
    }

    /** A 1.ª resposta é a montagem; as outras são do revisor, que devolve o que recebe (ou falha). */
    private function ia(mixed $montagem, bool $revisorFalha = false): void
    {
        Http::fake(['ia.teste/*' => function (Request $r) use ($montagem, $revisorFalha) {
            $entrada = $r['messages'][1]['content'];
            if (is_string($entrada)) {
                return $revisorFalha ? Http::response('erro', 500) : Http::response(['choices' => [['message' => ['content' => $entrada]]]]);
            }

            return Http::response(['choices' => [['message' => ['content' => is_string($montagem) ? $montagem : json_encode($montagem)]]]]);
        }]);
    }

    public function test_propoe_a_montagem_com_as_cenas_escolhidas_e_nao_grava_nada(): void
    {
        $this->ia(['abertura' => 'O nosso 2026.', 'cenas' => [
            ['n' => 2, 'inicio' => 0, 'fim' => 2.5, 'frase' => '"Uma equipa unida"', 'quadro' => 'inteiro'],
            ['n' => 1, 'inicio' => 8, 'fim' => 14, 'frase' => '', 'quadro' => 'esquerda'],
        ]]);
        $post = $this->montagem();

        $m = $this->pedir($post)->assertOk()->assertJson(['fora' => [], 'frases' => true])->json('montagem');

        $this->assertSame([$this->foto->id, $this->video->id], array_column($m['cenas'], 'id'));
        $this->assertSame(['Uma equipa unida', ''], array_column($m['cenas'], 'texto'));
        $this->assertSame(['inteiro', 'esquerda'], array_column($m['cenas'], 'enquadramento'));
        $this->assertEquals([0, 8], array_column($m['cenas'], 'inicio'));
        $this->assertEquals([2.5, 2], array_column($m['cenas'], 'duracao')); // o vídeo acaba aos 10 s
        $this->assertSame('O nosso 2026', $m['abertura']);
        $this->assertSame([false, true], [$m['fecho'], $m['som']]); // o que é da pessoa fica
        $this->assertSame([], $post->fresh()->montagem['cenas']);
        Http::assertSent(fn (Request $r) => is_array($r['messages'][1]['content'])
            && str_contains($r['messages'][1]['content'][0]['text'], 'Recap alegre')
            && str_starts_with($r['messages'][1]['content'][1]['image_url']['url'], 'data:image/jpeg;base64,'));
    }

    public function test_os_autocolantes_que_a_pessoa_escolheu_ficam_e_a_ia_nao_poe_outros(): void
    {
        $this->ia(['cenas' => [['n' => 2, 'inicio' => 0, 'fim' => 2, 'autocolante' => 'fogo'], ['n' => 1, 'inicio' => 0, 'fim' => 2]]]);
        $montagem = $this->noEditor();
        $montagem['cenas'][0] += ['autocolante' => 'robo', 'canto' => 'meio-direita'];

        $cenas = $this->pedir($this->montagem(), ['montagem' => $montagem])->assertOk()->json('montagem.cenas');

        $this->assertArrayNotHasKey('autocolante', $cenas[0]);
        $this->assertSame(['robo', 'meio-direita'], [$cenas[1]['autocolante'], $cenas[1]['canto']]);
    }

    public function test_ignora_cenas_inventadas_ou_repetidas_e_diz_o_que_ficou_de_fora(): void
    {
        $this->ia(['cenas' => [['n' => 9], 'x', ['n' => 1, 'inicio' => 1, 'fim' => 4], ['n' => 1, 'inicio' => 5, 'fim' => 7]]]);

        $r = $this->pedir($this->montagem())->assertOk()->assertJson(['fora' => ['Jantar de Natal']]);

        $this->assertCount(1, $r->json('montagem.cenas'));
        $this->assertEquals(1, $r->json('montagem.cenas.0.inicio'));
    }

    public function test_encurta_as_cenas_se_a_ia_passar_da_duracao_pedida(): void
    {
        $this->ia(['abertura' => '', 'cenas' => [['n' => 1, 'inicio' => 0, 'fim' => 10], ['n' => 2, 'inicio' => 0, 'fim' => 10]]]);

        $m = $this->pedir($this->montagem(), ['segundos' => 15])->assertOk()->json('montagem');

        $this->assertEquals([7.5, 7.5], array_column($m['cenas'], 'duracao'));
    }

    public function test_com_o_maximo_de_cenas_nao_passa_das_imagens_que_a_ia_aceita(): void
    {
        $this->ia(['cenas' => [['n' => 20, 'fim' => 2]]]);
        $cena = ['id' => $this->item('video', 'Vídeo comprido', 60)->id, 'inicio' => 0, 'duracao' => 3];

        $this->pedir($this->montagem(), ['montagem' => ['cenas' => array_fill(0, MontagemVideo::MAX_CENAS, $cena)] + MontagemVideo::vazia()])->assertOk();

        Http::assertSent(fn (Request $r) => is_array($r['messages'][1]['content'])
            && count($r['messages'][1]['content']) === 1 + MontagemIa::FOLHAS);
    }

    public function test_sem_revisor_ficam_as_frases_que_a_pessoa_tinha(): void
    {
        $this->ia(['abertura' => 'Nova', 'cenas' => [['n' => 2, 'fim' => 2, 'frase' => 'Por rever'], ['n' => 1, 'fim' => 3, 'frase' => 'Por rever']]], revisorFalha: true);

        $r = $this->pedir($this->montagem())->assertOk()->assertJson(['frases' => false]);

        $this->assertSame(['', 'Frase antiga'], array_column($r->json('montagem.cenas'), 'texto'));
        $this->assertSame('Abertura antiga', $r->json('montagem.abertura'));
    }

    public function test_uma_resposta_sem_cenas_da_um_erro_claro(): void
    {
        $this->ia('isto não é json');

        $this->pedir($this->montagem())->assertStatus(502)->assertJson(['message' => 'A IA não devolveu uma montagem válida. Tente outra vez.']);
    }

    public function test_so_para_montagens_que_ainda_se_podem_editar(): void
    {
        $this->ia(['cenas' => [['n' => 1]]]);

        $this->pedir($this->montagem(['montagem' => null]))->assertNotFound();
        $this->pedir($this->montagem(['status' => Post::APPROVED]))->assertStatus(409);
        $this->pedir($this->montagem(), ['montagem' => MontagemVideo::vazia()])->assertStatus(502);
        $this->pedir($this->montagem(), ['segundos' => 500])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_o_editor_so_mostra_o_botao_com_a_ia_configurada(): void
    {
        $post = $this->montagem();
        $this->actingAs($this->user)->get(route('posts.edit', $post))->assertOk()->assertSee('id="mt-ia"', false);

        config(['ia.chave' => '']);
        $this->get(route('posts.edit', $post))->assertOk()->assertDontSee('id="mt-ia"', false);
    }
}
