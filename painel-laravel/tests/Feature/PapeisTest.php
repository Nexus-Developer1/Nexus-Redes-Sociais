<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Papéis no painel (16 dez): o editor cria e edita, mas só administradores e aprovadores decidem. */
class PapeisTest extends TestCase
{
    use RefreshDatabase;

    private function novoPost(array $attrs = []): Post
    {
        return Post::create($attrs + ['title' => 'Dica de backup', 'caption' => 'Regra 3-2-1', 'networks' => ['Instagram'],
            'scheduled_at' => now()->addDay(), 'status' => Post::PENDING, 'image_path' => 'imagens-posts/teste.png']);
    }

    public function test_editor_nao_decide_nem_elimina_nem_gere_parceiros(): void
    {
        $editor = User::factory()->create();
        $editor->forceFill(['papel' => 'editor'])->save();
        $post = $this->novoPost();

        $this->actingAs($editor)->get(route('painel'))->assertOk()
            ->assertSee('À espera de um aprovador')->assertDontSee('>Aprovar</button>', false)->assertDontSee(route('posts.destroy', $post));
        foreach (['posts.approve', 'posts.reject', 'posts.change', 'posts.undo', 'posts.destroy'] as $rota) {
            $this->actingAs($editor)->post(route($rota, $post), ['comment' => 'x'])->assertForbidden();
        }
        $this->actingAs($editor)->get(route('parceiros'))->assertForbidden();
        $this->assertSame(Post::PENDING, $post->fresh()->status);

        // mas cria e edita
        $this->actingAs($editor)->get(route('posts.create'))->assertOk();
        $this->actingAs($editor)->get(route('posts.edit', $post))->assertOk();
    }

    public function test_aprovador_e_contas_antigas_decidem(): void
    {
        $aprovador = User::factory()->create();
        $aprovador->forceFill(['papel' => 'aprovador'])->save();
        $antiga = User::factory()->create(); // sem papel: como até aqui
        $this->novoPost(); // para haver um cartão com os botões
        $this->actingAs($aprovador)->get(route('painel'))->assertSee('>Aprovar</button>', false);
        $this->actingAs($antiga)->post(route('posts.reject', $this->novoPost()))->assertSessionHas('ok');
        $this->actingAs($aprovador)->post(route('posts.approve', $this->novoPost()))->assertSessionHasNoErrors();
        $this->assertSame([$aprovador->id, $antiga->id], User::aprovadores()->orderBy('id')->pluck('id')->all());
    }

    public function test_admin_muda_o_papel_na_pagina_utilizadores(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true, 'papel' => 'admin'])->save();
        $ana = User::factory()->create(['name' => 'Ana']);

        $this->actingAs($admin)->post(route('users.papel', $ana), ['papel' => 'editor'])->assertSessionHas('ok');
        $this->assertSame('editor', $ana->fresh()->papel);
        $this->assertFalse($ana->fresh()->podeAprovar());
        $this->actingAs($admin)->get(route('users.index'))->assertSee('Editor')->assertSee('Passar a aprovador');
        $this->actingAs($admin)->post(route('users.store'), ['name' => 'Rui', 'email' => 'rui@nexus-solutions.pt', 'papel' => 'editor']);
        $this->assertSame('editor', User::firstWhere('email', 'rui@nexus-solutions.pt')->papel);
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
