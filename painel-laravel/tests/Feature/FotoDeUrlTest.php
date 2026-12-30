<?php

namespace Tests\Feature;

use App\Models\NoticiaIa;
use App\Models\Post;
use App\Models\PostRequest;
use App\Models\User;
use App\Services\FotoDeUrl;
use App\Services\PostRenderer;
use App\Support\EnderecoPublico;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Imagem de fundo a partir de um endereço, e a imagem da notícia por defeito nos posts feitos a partir dela (30 dez). */
class FotoDeUrlTest extends TestCase
{
    use RefreshDatabase;

    private const NOTICIA = 'https://www.jornal.teste/energia-nuclear-123';

    protected function setUp(): void
    {
        parent::setUp();
        config(['ia.chave' => 'chave-de-teste', 'ia.endereco' => 'https://ia.teste/v1', 'services.pexels.key' => null, 'services.pixabay.key' => null]);
        Notification::fake();
        EnderecoPublico::$resolver = fn (string $host) => $host === 'interno.teste' ? ['192.168.1.10'] : ['93.184.216.34'];
        // Sem browser nos testes.
        $this->app->instance(PostRenderer::class, new class extends PostRenderer
        {
            public function render(Post $post): array
            {
                return ['path' => "imagens-posts/design/{$post->id}/post-teste.png", 'avisos' => []];
            }
        });
    }

    protected function tearDown(): void
    {
        EnderecoPublico::$resolver = null;
        File::deleteDirectory(public_path('imagens-posts/design'));
        parent::tearDown();
    }

    private static function png(int $largura, int $altura): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($largura, $altura));

        return (string) ob_get_clean();
    }

    /** Um jornal: a página da notícia, a imagem reduzida (?w=1200) e a original, maior. */
    private function fingirJornal(int $largura = 1600): void
    {
        Http::fake(fn (Request $r) => match (true) {
            str_starts_with($r->url(), 'https://ia.teste/') => Http::response(['choices' => [['message' => ['content' => json_encode([
                'titulo_interno' => 'Energia nuclear', 'modelo' => 'dica', 'formato' => '4:5', 'titulo' => 'Energia *nuclear*', 'texto' => 'Para datacenters.',
                'icone' => 'energia', 'pontos' => [], 'legenda' => 'Texto.', 'redes' => ['Instagram'], 'pesquisa_imagem' => 'nuclear power',
                'publicar_em' => now()->addDays(3)->format('Y-m-d').' 10:00',
            ])]]]]),
            $r->url() === self::NOTICIA => Http::response('<html><head><title>x</title>'
                .'<meta property="og:image" content="https://img.jornal.teste/central.png?w=1200&amp;crop=1&amp;v=7"/></head><body>…</body></html>'),
            $r->url() === 'https://www.jornal.teste/sem-imagem' => Http::response('<html><head></head></html>'),
            $r->url() === 'https://www.jornal.teste/fechado' => Http::response('', 403),
            $r->url() === 'https://img.jornal.teste/central.png?v=7' => Http::response(self::png($largura, 1080)),
            str_starts_with($r->url(), 'https://img.jornal.teste/central.png?w=1200') => Http::response(self::png(min(1200, $largura), 630)),
            default => Http::response('', 404),
        });
    }

    private function umPost(array $extra = []): Post
    {
        return Post::create($extra + ['title' => 'x', 'networks' => ['Instagram'], 'status' => Post::PENDING, 'design' => PostRenderer::exemplo('dica')]);
    }

    public function test_link_escrito_no_pedido_da_a_imagem_da_noticia_ao_post(): void
    {
        $this->fingirJornal();
        $pedido = PostRequest::create(['topic' => "faz noticia sobre este link\r\n".self::NOTICIA.'.', 'user_id' => User::factory()->create()->id]);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post = $pedido->refresh()->post;
        $this->assertSame(Post::PENDING, $post->status);
        $this->assertMatchesRegularExpression('/^url-[a-z0-9]{16}\.jpg$/', $post->design['foto']);
        $this->assertSame([1600, 1080, IMAGETYPE_JPEG], array_slice(getimagesize(PostRenderer::pasta($post).'/'.$post->design['foto']), 0, 3));
        $this->assertSame('suave', $post->design['tom']);
        $this->assertSame('nuclear power', $post->design['pesquisa']); // "Outra foto" continua a funcionar
        $this->assertArrayNotHasKey('icone', $post->design);
        $this->assertStringContainsString('Imagem da notícia: jornal.teste', $post->source);
    }

    public function test_post_da_pagina_noticias_usa_a_imagem_dessa_noticia(): void
    {
        $this->fingirJornal();
        $noticia = NoticiaIa::create(['fonte' => 'Jornal', 'titulo' => 'Energia', 'link' => self::NOTICIA, 'vertente' => NoticiaIa::IA]);
        $pedido = PostRequest::create(['topic' => 'Post sobre esta notícia: Energia', 'noticia_id' => $noticia->id]);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $this->assertStringStartsWith('url-', $pedido->refresh()->post->design['foto']);
    }

    /** Uma imagem pequena (logótipo), uma página sem imagem ou o Google Notícias: o post faz-se na mesma, sem ela. */
    #[DataProvider('semImagem')]
    public function test_sem_imagem_que_sirva_o_post_segue_pelo_caminho_normal(string $link, int $largura): void
    {
        $this->fingirJornal($largura);
        $pedido = PostRequest::create(['topic' => 'post sobre '.$link]);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $this->assertSame('done', $pedido->refresh()->status);
        $this->assertArrayNotHasKey('foto', $pedido->post->design);
    }

    public static function semImagem(): array
    {
        return [
            'pequena' => [self::NOTICIA, 300],
            'página sem imagem' => ['https://www.jornal.teste/sem-imagem', 1600],
            'site que recusa' => ['https://www.jornal.teste/fechado', 1600],
            'Google Notícias' => ['https://news.google.com/rss/articles/abc', 1600],
            'rede interna' => ['http://interno.teste/x', 1600],
        ];
    }

    public function test_campo_do_editor_aceita_a_pagina_ou_a_imagem(): void
    {
        $this->fingirJornal();
        $post = $this->umPost();
        $this->actingAs(User::factory()->create());

        foreach ([self::NOTICIA, 'https://img.jornal.teste/central.png?v=7'] as $url) {
            $nome = $this->postJson(route('posts.fromUrl', $post), ['url' => $url])->assertOk()->assertJsonPath('largura', 1600)->json('nome');
            $this->assertFileExists(PostRenderer::pasta($post).'/'.$nome);
        }
    }

    public function test_campo_do_editor_recusa_a_rede_interna_e_explica_os_erros(): void
    {
        $this->fingirJornal();
        $post = $this->umPost();
        $this->actingAs(User::factory()->create());
        $pedir = fn (string $url) => $this->postJson(route('posts.fromUrl', $post), ['url' => $url])->assertStatus(422)->json('message');

        $this->assertStringContainsString('rede interna', $pedir('http://interno.teste/foto.png'));
        $this->assertStringContainsString('não indica nenhuma imagem', $pedir('https://www.jornal.teste/sem-imagem'));
        $this->assertStringContainsString('não deixa', $pedir('https://www.jornal.teste/fechado'));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'interno.teste'));
    }

    public function test_uma_imagem_que_aponta_para_a_rede_interna_nao_e_pedida(): void
    {
        Http::fake(['https://mau.teste/*' => Http::response('<meta property="og:image" content="http://interno.teste/segredo.png">')]);

        $this->actingAs(User::factory()->create())->postJson(route('posts.fromUrl', $this->umPost()), ['url' => 'https://mau.teste/n'])->assertStatus(422);

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'interno.teste'));
    }

    public function test_post_aprovado_nao_muda_de_imagem(): void
    {
        $this->fingirJornal();

        $this->actingAs(User::factory()->create())
            ->postJson(route('posts.fromUrl', $this->umPost(['status' => Post::APPROVED])), ['url' => self::NOTICIA])->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_editor_traz_o_link_da_noticia_ja_escrito(): void
    {
        $post = $this->umPost();
        PostRequest::create(['topic' => 'faz noticia '.self::NOTICIA, 'status' => 'done', 'post_id' => $post->id]);

        $this->actingAs(User::factory()->create())->get(route('posts.edit', $post))
            ->assertSee('value="'.self::NOTICIA.'"', false)->assertSee('já com o link da notícia');
        $this->get(route('posts.edit', $this->umPost()))->assertDontSee('já com o link da notícia');
    }

    public function test_imagem_da_pagina_em_varias_formas(): void
    {
        $de = fn (string $html) => FotoDeUrl::imagemDaPagina($html, 'https://site.teste/pasta/n.html');

        $this->assertSame('https://site.teste/a.jpg', $de("<meta content='/a.jpg' property='og:image'>"));
        $this->assertSame('https://cdn.teste/b.jpg', $de('<meta name="twitter:image" content="//cdn.teste/b.jpg">'));
        $this->assertSame('https://x.teste/c.jpg', $de('<meta name="description" content="a > b"><meta property=og:image content=https://x.teste/c.jpg>'));
        $this->assertNull($de('<meta property="og:image" content=""><img src="d.jpg">'));
    }
}
