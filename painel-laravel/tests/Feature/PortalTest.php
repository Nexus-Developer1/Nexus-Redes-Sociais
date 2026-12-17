<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UtilizadorSuite;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Com o portal ligado, entra-se pelo portal da NEXUS e só quem tem o painel atribuído lá (config/portal.php). */
class PortalTest extends TestCase
{
    use RefreshDatabase;

    private string $baseSuite;

    protected function setUp(): void
    {
        parent::setUp();
        // A base da suite (utilizadores, aplicações e acessos), num SQLite à parte
        $this->baseSuite = tempnam(sys_get_temp_dir(), 'suite');
        config(['portal.ligado' => true, 'portal.url' => 'https://portal.teste/portal', 'portal.chave' => 'redes-sociais',
            'database.connections.suite' => ['driver' => 'sqlite', 'database' => $this->baseSuite, 'prefix' => '', 'foreign_key_constraints' => false]]);
        DB::purge('suite');
        $schema = Schema::connection('suite');
        $schema->create('utilizadores', function (Blueprint $t) {
            $t->id();
            $t->string('nome');
            $t->string('email');
            $t->string('password')->nullable();
            $t->string('papel')->default('tecnico');
            $t->boolean('ativo')->default(true);
            $t->timestamp('password_alterada_em')->nullable();
            $t->string('remember_token')->nullable();
            $t->timestamps();
        });
        $schema->create('aplicacoes', function (Blueprint $t) {
            $t->id();
            $t->string('chave');
            $t->boolean('activa')->default(true);
        });
        $schema->create('acessos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('utilizador_id');
            $t->unsignedBigInteger('aplicacao_id');
            $t->string('papel')->nullable();
        });
        DB::connection('suite')->table('aplicacoes')->insert([['id' => 1, 'chave' => 'redes-sociais', 'activa' => true], ['id' => 2, 'chave' => 'tempos', 'activa' => true]]);
    }

    protected function tearDown(): void
    {
        DB::disconnect('suite');
        @unlink($this->baseSuite);
        parent::tearDown();
    }

    private function pessoa(array $dados = [], ?int $aplicacao = 1): UtilizadorSuite
    {
        $p = new UtilizadorSuite;
        $p->forceFill($dados + ['nome' => 'Davide Fonseca', 'email' => 'DFonseca@nxs.pt', 'papel' => 'tecnico', 'ativo' => true])->save();
        if ($aplicacao) {
            DB::connection('suite')->table('acessos')->insert(['utilizador_id' => $p->id, 'aplicacao_id' => $aplicacao]);
        }

        return $p;
    }

    /** O que o portal grava na sessão partilhada quando a pessoa entra. */
    private function sessaoDoPortal(UtilizadorSuite $p, ?int $autenticadoEm = null): array
    {
        return [Auth::guard('web')->getName() => $p->id, 'autenticado_em' => $autenticadoEm ?? time()];
    }

    public function test_sem_sessao_do_portal_vai_ao_portal_e_nao_ha_login_proprio(): void
    {
        $this->get(route('painel'))->assertRedirect('https://portal.teste/portal');
        $this->get(route('login'))->assertRedirect('https://portal.teste/portal');
        $this->post(route('login'), ['email' => 'x@nxs.pt', 'password' => 'y'])->assertRedirect('https://portal.teste/portal');
    }

    public function test_quem_tem_acesso_entra_com_a_conta_local_do_mesmo_email(): void
    {
        $antiga = User::factory()->create(['email' => 'dfonseca@nxs.pt', 'name' => 'Nome antigo', 'is_admin' => true]);
        $p = $this->pessoa();

        $this->withSession($this->sessaoDoPortal($p))->get(route('painel'))->assertOk()
            ->assertSee('Davide Fonseca')
            ->assertSee('https://portal.teste/portal/sair', false)              // sair = sair da suite
            ->assertSee('class="lateral__marca" href="https://portal.teste/portal"', false); // o logótipo volta ao portal
        // a mesma conta local (os posts e o histórico continuam dela), com o nome e o "administrador" do portal
        $this->assertSame(1, User::count());
        $this->assertSame('Davide Fonseca', $antiga->fresh()->name);
        $this->assertFalse($antiga->fresh()->is_admin);
    }

    public function test_o_papel_vem_do_acesso_na_gestao_do_portal(): void
    {
        $p = $this->pessoa();
        $acesso = fn ($papel) => DB::connection('suite')->table('acessos')->where('utilizador_id', $p->id)->update(['papel' => $papel]);

        // sem papel (acessos de antes de 16 dez): aprovador, como até aqui
        $this->withSession($this->sessaoDoPortal($p))->get(route('painel'))->assertOk();
        $this->assertSame('aprovador', User::firstWhere('email', 'dfonseca@nxs.pt')->papel);

        // "Editor" na Gestão do portal: entra, mas não decide
        $acesso('editor');
        $post = \App\Models\Post::create(['title' => 'Para decidir', 'caption' => 'x', 'networks' => ['Instagram'], 'status' => 'pending',
            'scheduled_at' => now()->addDay(), 'image_path' => 'imagens-posts/teste.png']);
        $this->withSession($this->sessaoDoPortal($p))->get(route('painel'))->assertOk()
            ->assertSee('À espera de um aprovador')->assertDontSee(route('posts.approve', $post));
        $this->assertSame('editor', User::firstWhere('email', 'dfonseca@nxs.pt')->papel);
        $this->withSession($this->sessaoDoPortal($p))->post(route('posts.approve', $post))->assertForbidden();
        $this->assertSame('pending', $post->fresh()->status);

        // "Aprovador": volta a poder
        $acesso('aprovador');
        $this->withSession($this->sessaoDoPortal($p))->get(route('painel'))->assertSee(route('posts.approve', $post), false);
    }

    public function test_quem_passou_a_editor_no_portal_ja_nao_decide_pelo_email_nem_o_recebe(): void
    {
        config(['painel.emails_ligados' => true, 'painel.emails_aprovacao' => []]);
        \Illuminate\Support\Facades\Notification::fake();
        $p = $this->pessoa();
        $this->withSession($this->sessaoDoPortal($p))->get(route('painel'))->assertOk(); // conta local: aprovador
        $local = User::firstWhere('email', 'dfonseca@nxs.pt');
        $post = \App\Models\Post::create(['title' => 'Para decidir', 'caption' => 'x', 'networks' => ['Instagram'], 'status' => 'pending',
            'scheduled_at' => now()->addDay(), 'image_path' => 'imagens-posts/teste.png']);
        $link = \App\Http\Controllers\EmailDecisionController::link($post, $local, 'aprovar');

        // Passa a Editor na Gestão do portal e não volta a abrir o painel: a conta local ainda diz "aprovador"
        DB::connection('suite')->table('acessos')->where('utilizador_id', $p->id)->update(['papel' => 'editor']);
        $this->assertSame('aprovador', $local->fresh()->papel);

        $this->get($link)->assertOk()->assertSee('já não pode aprovar posts');
        $this->post($link)->assertOk()->assertSee('já não pode aprovar posts');
        $this->assertSame('pending', $post->fresh()->status);

        \App\Notifications\PostParaAprovar::enviar($post);
        \Illuminate\Support\Facades\Notification::assertNotSentTo($local, \App\Notifications\PostParaAprovar::class);

        // Sem acesso nenhum ao painel no portal: também não
        DB::connection('suite')->table('acessos')->where('utilizador_id', $p->id)->delete();
        $this->get($link)->assertSee('já não pode aprovar posts');

        // De volta a Aprovador: o link serve outra vez
        DB::connection('suite')->table('acessos')->insert(['utilizador_id' => $p->id, 'aplicacao_id' => 1, 'papel' => 'aprovador']);
        $this->post($link)->assertOk();
        $this->assertSame('approved', $post->fresh()->status);
    }

    public function test_primeira_vez_cria_a_conta_local(): void
    {
        $p = $this->pessoa(['nome' => 'Ana Admin', 'email' => 'ana@nxs.pt', 'papel' => 'admin']);

        $this->withSession($this->sessaoDoPortal($p))->get(route('painel'))->assertOk();
        $ana = User::firstWhere('email', 'ana@nxs.pt');
        $this->assertSame('Ana Admin', $ana->name);
        $this->assertTrue($ana->is_admin);
        // os acessos dão-se no portal
        $this->withSession($this->sessaoDoPortal($p))->get(route('users.index'))->assertRedirect('https://portal.teste/portal/gestao/utilizadores');
        $this->withSession($this->sessaoDoPortal($p))->get(route('conta'))->assertRedirect('https://portal.teste/portal'); // a conta é a do portal
        $this->withSession($this->sessaoDoPortal($p))->get(route('painel'))->assertSee('<span class="lateral__quem">', false)->assertDontSee('href="'.route('conta').'"', false);
        $this->withSession($this->sessaoDoPortal($p))->post(route('conta.password'), [])->assertForbidden();
    }

    public function test_sem_acesso_desativado_ou_cliente_nao_entra(): void
    {
        $semAcesso = $this->pessoa(['email' => 'a@nxs.pt'], 2);                       // só tem o Suporte
        $desativado = $this->pessoa(['email' => 'b@nxs.pt', 'ativo' => false]);
        $cliente = $this->pessoa(['email' => 'c@nxs.pt', 'papel' => 'cliente']);

        foreach ([$semAcesso, $desativado, $cliente] as $p) {
            $this->withSession($this->sessaoDoPortal($p))->get(route('painel'))->assertRedirect('https://portal.teste/portal');
        }
        $this->assertSame(0, User::count());
    }

    public function test_sessao_de_antes_de_mudar_a_palavra_passe_nao_serve(): void
    {
        $p = $this->pessoa(['password_alterada_em' => now()]);

        $this->withSession($this->sessaoDoPortal($p, now()->subHour()->timestamp))->get(route('painel'))
            ->assertRedirect('https://portal.teste/portal');
        $this->withSession($this->sessaoDoPortal($p, now()->addSecond()->timestamp))->get(route('painel'))->assertOk();
    }

    public function test_com_o_portal_desligado_vale_o_login_do_painel(): void
    {
        config(['portal.ligado' => false]);
        $this->get(route('painel'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk();
    }
}
