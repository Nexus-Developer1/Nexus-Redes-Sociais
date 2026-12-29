<?php

namespace Tests\Feature;

use App\Models\ImagemBiblioteca;
use App\Models\Post;
use App\Models\User;
use App\Services\MontagemVideo;
use App\Services\PostRenderer;
use App\Services\VideosBiblioteca;
use App\Support\Autocolantes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Posts em vídeo (28 dez): montagem com os vídeos e fotos da biblioteca, feita pelo servidor em segundo plano. */
class MontagemTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->user = User::factory()->create();
    }

    protected function tearDown(): void
    {
        ImagemBiblioteca::all()->each->delete();
        File::deleteDirectory(public_path('imagens-posts/design'));
        parent::tearDown();
    }

    private function item(array $dados = []): ImagemBiblioteca
    {
        return ImagemBiblioteca::create($dados + ['tipo' => 'video', 'descricao' => 'Bastidor', 'ficheiro' => 'video-'.uniqid().'.mp4',
            'user_id' => $this->user->id, 'duracao' => 8.47]);
    }

    private function montagem(array $cenas = [], array $resto = []): Post
    {
        return Post::create($resto + ['title' => 'Recap', 'networks' => Post::REDES_VIDEO, 'status' => Post::CREATING, 'enviar_parceiros' => false,
            'scheduled_at' => now()->addDay(), 'montagem' => ['cenas' => $cenas] + MontagemVideo::vazia()]);
    }

    private function pronta(string $estado = Post::PENDING, array $resto = []): Post
    {
        $post = $this->montagem([], $resto + ['status' => $estado, 'montagem_estado' => Post::MONTAGEM_PRONTA, 'caption' => 'Legenda']);
        File::ensureDirectoryExists(PostRenderer::pasta($post));
        File::put(PostRenderer::pasta($post).'/reel-1.mp4', 'video-falso');
        File::put(PostRenderer::pasta($post).'/post-1.png', 'png-falso');
        $post->update(['video_reel' => "imagens-posts/design/{$post->id}/reel-1.mp4", 'image_path' => "imagens-posts/design/{$post->id}/post-1.png"]);

        return $post;
    }

    private function guardar(Post $post, array $montagem, array $resto = []): TestResponse
    {
        return $this->actingAs($this->user)->post(route('posts.montagem', $post), $resto + ['title' => 'Recap', 'caption' => 'Legenda',
            'networks' => ['Reels', 'Facebook'], 'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'), 'montagem' => json_encode($montagem)]);
    }

    /** O gerador sem browser nem ffmpeg: escreve dois ficheiros. $aMeio corre enquanto o "vídeo" é feito. */
    private function semFfmpeg(?\Closure $aMeio = null): void
    {
        $this->app->bind(MontagemVideo::class, fn ($app) => new class($app->make(PostRenderer::class), $app->make(VideosBiblioteca::class), $aMeio) extends MontagemVideo
        {
            public function __construct(PostRenderer $r, VideosBiblioteca $v, private ?\Closure $aMeio)
            {
                parent::__construct($r, $v);
            }

            protected function gerar(Post $post): array
            {
                $base = "imagens-posts/design/{$post->id}";
                File::ensureDirectoryExists(public_path($base));
                File::put(public_path("{$base}/reel-novo.mp4"), 'novo');
                File::put(public_path("{$base}/post-novo.png"), 'novo');
                if ($this->aMeio) {
                    ($this->aMeio)($post);
                }

                return ['path' => "{$base}/post-novo.png", 'reel' => "{$base}/reel-novo.mp4"];
            }
        });
    }

    public function test_criar_um_video_nao_pede_o_tipo_de_post(): void
    {
        $this->actingAs($this->user)->post(route('posts.store'), ['title' => 'Recap 2026', 'formato' => 'video', 'data' => '2027-01-04'])
            ->assertSessionHasNoErrors()->assertRedirect(route('posts.edit', Post::sole()));

        $post = Post::sole();
        $this->assertTrue($post->eMontagem());
        $this->assertNull($post->design);
        $this->assertSame(Post::REDES_VIDEO, $post->networks);
        $this->assertFalse($post->enviar_parceiros);
        $this->assertSame('2027-01-04 10:00', $post->scheduled_at->format('Y-m-d H:i'));
        $this->get(route('posts.edit', $post))->assertOk()->assertSee('Adicionar vídeos ou fotos')->assertDontSee('Usar este modelo');
    }

    public function test_uma_imagem_continua_a_precisar_do_tipo_de_post(): void
    {
        $this->actingAs($this->user)->post(route('posts.store'), ['title' => 'Dica', 'formato' => 'imagem'])->assertSessionHasErrors('modelo');
        $this->assertSame(0, Post::count());
    }

    public function test_guardar_acerta_os_tempos_e_pede_o_video(): void
    {
        $video = $this->item();
        $foto = $this->item(['tipo' => 'foto', 'ficheiro' => 'foto.jpg', 'duracao' => null]);
        $logo = $this->item(['tipo' => 'logo', 'ficheiro' => 'logo.png', 'duracao' => null]);
        $porPreparar = $this->item(['estado' => ImagemBiblioteca::A_PREPARAR]);
        $post = $this->montagem();

        $this->guardar($post, ['abertura' => "  O nosso\n2026 ", 'fecho' => false, 'musica' => 999, 'cenas' => [
            ['id' => $video->id, 'inicio' => 6, 'duracao' => 30, 'texto' => 'Datacenter', 'enquadramento' => 'inteiro'],
            ['id' => $foto->id, 'inicio' => 5, 'duracao' => 60, 'enquadramento' => 'explodir'],
            ['id' => $logo->id], ['id' => $porPreparar->id], ['id' => 12345], 'lixo',
        ]])->assertSessionHasNoErrors();

        $post->refresh();
        $this->assertEquals(['abertura' => 'O nosso 2026', 'fecho' => false, 'musica' => null, 'som' => false, 'estilo' => 'batida', 'ritmo' => true, 'variacao' => 0, 'cenas' => [
            ['id' => $video->id, 'inicio' => 6, 'duracao' => 2.4, 'texto' => 'Datacenter', 'enquadramento' => 'inteiro'],
            ['id' => $foto->id, 'inicio' => 0, 'duracao' => 10, 'texto' => '', 'enquadramento' => 'centro'],
        ]], $post->montagem);
        $this->assertSame(Post::MONTAGEM_A_FAZER, $post->montagem_estado);
        $this->assertSame(14.9, MontagemVideo::segundos($post->montagem));
        $this->getJson(route('posts.montagem.estado', $post))->assertExactJson(['estado' => 'a_fazer']);
    }

    public function test_guarda_o_estilo_e_recusa_um_que_nao_existe(): void
    {
        $post = $this->montagem();
        $cenas = ['cenas' => [['id' => $this->item()->id, 'inicio' => 0, 'duracao' => 0.2]]];
        $this->guardar($post, ['estilo' => 'glitch', 'ritmo' => false] + $cenas);
        $m = $post->refresh()->montagem;
        $this->assertSame(['glitch', false], [$m['estilo'], $m['ritmo']]);
        $this->assertEquals(MontagemVideo::MIN_CENA, $m['cenas'][0]['duracao']);

        $this->guardar($post, ['estilo' => ['x'], 'variacao' => 1007] + $cenas);
        $this->assertSame(['batida', 7], [$post->refresh()->montagem['estilo'], $post->montagem['variacao']]);
        $this->get(route('posts.edit', $post))->assertOk()->assertSee('Cortar ao ritmo da música')->assertSee('name="mt-estilo" value="glitch"', false);
    }

    public function test_guarda_o_autocolante_de_cada_cena_e_recusa_um_que_nao_existe(): void
    {
        $post = $this->montagem();
        $cena = ['id' => $this->item()->id, 'inicio' => 0, 'duracao' => 1];
        $this->guardar($post, ['cenas' => [
            $cena + ['autocolante' => 'foguetao', 'canto' => 'meio-esquerda'],
            $cena + ['autocolante' => 'fogo', 'canto' => ['x']],
            $cena + ['autocolante' => '../../.env', 'canto' => 'meio-esquerda'],
            $cena,
        ]])->assertSessionHasNoErrors();

        $escolhidos = array_map(fn (array $c) => array_intersect_key($c, ['autocolante' => 1, 'canto' => 1]), $post->refresh()->montagem['cenas']);
        $this->assertSame([['autocolante' => 'foguetao', 'canto' => 'meio-esquerda'], ['autocolante' => 'fogo', 'canto' => 'cima-direita'], [], []], $escolhidos);
        $this->get(route('posts.edit', $post))->assertOk()->assertSee('data-autocolante="foguetao"', false);
    }

    public function test_cada_autocolante_tem_a_folha_com_os_quadros_todos(): void
    {
        foreach (Autocolantes::LISTA as $chave => $a) {
            $this->assertSame([2048, 256 * (int) ceil($a['quadros'] / 8)], array_slice(getimagesize(public_path("modelos/autocolantes/{$chave}.webp")), 0, 2), $chave);
        }
        $this->assertSame([768, 96 * count(Autocolantes::LISTA)], array_slice(getimagesize(public_path('modelos/autocolantes/amostras.webp')), 0, 2));
    }

    public function test_recusa_um_video_demasiado_comprido(): void
    {
        $foto = $this->item(['tipo' => 'foto', 'ficheiro' => 'foto.jpg', 'duracao' => null]);
        $post = $this->montagem();

        $this->guardar($post, ['cenas' => array_fill(0, 18, ['id' => $foto->id, 'duracao' => 10])])
            ->assertSessionHasErrors(['montagem' => 'O vídeo tem 03:03 e o máximo são 3 minutos. Encurte ou tire algumas cenas.']);
        $this->assertNull($post->refresh()->montagem_estado);

        $this->guardar($post, ['cenas' => array_fill(0, 17, ['id' => $foto->id, 'duracao' => 10])])->assertSessionHasNoErrors();
        $this->assertSame(Post::MONTAGEM_A_FAZER, $post->refresh()->montagem_estado);
    }

    public function test_mudar_so_a_legenda_nao_refaz_o_video(): void
    {
        $post = $this->montagem();
        $m = ['cenas' => [['id' => $this->item()->id, 'inicio' => 0, 'duracao' => 3]]];
        $this->guardar($post, $m);
        $post->refresh()->update(['montagem_estado' => Post::MONTAGEM_PRONTA]);

        $this->guardar($post, $m, ['caption' => 'Outra']);
        $this->assertSame('Outra', $post->refresh()->caption);
        $this->assertSame(Post::MONTAGEM_PRONTA, $post->montagem_estado);

        $this->guardar($post, ['abertura' => 'Olá'] + $m);
        $this->assertSame(Post::MONTAGEM_A_FAZER, $post->refresh()->montagem_estado);
    }

    public function test_o_comando_faz_o_video_e_apaga_o_anterior(): void
    {
        $this->semFfmpeg();
        $post = $this->pronta();
        $post->update(['montagem_estado' => Post::MONTAGEM_A_FAZER]);

        $this->artisan('post:montagens')->assertSuccessful();

        $post->refresh();
        $this->assertSame(Post::MONTAGEM_PRONTA, $post->montagem_estado);
        $this->assertSame("imagens-posts/design/{$post->id}/reel-novo.mp4", $post->video_reel);
        $this->assertSame(Post::PENDING, $post->status);
        $this->assertFileExists(public_path($post->video_reel));
        $this->assertFileDoesNotExist(PostRenderer::pasta($post).'/reel-1.mp4');
    }

    public function test_um_video_de_uma_versao_antiga_nao_e_guardado(): void
    {
        $this->semFfmpeg(fn (Post $p) => Post::whereKey($p->id)->update(['montagem_pedido' => 'mais-novo']));
        $post = $this->pronta();
        $post->forceFill(['montagem_estado' => Post::MONTAGEM_A_FAZER, 'montagem_pedido' => 'antigo'])->save();

        app(MontagemVideo::class)->fazer($post);

        $post->refresh();
        $this->assertSame(Post::MONTAGEM_A_FAZER, $post->montagem_estado);
        $this->assertSame("imagens-posts/design/{$post->id}/reel-1.mp4", $post->video_reel);
        $this->assertFileExists(public_path($post->video_reel));
        $this->assertFileDoesNotExist(PostRenderer::pasta($post).'/reel-novo.mp4');
    }

    public function test_se_falhar_diz_porque_e_nao_mostra_erros_internos(): void
    {
        // O vídeo da cena já não está na biblioteca
        $post = $this->montagem([['id' => 999, 'inicio' => 0, 'duracao' => 3, 'texto' => '', 'enquadramento' => 'centro']], ['montagem_estado' => Post::MONTAGEM_A_FAZER]);
        $this->artisan('post:montagens')->assertSuccessful();
        $this->assertSame(Post::MONTAGEM_FALHOU, $post->refresh()->montagem_estado);
        $this->assertStringContainsString('cena 1 já não está na biblioteca', $post->montagem_erro);

        $this->semFfmpeg(fn () => throw new \LogicException('C:/segredo/caminho'));
        $post->update(['montagem_estado' => Post::MONTAGEM_A_FAZER]);
        $this->artisan('post:montagens')->assertSuccessful();
        $this->assertSame('Não consegui fazer o vídeo.', $post->refresh()->montagem_erro);
    }

    public function test_so_se_envia_e_aprova_com_o_video_pronto(): void
    {
        $post = $this->pronta(Post::CREATING);
        $post->update(['montagem_estado' => Post::MONTAGEM_A_FAZER]);
        $this->actingAs($this->user)->post(route('posts.submit', $post))->assertSessionHas('erro');
        $this->assertSame(Post::CREATING, $post->refresh()->status);

        $post->update(['status' => Post::PENDING]);
        $this->post(route('posts.approve', $post))->assertSessionHas('erro');
        // pelo email também não (a decisão passa por aqui)
        $this->assertFalse($post->refresh()->decide('approved', Post::APPROVED, $this->user, null, [Post::PENDING]));
        $this->assertSame(Post::PENDING, $post->fresh()->status);

        $post->update(['montagem_estado' => Post::MONTAGEM_PRONTA]);
        $this->get(route('painel'))->assertOk()->assertSee('Ver o vídeo');
        $this->post(route('posts.approve', $post))->assertSessionHas('ok');
        $this->assertSame(Post::APPROVED, $post->refresh()->status);
    }

    public function test_a_ia_os_modelos_e_o_email_dos_parceiros_ficam_de_fora(): void
    {
        $post = $this->montagem();
        $this->actingAs($this->user);
        $this->post(route('posts.aiMake', $post))->assertStatus(409);
        $this->post(route('posts.swap', $post), ['comment' => 'Outro'])->assertStatus(409);
        $this->post(route('posts.template', $post), ['modelo' => 'dica'])->assertStatus(409);
        $this->post(route('posts.partners', $post), ['enviar' => 1])->assertStatus(409);
        $this->get(route('painel', ['ver' => 'ideias']))->assertOk()->assertSee('Continuar a editar')->assertDontSee(route('posts.swap', $post));

        $normal = Post::create(['title' => 'Dica', 'networks' => ['Instagram'], 'status' => Post::CREATING, 'design' => ['modelo' => 'dica']]);
        $this->guardar($normal, ['cenas' => []])->assertNotFound();
        $this->assertNull($normal->refresh()->montagem);
    }

    public function test_um_video_aprovado_ja_nao_se_muda(): void
    {
        $post = $this->pronta(Post::APPROVED);
        $this->guardar($post, ['abertura' => 'Outro', 'cenas' => []])->assertStatus(409);
        $this->get(route('posts.edit', $post))->assertOk()->assertSee('Este post já foi aprovado');
    }

    public function test_publica_o_video_no_instagram_e_no_facebook(): void
    {
        Sleep::fake();
        config(['services.meta' => ['graph_version' => 'v23.0', 'page_id' => 'PAGE', 'instagram_user_id' => 'IG', 'page_token' => 'TOKEN']]);
        Http::fake([
            '*/PAGE/videos' => Http::response(['id' => 'VIDEO1']),
            '*/IG/media_publish' => Http::response(['id' => 'REEL1']),
            '*/IG/media' => Http::response(['id' => 'CONT', 'uri' => 'https://rupload.facebook.com/x']),
            'rupload.facebook.com/*' => Http::response(['success' => true]),
            '*/CONT*' => Http::response(['status_code' => 'FINISHED']),
        ]);
        $post = $this->pronta(Post::APPROVED, ['scheduled_at' => now()->subMinute(), 'networks' => ['Reels', 'Facebook'],
            'montagem' => ['abertura' => 'O nosso 2026'] + MontagemVideo::vazia()]);

        $this->artisan('post:publicar')->assertSuccessful();

        $post->refresh();
        $this->assertSame([Post::PUBLISHED, 'VIDEO1', 'REEL1'], [$post->status, $post->facebook_post_id, $post->instagram_reel_id]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/IG/media') && $r['share_to_feed'] === 'true' && $r['thumb_offset'] === '2000');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/PAGE/videos') && str_contains($r->body(), 'video-falso') && str_contains($r->body(), 'Legenda'));
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/PAGE/photos'));
    }

    public function test_a_lista_da_biblioteca_traz_videos_e_fotos(): void
    {
        $this->item();
        $this->item(['tipo' => 'foto', 'ficheiro' => 'foto.jpg', 'duracao' => null]);
        $this->item(['tipo' => 'produto', 'ficheiro' => 'ups.png', 'duracao' => null]);
        $this->item(['estado' => ImagemBiblioteca::FALHOU]);
        $this->item(['estado' => ImagemBiblioteca::A_PREPARAR]);

        $itens = $this->actingAs($this->user)->getJson(route('montagens.biblioteca'))->assertOk()->json('itens');
        $this->assertSame([[true, false], [false, true], [true, true]], array_map(fn ($i) => [$i['video'], $i['pronto']], $itens));
        $this->assertSame('', $itens[0]['url']);
    }
}
