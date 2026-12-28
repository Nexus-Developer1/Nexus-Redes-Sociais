<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Services\Ia\PostWriter;
use App\Services\ImagensSeguras;
use App\Services\PostRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Imagens (prints ou fotos) anexadas ao "Pedir alteração" (17 dez). */
class AnexosPedidoTest extends TestCase
{
    use RefreshDatabase;

    private ?Post $post = null;

    protected function tearDown(): void
    {
        if ($this->post) {
            File::deleteDirectory(PostRenderer::pasta($this->post));
        }
        parent::tearDown();
    }

    private function png(): string
    {
        $im = imagecreatetruecolor(300, 200);
        imagefill($im, 0, 0, imagecolorallocate($im, 30, 120, 200));
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    public function test_pedir_alteracao_com_prints_guarda_as_imagens_e_mostra_as(): void
    {
        $user = User::factory()->create();
        $this->post = Post::create(['title' => 'Dica', 'caption' => 'x', 'networks' => ['Instagram'], 'scheduled_at' => now()->addDay(),
            'status' => Post::PENDING, 'image_path' => 'imagens-posts/teste.png']);

        $this->actingAs($user)->get(route('painel'))->assertOk()
            ->assertSee('data-anexos="4"', false)->assertSee('name="imagens[]"', false)->assertSee('Anexar imagem');

        $this->actingAs($user)->post(route('posts.change', $this->post), ['comment' => 'Como no print: título mais curto', 'imagens' => [
            UploadedFile::fake()->createWithContent('image.png', $this->png()),
            UploadedFile::fake()->createWithContent('foto.jpg', $this->jpeg(400, 300)),
        ]])->assertRedirect();

        $this->post->refresh();
        $this->assertSame(Post::REVISING, $this->post->status);
        $anexos = $this->post->anexosDoPedido();
        $this->assertCount(2, $anexos);
        foreach ($anexos as $nome) {
            $this->assertMatchesRegularExpression('/^pedido-[a-z0-9]{24}\.jpg$/', $nome);
            $this->assertSame('image/jpeg', mime_content_type(PostRenderer::pasta($this->post).'/'.$nome)); // refeitas em JPEG
        }
        $this->actingAs($user)->get(route('painel'))->assertOk()
            ->assertSee('imagens-posts/design/'.$this->post->id.'/'.$anexos[0], false);
    }

    public function test_so_aceita_imagens_e_no_maximo_quatro(): void
    {
        $user = User::factory()->create();
        $this->post = Post::create(['title' => 'Dica', 'caption' => 'x', 'networks' => ['Instagram'], 'scheduled_at' => now()->addDay(),
            'status' => Post::PENDING, 'image_path' => 'imagens-posts/teste.png']);

        // um texto com nome de imagem não passa (o tipo vê-se pelo conteúdo)
        file_put_contents($tmp = tempnam(sys_get_temp_dir(), 'txt'), 'isto não é uma imagem');
        $this->actingAs($user)->post(route('posts.change', $this->post), ['comment' => 'x',
            'imagens' => [new UploadedFile($tmp, 'print.png', 'image/png', null, true)]])
            ->assertSessionHasErrors('imagens.0');
        $cinco = array_map(fn ($i) => UploadedFile::fake()->createWithContent("p{$i}.png", $this->png()), range(1, 5));
        $this->actingAs($user)->post(route('posts.change', $this->post), ['comment' => 'x', 'imagens' => $cinco])
            ->assertSessionHasErrors('imagens');

        $this->assertSame(Post::PENDING, $this->post->fresh()->status);
        $this->assertSame([], glob(PostRenderer::pasta($this->post).'/pedido-*') ?: []);
    }

    public function test_varias_imagens_vao_a_ia_numa_so_para_caber_no_limite(): void
    {
        config(['ia.chave' => 'chave-de-teste', 'ia.endereco' => 'https://ia.teste/v1']);
        Http::fake(['ia.teste/*' => Http::response('erro', 500)]);
        $post = Post::create(['title' => 'Dica', 'caption' => 'x', 'networks' => ['Instagram'], 'status' => Post::REVISING, 'design' => ['modelo' => 'dica']]);
        $url = 'data:image/png;base64,'.base64_encode($this->png());

        try {
            app(PostWriter::class)->rever($post, 'Como nos prints', [$url, $url, $url]);
        } catch (\RuntimeException) {
            // só interessa o que foi enviado
        }

        Http::assertSent(function (Request $r) {
            $partes = $r['messages'][1]['content'];
            $folha = getimagesizefromstring(base64_decode(substr($partes[1]['image_url']['url'], strlen('data:image/jpeg;base64,'))));

            return count($partes) === 2 && str_contains($partes[0]['text'], 'anexou 3 imagem') && $folha[0] === 924 && $folha[1] === 220;
        });
    }

    public function test_imagem_enorme_em_pixeis_e_recusada_sem_a_abrir(): void
    {
        // 18 dez: poucos KB, mas 12000×12000 px esgotavam a memória do servidor ao abrir
        $bloco = fn (string $t, string $c) => pack('N', strlen($c)).$t.$c.pack('N', crc32($t.$c));
        $png = "\x89PNG\r\n\x1a\n".$bloco('IHDR', pack('NNCCCCC', 12000, 12000, 8, 2, 0, 0, 0)).$bloco('IDAT', gzcompress('x')).$bloco('IEND', '');
        $this->post = Post::create(['title' => 'Dica', 'caption' => 'x', 'networks' => ['Instagram'], 'scheduled_at' => now()->addDay(),
            'status' => Post::PENDING, 'image_path' => 'imagens-posts/teste.png']);

        $this->actingAs(User::factory()->create())->post(route('posts.change', $this->post), ['comment' => 'Como no print', 'imagens' => [
            UploadedFile::fake()->createWithContent('enorme.png', $png),
        ]])->assertRedirect()->assertSessionHas('erro', fn ($e) => str_contains($e, 'demasiado grande'));
        $this->assertSame(Post::PENDING, $this->post->refresh()->status);

        // na biblioteca e no editor também se contam os píxeis (8000×8000 passava nos lados, mas são 64 milhões)
        $regra = ImagensSeguras::regrasUpload();
        $grande = "\x89PNG\r\n\x1a\n".$bloco('IHDR', pack('NNCCCCC', 8000, 8000, 8, 2, 0, 0, 0)).$bloco('IDAT', gzcompress('x')).$bloco('IEND', '');
        $this->assertTrue(validator(['f' => UploadedFile::fake()->createWithContent('g.png', $grande)], ['f' => $regra])->fails());
        $this->assertFalse(validator(['f' => UploadedFile::fake()->createWithContent('p.png', $this->png())], ['f' => $regra])->fails());
    }
}
