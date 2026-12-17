<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Gravar as imagens geradas: nunca por cima de um post aprovado entretanto (17 dez). */
class GuardarImagensTest extends TestCase
{
    use RefreshDatabase;

    private function novoPost(array $attrs = []): Post
    {
        return Post::create($attrs + ['title' => 'Dica de backup', 'caption' => 'Regra 3-2-1', 'networks' => ['Instagram'],
            'scheduled_at' => now()->addDay(), 'status' => Post::PENDING, 'image_path' => 'imagens-posts/teste.png']);
    }
    public function test_imagem_gerada_depois_de_o_post_ser_aprovado_nao_substitui_a_aprovada(): void
    {
        $post = $this->novoPost(['status' => Post::PENDING]);
        $pasta = \App\Services\PostRenderer::pasta($post);
        \Illuminate\Support\Facades\File::ensureDirectoryExists($pasta);
        foreach (['post-antiga.png', 'post-nova.png', 'reel-novo.mp4'] as $f) {
            file_put_contents("$pasta/$f", 'x');
        }
        $rel = "imagens-posts/design/{$post->id}";
        $post->update(['image_path' => "$rel/post-antiga.png"]);

        // Aprovado enquanto a imagem era gerada: fica a que foi aprovada, as novas saem
        $post->update(['status' => Post::APPROVED]);
        $this->assertFalse($post->guardarImagens(['path' => "$rel/post-nova.png", 'reel' => "$rel/reel-novo.mp4"]));
        $this->assertSame("$rel/post-antiga.png", $post->fresh()->image_path);
        $this->assertFileExists("$pasta/post-antiga.png");
        $this->assertFileDoesNotExist("$pasta/post-nova.png");
        $this->assertFileDoesNotExist("$pasta/reel-novo.mp4");

        // Ainda por aprovar: grava a nova e só depois apaga a antiga
        file_put_contents("$pasta/post-nova.png", 'x');
        $post->update(['status' => Post::PENDING]);
        $this->assertTrue($post->guardarImagens(['path' => "$rel/post-nova.png"]));
        $this->assertSame("$rel/post-nova.png", $post->fresh()->image_path);
        $this->assertFileExists("$pasta/post-nova.png");
        $this->assertFileDoesNotExist("$pasta/post-antiga.png");

        \Illuminate\Support\Facades\File::deleteDirectory($pasta);
    }
}
