<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Notifications\PostParaAprovar;
use Illuminate\Support\Facades\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PainelTest extends TestCase
{
    use RefreshDatabase;

    private function novoPost(array $attrs = []): Post
    {
        return Post::create(array_merge([
            'title' => 'Dica de backup',
            'caption' => 'Regra 3-2-1',
            'networks' => ['Instagram'],
            'scheduled_at' => now()->addDay(),
            'status' => Post::PENDING,
            'image_path' => 'imagens-posts/teste.png',
        ], $attrs));
    }

    public function test_posts_e_uma_so_entrada_do_menu_com_o_seletor_das_seccoes(): void
    {
        $this->actingAs(User::factory()->create());
        $this->novoPost();
        $this->novoPost(['title' => 'Aprovado', 'status' => Post::APPROVED]);

        // no menu só "Posts" (com o número de "Para aprovar"); as secções estão no seletor da página
        $this->get(route('painel'))->assertOk()
            ->assertSee('<span>Posts</span>', false)
            ->assertDontSee('<span>Agendados</span>', false)
            ->assertSee('class="segmento segmento-posts"', false)
            ->assertSeeInOrder(['Para aprovar', 'Agendados', 'Ideias e em criação', 'Histórico']);
        // os endereços antigos continuam a abrir a secção certa, marcada no seletor
        $this->get(route('painel', ['ver' => 'agendados']))->assertOk()->assertSee('Aprovado')
            ->assertSee('href="'.route('painel', ['ver' => 'agendados']).'" aria-current="page">', false);
        $this->get(route('painel', ['ver' => 'publicados']))->assertOk()
            ->assertSee('href="'.route('painel', ['ver' => 'historico']).'" aria-current="page">', false);
    }

    public function test_post_a_ser_refeito_pela_ia_fica_em_para_aprovar(): void
    {
        $this->actingAs(User::factory()->create());
        $refazer = $this->novoPost(['title' => 'A refazer', 'status' => Post::CREATING, 'change_request' => 'Mais curto', 'design' => ['modelo' => 'dica']]);
        $this->novoPost(['title' => 'Ideia nova', 'status' => Post::IDEA, 'image_path' => null]);

        // enquanto a IA faz a imagem nova o post fica "Em criação", mas continua em "Para aprovar" (e conta lá)
        $this->get(route('painel'))->assertOk()->assertSee('A refazer')->assertDontSee('Ideia nova')
            ->assertSee('<span class="nav-num nav-num--forte" title="Para aprovar">1</span>', false);
        $this->get(route('painel', ['ver' => 'ideias']))->assertOk()->assertSee('Ideia nova')->assertDontSee('A refazer');
        $this->assertStringContainsString('ver=fila', \App\Http\Controllers\PainelController::linkDoPost($refazer));
    }

    public function test_para_aprovar_ordena_pela_data_de_publicacao_ou_de_criacao(): void
    {
        $this->actingAs(User::factory()->create());
        $criadoPrimeiro = $this->novoPost(['title' => 'Criado primeiro', 'scheduled_at' => now()->addDay()]);
        $criadoPrimeiro->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->novoPost(['title' => 'Criado depois', 'scheduled_at' => now()->addDays(5)]);

        // por defeito: "Criado: Mais recente" (o último feito em cima), com o seletor como na Nexus Infra
        $this->get(route('painel'))->assertOk()
            ->assertSeeInOrder(['Criado depois', 'Criado primeiro'])
            ->assertSeeInOrder(['Publicado: Mais recente', 'Publicado: Mais antigo', 'Criado: Mais recente', 'Criado: Mais antigo'])
            ->assertSee('<option value="criado-recente" selected', false);
        $ordem = fn ($o) => $this->get(route('painel', ['ordem' => $o]))->assertOk();
        $ordem('publicado-recente')->assertSeeInOrder(['Criado depois', 'Criado primeiro']);
        $ordem('publicado-antigo')->assertSeeInOrder(['Criado primeiro', 'Criado depois']);
        $ordem('criado-recente')->assertSeeInOrder(['Criado depois', 'Criado primeiro'])
            ->assertSee('<option value="criado-recente" selected', false);
        $ordem('criado-antigo')->assertSeeInOrder(['Criado primeiro', 'Criado depois']);
        $ordem('qualquer-coisa')->assertSeeInOrder(['Criado depois', 'Criado primeiro']); // desconhecida = a de defeito
    }

    public function test_nao_aprova_sem_imagem_nem_com_data_muito_passada(): void
    {
        $user = User::factory()->create();
        $semImagem = $this->novoPost(['image_path' => null]);
        $velho = $this->novoPost(['scheduled_at' => now()->subDays(3)]);

        $this->actingAs($user)->post(route('posts.approve', $semImagem))->assertSessionHas('erro');
        $this->actingAs($user)->post(route('posts.approve', $velho))->assertSessionHas('erro');

        $this->assertSame(Post::PENDING, $semImagem->fresh()->status);
        $this->assertSame(Post::PENDING, $velho->fresh()->status);
    }

    public function test_nao_desfaz_um_post_que_ja_saiu_numa_rede(): void
    {
        $user = User::factory()->create();
        $post = $this->novoPost(['status' => Post::APPROVED]);
        $post->forceFill(['facebook_post_id' => '123_456'])->save();

        $this->actingAs($user)->post(route('posts.undo', $post))->assertSessionHas('erro');

        $this->assertSame(Post::APPROVED, $post->fresh()->status);
    }

    public function test_tentar_publicar_de_novo_recomeca_as_tentativas(): void
    {
        $user = User::factory()->create();
        $post = $this->novoPost(['status' => Post::APPROVED]);
        $post->forceFill(['publish_attempts' => 3, 'publish_error' => 'Facebook: erro'])->save();

        $this->actingAs($user)->post(route('posts.retryPublish', $post))->assertSessionHas('ok');

        $this->assertSame(0, $post->fresh()->publish_attempts);
        $this->assertNull($post->fresh()->publish_error);
    }

    public function test_decisao_nao_passa_por_cima_de_uma_mudanca_feita_entretanto(): void
    {
        $user = User::factory()->create();
        $post = $this->novoPost();
        // outra pessoa (ou a IA) mudou o estado depois de esta página ter carregado o post
        Post::whereKey($post->id)->update(['status' => Post::REJECTED]);

        $this->assertFalse($post->decide('approved', Post::APPROVED, $user, null, [Post::PENDING]));
        $this->assertSame(Post::REJECTED, $post->fresh()->status);
    }

    public function test_visitante_vai_para_o_login(): void
    {
        $this->get('/')->assertRedirect('/entrar');
        $this->post('/posts/1/aprovar')->assertRedirect('/entrar');
    }

    public function test_login_e_painel(): void
    {
        $user = User::factory()->create(['password' => 'segredo123']);
        $this->post('/entrar', ['email' => $user->email, 'password' => 'errada'])->assertSessionHasErrors('email');
        $this->post('/entrar', ['email' => $user->email, 'password' => 'segredo123'])->assertRedirect('/');

        $this->novoPost();
        $this->get('/')->assertOk()->assertSee('Dica de backup')->assertSee('Aprovar e agendar');
    }

    public function test_aprovar_regista_quem_aprovou_e_pode_desfazer(): void
    {
        $user = User::factory()->create();
        $post = $this->novoPost();

        $this->actingAs($user)->post("/posts/{$post->id}/aprovar")->assertRedirect();
        $post->refresh();
        $this->assertSame(Post::APPROVED, $post->status);
        $this->assertSame($user->id, $post->decided_by);
        $this->assertDatabaseHas('post_reviews', ['post_id' => $post->id, 'user_id' => $user->id, 'action' => 'approved']);

        // Não se pode aprovar duas vezes.
        $this->actingAs($user)->post("/posts/{$post->id}/aprovar")->assertStatus(409);

        $this->actingAs($user)->post("/posts/{$post->id}/desfazer")->assertRedirect();
        $this->assertSame(Post::PENDING, $post->fresh()->status);
    }

    public function test_pedir_alteracao_exige_comentario(): void
    {
        $user = User::factory()->create();
        $post = $this->novoPost();

        $this->actingAs($user)->post("/posts/{$post->id}/alterar", ['comment' => ''])->assertSessionHasErrors('comment');
        $this->actingAs($user)->post("/posts/{$post->id}/alterar", ['comment' => 'Fundo mais claro'])->assertRedirect();

        $post->refresh();
        $this->assertSame(Post::REVISING, $post->status);
        $this->assertSame('Fundo mais claro', $post->change_request);
    }

    public function test_rejeitar_e_post_publicado_nao_volta_atras(): void
    {
        $user = User::factory()->create();
        $post = $this->novoPost();
        $this->actingAs($user)->post("/posts/{$post->id}/rejeitar")->assertRedirect();
        $this->assertSame(Post::REJECTED, $post->fresh()->status);

        $publicado = $this->novoPost(['status' => Post::PUBLISHED]);
        $this->actingAs($user)->post("/posts/{$publicado->id}/desfazer")->assertStatus(409);
    }

    public function test_login_limitado_por_conta(): void
    {
        User::factory()->create(['email' => 'alvo@nxs.pt']);
        for ($i = 1; $i <= 5; $i++) {
            $this->post('/entrar', ['email' => 'alvo@nxs.pt', 'password' => 'errada-'.$i], ['REMOTE_ADDR' => '10.0.0.'.$i])
                ->assertRedirect();
        }
        // 6.ª tentativa à mesma conta, de outro computador: bloqueada
        $this->post('/entrar', ['email' => 'alvo@nxs.pt', 'password' => 'x'], ['REMOTE_ADDR' => '10.0.0.99'])->assertStatus(429);
    }

    public function test_pedidos_a_ia_limitados(): void
    {
        $user = User::factory()->create();
        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($user)->post('/pedidos', ['topic' => 'Tema '.$i, 'formato' => 'imagem'])->assertRedirect();
        }
        $this->actingAs($user)->post('/pedidos', ['topic' => 'Tema 11', 'formato' => 'imagem'])->assertStatus(429);
    }

    public function test_pedir_um_post(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/pedidos', ['topic' => 'Feriado de 1 de dezembro', 'formato' => 'imagem'])->assertRedirect();
        $this->assertDatabaseHas('post_requests', ['topic' => 'Feriado de 1 de dezembro', 'status' => 'new', 'carrossel' => false]);
        // O pedido aparece no topo de "Ideias e em criação" (a página "Pedidos de posts" juntou-se a essa secção)
        $this->actingAs($user)->get('/?ver=ideias')->assertOk()->assertSee('Pedidos à IA')->assertSee('Feriado de 1 de dezembro')
            ->assertDontSee('Pedidos de posts');
        // os links antigos continuam a funcionar
        $this->actingAs($user)->get('/?ver=pedidos')->assertOk()->assertSee('Feriado de 1 de dezembro');

        // Falhou: fica com "Tentar outra vez"; noutras secções não aparece.
        \App\Models\PostRequest::query()->update(['status' => 'failed', 'error' => 'A IA respondeu com erro 429.']);
        $this->actingAs($user)->get('/?ver=ideias')->assertSee('Tentar outra vez')->assertSee('erro 429');
        $this->actingAs($user)->get('/')->assertDontSee('Pedidos à IA');
    }

    public function test_enviar_para_aprovacao_avisa_o_aprovador_por_email_sem_aprovar(): void
    {
        Notification::fake();
        $autor = User::factory()->create();
        $aprovador = User::factory()->create();
        $post = $this->novoPost(['title' => 'Dica de redes', 'caption' => "Linha 1\nLinha 2", 'status' => Post::CREATING]);

        $this->actingAs($autor)->post(route('posts.submit', $post))->assertRedirect(route('painel'));

        $this->assertSame(Post::PENDING, $post->fresh()->status); // na fila, nunca aprovado sozinho
        Notification::assertNotSentTo($autor, PostParaAprovar::class); // quem envia não recebe o próprio aviso
        Notification::assertSentTo($aprovador, PostParaAprovar::class, function ($n) use ($aprovador) {
            $mail = $n->toMail($aprovador);

            $html = (string) $mail->render();

            return $mail->subject === 'Post para aprovar: Dica de redes'
                && str_contains($html, 'Linha 1<br />')
                && str_contains($html, '#post-'.$n->post->id)
                && str_contains($html, '/email/posts/'.$n->post->id.'/aprovar?')
                && str_contains($html, '/email/posts/'.$n->post->id.'/alterar?');
        });
    }
    public function test_pagina_expirada_volta_atras_com_o_texto(): void
    {
        // Simula o 419 (formulário de uma página aberta há demasiado tempo).
        \Illuminate\Support\Facades\Route::middleware(['web'])->post('/teste-419', fn () => abort(419));
        $user = User::factory()->create();

        $this->actingAs($user)->from('/')->post('/teste-419', ['topic' => 'Tema escrito'])
            ->assertRedirect('/')
            ->assertSessionHas('erro')
            ->assertSessionHasInput('topic', 'Tema escrito');

        $this->post('/sair');
        $this->post('/teste-419')->assertRedirect(route('login'))->assertSessionHas('erro');
    }
    public function test_aprovar_so_a_versao_que_se_viu(): void
    {
        $user = User::factory()->create();
        $post = $this->novoPost();
        $versaoVista = (string) $post->updated_at->timestamp;
        $this->travel(5)->seconds();
        $post->update(['caption' => 'Legenda mudada por outra pessoa']);

        $this->actingAs($user)->post(route('posts.approve', $post), ['versao' => $versaoVista])->assertSessionHas('erro');
        $this->assertSame(Post::PENDING, $post->fresh()->status);

        $this->actingAs($user)->post(route('posts.approve', $post), ['versao' => (string) $post->fresh()->updated_at->timestamp]);
        $this->assertSame(Post::APPROVED, $post->fresh()->status);
    }

    public function test_mudar_palavra_passe_termina_as_outras_sessoes(): void
    {
        $user = User::factory()->create(['password' => 'antiga-12345']);
        // Outra sessão (outro computador), aberta com a palavra-passe antiga.
        $this->actingAs($user)->get('/')->assertOk();
        $hashAntigo = $user->getAuthPassword();

        $user->update(['password' => 'nova-pass-123']);

        $this->withSession(['password_hash_web' => $hashAntigo])->actingAs($user->fresh())
            ->get('/')->assertRedirect('/entrar');
    }
}
