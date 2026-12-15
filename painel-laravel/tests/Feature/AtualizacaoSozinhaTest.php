<?php

namespace Tests\Feature;

use App\Console\Commands\CalendarioIa;
use App\Models\Post;
use App\Models\PostRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** A página atualiza-se sozinha quando a IA acaba (sem F5). */
class AtualizacaoSozinhaTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ia.chave' => 'chave-de-teste']);
        $this->user = User::factory()->create();
    }

    public function test_cartao_marca_o_que_esta_a_espera_da_ia(): void
    {
        $ideia = Post::create(['title' => 'Ideia', 'networks' => ['Instagram'], 'status' => Post::IDEA, 'scheduled_at' => now()->addDays(20)]);
        $this->actingAs($this->user)->post(route('posts.aiMake', $ideia));

        $this->actingAs($this->user)->get(route('painel', ['ver' => 'ideias']))
            ->assertSee('data-espera="post"', false)->assertSee('data-id="'.$ideia->id.'"', false)
            ->assertSee('ia\/estado', false); // endereço do estado da IA no script (JSON)
    }

    public function test_pedir_um_post_fica_a_espera_do_pedido(): void
    {
        $this->actingAs($this->user)->post(route('requests.store'), ['topic' => 'Tema', 'formato' => 'imagem']);
        $pedido = PostRequest::sole();

        $this->actingAs($this->user)->get(route('painel'))
            ->assertSee('data-espera="pedido"', false)->assertSee('data-id="'.$pedido->id.'"', false);
    }

    public function test_estado_da_ia(): void
    {
        $post = Post::create(['title' => 'P', 'networks' => ['Instagram'], 'status' => Post::PENDING]);
        $troca = Post::create(['title' => 'T', 'networks' => ['Instagram'], 'status' => Post::IDEA, 'change_request' => 'outro']);
        $pedido = PostRequest::create(['topic' => 'x', 'status' => 'done', 'post_id' => $post->id]);
        Cache::put(CalendarioIa::A_PROPOR, 1);

        $this->actingAs($this->user)->getJson(route('ia.estado', ['posts' => "{$post->id},{$troca->id}", 'pedidos' => $pedido->id]))
            ->assertOk()
            ->assertJsonPath("posts.{$post->id}.estado", 'pending')
            ->assertJsonPath("posts.{$troca->id}.troca", true)
            ->assertJsonPath("pedidos.{$pedido->id}.post", $post->id)
            ->assertJsonPath("pedidos.{$pedido->id}.titulo", 'P') // para o aviso "Post pronto"
            ->assertJsonPath('propor', true);

        $this->app['auth']->forgetGuards();
        $this->getJson('/ia/estado')->assertUnauthorized(); // só com sessão iniciada
    }

    public function test_barra_lateral_mostra_os_posts_que_a_ia_esta_a_fazer(): void
    {
        $outro = User::factory()->create();
        $noticia = \App\Models\NoticiaIa::create(['fonte' => 'Blog', 'titulo' => 'Agentes de IA no WhatsApp', 'link' => 'https://x.teste/a', 'vertente' => 'ia']);
        PostRequest::create(['topic' => 'Post sobre esta notícia: muito texto', 'status' => 'in_progress', 'user_id' => $this->user->id, 'noticia_id' => $noticia->id]);
        PostRequest::create(['topic' => 'Dica de backup para PME', 'status' => 'new', 'user_id' => $this->user->id]);
        PostRequest::create(['topic' => 'De outra pessoa', 'status' => 'new', 'user_id' => $outro->id]);
        PostRequest::create(['topic' => 'Já acabado', 'status' => 'done', 'user_id' => $this->user->id]);

        $this->actingAs($this->user)->get(route('calendario'))->assertOk()
            ->assertSee('A IA está a fazer')
            ->assertSee('Agentes de IA no WhatsApp')      // o título da notícia, não o pedido inteiro
            ->assertSee('Dica de backup para PME')
            ->assertDontSee('De outra pessoa')
            ->assertDontSee('Já acabado')
            ->assertSee('data-pedidos-a-fazer=', false);

        // sem nada a fazer, a caixa fica escondida (o script continua a acompanhar os que ficaram guardados no browser)
        PostRequest::query()->update(['status' => 'done']);
        $this->get(route('calendario'))->assertSee('data-pedidos-a-fazer=""  hidden', false);
    }

    public function test_post_pronto_aparece_destacado(): void
    {
        $post = Post::create(['title' => 'Backup vs DR', 'networks' => ['Instagram'], 'status' => Post::PENDING]);

        $this->actingAs($this->user)->get(route('painel', ['pronto' => $post->id]))
            ->assertSee('“Backup vs DR” está pronto para aprovar.', false);
    }
}
