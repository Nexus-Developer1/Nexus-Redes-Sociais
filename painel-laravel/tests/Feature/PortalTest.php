<?php

namespace Tests\Feature;

use App\Http\Controllers\EmailDecisionController;
use App\Models\Post;
use App\Models\User;
use App\Models\UtilizadorSuite;
use App\Notifications\PostParaAprovar;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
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
        // a mesma conta local (os posts e o histórico continuam dela), com o nome do portal; quem tem acesso é administrador
        $this->assertSame(1, User::count());
        $this->assertSame('Davide Fonseca', $antiga->fresh()->name);
        $this->assertTrue($antiga->fresh()->is_admin);
    }

    public function test_quem_tem_acesso_e_administrador_e_decide(): void
    {
        // Mesmo um acesso antigo com papel "editor" (17 dez: os papéis saíram) é administrador
        $p = $this->pessoa();
        DB::connection('suite')->table('acessos')->where('utilizador_id', $p->id)->update(['papel' => 'editor']);
        $post = Post::create(['title' => 'Para decidir', 'caption' => 'x', 'networks' => ['Instagram'], 'status' => 'pending',
            'scheduled_at' => now()->addDay(), 'image_path' => 'imagens-posts/teste.png']);

        $this->withSession($this->sessaoDoPortal($p))->get(route('painel'))->assertOk()->assertSee(route('posts.approve', $post), false);
        $this->assertTrue(User::firstWhere('email', 'dfonseca@nxs.pt')->is_admin);
        $this->withSession($this->sessaoDoPortal($p))->post(route('posts.approve', $post))->assertRedirect();
        $this->assertSame('approved', $post->fresh()->status);
    }

    /** 30 dez: ligar as contas das redes é só para os administradores do portal, e não para todos os que têm o painel. */
    public function test_um_tecnico_do_portal_nao_liga_as_redes(): void
    {
        $tecnico = $this->pessoa();
        $this->withSession($this->sessaoDoPortal($tecnico))->get(route('painel'))->assertOk()->assertDontSee(route('ligacoes'), false);
        $this->withSession($this->sessaoDoPortal($tecnico))->get(route('ligacoes'))->assertForbidden();
        $this->withSession($this->sessaoDoPortal($tecnico))->post(route('ligacoes.desligar'))->assertForbidden();
    }

    public function test_acesso_temporario_a_ligar_redes_acaba_sozinho_ou_tira_se(): void
    {
        $tecnico = $this->pessoa();
        $abrir = fn () => $this->withSession($this->sessaoDoPortal($tecnico))->get(route('ligacoes'));
        $abrir()->assertForbidden(); // cria a conta local

        $this->artisan('ligacoes:acesso', ['email' => 'dfonseca@nxs.pt', '--dias' => 2])->assertSuccessful();
        $abrir()->assertOk();
        $this->travel(3)->days();
        $abrir()->assertForbidden();

        $this->artisan('ligacoes:acesso', ['email' => 'dfonseca@nxs.pt'])->assertSuccessful();
        $abrir()->assertOk();
        $this->artisan('ligacoes:acesso', ['email' => 'dfonseca@nxs.pt', '--tirar' => true])->assertSuccessful();
        $abrir()->assertForbidden();
        $this->artisan('ligacoes:acesso', ['email' => 'ninguem@nxs.pt'])->assertFailed();
    }

    public function test_um_administrador_do_portal_ve_ligar_redes(): void
    {
        $admin = $this->pessoa(['nome' => 'Paulo', 'email' => 'paulo@nxs.pt', 'papel' => 'admin']);
        $this->withSession($this->sessaoDoPortal($admin))->get(route('painel'))->assertOk()->assertSee(route('ligacoes'), false);
        $this->withSession($this->sessaoDoPortal($admin))->get(route('ligacoes'))->assertOk()->assertSee('Ligar redes');
    }

    public function test_quem_perdeu_o_acesso_no_portal_ja_nao_decide_pelo_email_nem_o_recebe(): void
    {
        config(['painel.emails_ligados' => true, 'painel.emails_aprovacao' => []]);
        Notification::fake();
        $p = $this->pessoa();
        $this->withSession($this->sessaoDoPortal($p))->get(route('painel'))->assertOk(); // cria a conta local
        $local = User::firstWhere('email', 'dfonseca@nxs.pt');
        $post = Post::create(['title' => 'Para decidir', 'caption' => 'x', 'networks' => ['Instagram'], 'status' => 'pending',
            'scheduled_at' => now()->addDay(), 'image_path' => 'imagens-posts/teste.png']);
        $link = EmailDecisionController::link($post, $local, 'aprovar');

        // Tiram-lhe o acesso na Gestão do portal e não volta a abrir o painel
        DB::connection('suite')->table('acessos')->where('utilizador_id', $p->id)->delete();
        $this->get($link)->assertOk()->assertSee('já não tem acesso ao painel');
        $this->post($link)->assertOk()->assertSee('já não tem acesso ao painel');
        $this->assertSame('pending', $post->fresh()->status);
        PostParaAprovar::enviar($post);
        Notification::assertNotSentTo($local, PostParaAprovar::class);

        // Desativado no portal: também não
        DB::connection('suite')->table('acessos')->insert(['utilizador_id' => $p->id, 'aplicacao_id' => 1]);
        DB::connection('suite')->table('utilizadores')->where('id', $p->id)->update(['ativo' => false]);
        $this->get($link)->assertSee('já não tem acesso ao painel');

        // Ativo e com acesso: o link serve outra vez
        DB::connection('suite')->table('utilizadores')->where('id', $p->id)->update(['ativo' => true]);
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
