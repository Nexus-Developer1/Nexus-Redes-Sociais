<?php

namespace Tests\Feature;

use App\Models\LigacaoMeta;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** "Ligar redes" (30 dez): um administrador liga o painel ao Facebook e ao Instagram com o login da Meta. */
class LigacoesTest extends TestCase
{
    use RefreshDatabase;

    private const SEGREDO = 'abcdef0123456789abcdef0123456789';

    private string $imagem = 'imagens-posts/teste-ligacoes.png';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.meta' => ['graph_version' => 'v23.0', 'page_id' => null, 'instagram_user_id' => null, 'page_token' => null]]);
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);
    }

    protected function tearDown(): void
    {
        File::delete(public_path($this->imagem));
        parent::tearDown();
    }

    private function fingirMeta(array $paginas): void
    {
        Http::fake(fn (Request $r) => match (true) {
            str_contains($r->url(), 'oauth/access_token') => Http::response(['access_token' => str_contains($r->url(), 'fb_exchange_token') ? 'LONGA' : 'CURTA']),
            str_contains($r->url(), 'me/accounts') => Http::response(['data' => $paginas]),
            str_contains($r->url(), '/photos') => Http::response(['id' => 'F1', 'post_id' => 'POST1']),
            default => Http::response(['error' => ['message' => 'inesperado']], 400),
        });
    }

    private static function pagina(string $id = '111', bool $instagram = true): array
    {
        return ['id' => $id, 'name' => 'Página '.$id, 'access_token' => 'CHAVE-'.$id]
            + ($instagram ? ['instagram_business_account' => ['id' => '9'.$id, 'username' => 'nexus'.$id]] : []);
    }

    /** Guarda a app e começa a ligação; devolve o "state" que foi para a Meta. */
    private function comecar(array $redes = ['facebook', 'instagram']): string
    {
        $this->post(route('ligacoes.app'), ['app_id' => '123456789', 'app_segredo' => self::SEGREDO])->assertRedirect(route('ligacoes'));
        $destino = $this->post(route('ligacoes.ligar'), ['redes' => $redes])->headers->get('Location');
        $this->assertStringStartsWith('https://www.facebook.com/v23.0/dialog/oauth?', $destino);
        parse_str((string) parse_url($destino, PHP_URL_QUERY), $dados);
        $this->assertSame('123456789', $dados['client_id']);
        $this->assertStringContainsString('instagram_content_publish', $dados['scope']);
        $this->assertStringEndsWith('/ligacoes/volta', $dados['redirect_uri']);
        $this->assertStringNotContainsString(self::SEGREDO, $destino);

        return $dados['state'];
    }

    public function test_liga_as_duas_redes_e_guarda_as_chaves_cifradas(): void
    {
        $this->fingirMeta([self::pagina()]);

        $this->get(route('ligacoes.volta', ['state' => $this->comecar(), 'code' => 'COD']))->assertRedirect(route('ligacoes'))->assertSessionHas('ok');

        $ligacao = LigacaoMeta::sole();
        $this->assertSame(['111', 'CHAVE-111', '9111', true, true],
            [$ligacao->pagina_id, $ligacao->pagina_chave, $ligacao->instagram_id, $ligacao->facebook, $ligacao->instagram]);
        $gravado = json_encode(DB::table('ligacoes_meta')->first());
        $this->assertStringNotContainsString('CHAVE-111', $gravado);
        $this->assertStringNotContainsString(self::SEGREDO, $gravado);
        $this->get(route('ligacoes'))->assertOk()->assertSee('@nexus111')->assertDontSee('CHAVE-111')->assertDontSee(self::SEGREDO);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'me/accounts') && $r->hasHeader('Authorization', 'Bearer LONGA'));
    }

    public function test_so_se_aceita_a_volta_de_quem_comecou_e_uma_so_vez(): void
    {
        $this->fingirMeta([self::pagina()]);
        $this->get(route('ligacoes.volta', ['state' => 'x', 'code' => 'COD']))->assertSessionHas('erro');
        $estado = $this->comecar();
        $this->get(route('ligacoes.volta', ['state' => 'outro', 'code' => 'COD']))->assertSessionHas('erro');
        $this->get(route('ligacoes.volta', ['state' => $estado, 'code' => 'COD']))->assertSessionHas('erro'); // já foi gasto

        Http::assertNothingSent();
        $this->assertFalse(LigacaoMeta::sole()->ligada());
    }

    public function test_com_varias_paginas_a_pessoa_escolhe(): void
    {
        $this->fingirMeta([self::pagina('111'), self::pagina('222')]);

        $this->get(route('ligacoes.volta', ['state' => $this->comecar(), 'code' => 'COD']));
        $this->assertFalse(LigacaoMeta::sole()->ligada());
        $this->assertStringNotContainsString('CHAVE-', json_encode(session()->all()));
        $this->get(route('ligacoes'))->assertSee('Qual é a página da NEXUS?')->assertSee('Página 222')->assertDontSee('CHAVE-222');

        $this->post(route('ligacoes.pagina'), ['pagina' => '333'])->assertSessionHas('erro');
        $this->post(route('ligacoes.pagina'), ['pagina' => '222'])->assertSessionHas('ok');
        $this->assertSame('222', LigacaoMeta::sole()->pagina_id);
    }

    public function test_pagina_sem_instagram_liga_so_o_facebook_e_explica(): void
    {
        $this->fingirMeta([self::pagina('111', false)]);

        $this->get(route('ligacoes.volta', ['state' => $this->comecar(), 'code' => 'COD']))->assertSessionHas('erro');

        $this->assertTrue(LigacaoMeta::sole()->facebook);
        $this->assertFalse(LigacaoMeta::sole()->instagram);
        $this->post(route('ligacoes.rede', 'instagram'), ['ligar' => 1])->assertStatus(409);
    }

    public function test_um_erro_de_rede_nao_mostra_o_segredo(): void
    {
        $estado = $this->comecar();
        Http::fake(fn () => throw new ConnectionException('cURL error 28 for https://graph.facebook.com/oauth/access_token?client_secret='.self::SEGREDO));

        $this->get(route('ligacoes.volta', ['state' => $estado, 'code' => 'COD']))->assertSessionHas('erro');

        $this->assertStringNotContainsString(self::SEGREDO, session('erro'));
    }

    public function test_publica_so_nas_redes_ligadas_com_a_conta_ligada(): void
    {
        $this->fingirMeta([self::pagina()]);
        $this->get(route('ligacoes.volta', ['state' => $this->comecar(['facebook']), 'code' => 'COD']));
        File::ensureDirectoryExists(public_path('imagens-posts'));
        File::put(public_path($this->imagem), 'png');
        $novo = fn (array $redes) => Post::create(['title' => 'Dica', 'caption' => 'Legenda', 'image_path' => $this->imagem, 'networks' => $redes,
            'scheduled_at' => now()->subMinute(), 'status' => Post::APPROVED]);
        $nasDuas = $novo(['Instagram', 'Facebook']);
        $soInstagram = $novo(['Instagram']);

        $this->artisan('post:publicar')->assertSuccessful();

        $this->assertSame(Post::PUBLISHED, $nasDuas->refresh()->status);
        $this->assertSame('POST1', $nasDuas->facebook_post_id);
        $this->assertNull($nasDuas->instagram_media_id);
        $this->assertStringContainsString('Não saiu em Instagram', $nasDuas->reviews()->first()->comment);
        $this->assertSame(Post::APPROVED, $soInstagram->refresh()->status); // sem nenhuma rede ligada, espera
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/111/photos') && $r->hasHeader('Authorization', 'Bearer CHAVE-111'));
    }

    public function test_desligar_as_contas_apaga_a_chave(): void
    {
        $this->fingirMeta([self::pagina()]);
        $this->get(route('ligacoes.volta', ['state' => $this->comecar(), 'code' => 'COD']));

        $this->post(route('ligacoes.desligar'))->assertSessionHas('ok');

        $this->assertNull(DB::table('ligacoes_meta')->value('pagina_chave'));
        $this->assertTrue(LigacaoMeta::sole()->temApp()); // a app fica, para ligar outra vez
    }

    public function test_mudar_de_app_pede_o_segredo_dela(): void
    {
        $this->comecar();

        $this->post(route('ligacoes.app'), ['app_id' => '123456789', 'configuracao_id' => '55555'])->assertSessionHasNoErrors();
        $this->assertSame(self::SEGREDO, LigacaoMeta::sole()->app_segredo);
        $this->assertStringContainsString('config_id=55555', $this->post(route('ligacoes.ligar'), ['redes' => ['facebook']])->headers->get('Location'));
        $this->post(route('ligacoes.app'), ['app_id' => '987654321'])->assertSessionHasErrors('app_segredo');
    }

    public function test_quem_nao_e_administrador_nao_entra(): void
    {
        $outro = User::factory()->create();
        $outro->forceFill(['is_admin' => false])->save();

        $this->actingAs($outro)->get(route('ligacoes'))->assertForbidden();
        $this->actingAs($outro)->post(route('ligacoes.ligar'), ['redes' => ['facebook']])->assertForbidden();
        $this->actingAs($outro)->get(route('painel'))->assertDontSee('Ligar redes');
    }
}
