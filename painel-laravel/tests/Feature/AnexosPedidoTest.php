<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Services\PostRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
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
}
