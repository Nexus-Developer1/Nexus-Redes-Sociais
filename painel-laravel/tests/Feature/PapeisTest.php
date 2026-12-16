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
}
