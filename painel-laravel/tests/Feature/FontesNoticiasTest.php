<?php

namespace Tests\Feature;

use App\Models\FonteNoticia;
use App\Models\NoticiaIa;
use App\Models\User;
use App\Services\NoticiasIa;
use App\Support\EnderecoPublico;
use App\Support\Idioma;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Só notícias em português ou inglês, e fontes acrescentadas no painel (17 dez). */
class FontesNoticiasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-17 08:00'));
        config(['ia.fontes_noticias' => ['Blog RSS' => 'https://rss.teste/feed'], 'ia.fontes_parceiros' => [], 'ia.fontes_ciber' => []]);
        // sem DNS nos testes: "interno.teste" aponta para a rede interna, o resto para a internet
        EnderecoPublico::$resolver = fn (string $host) => $host === 'interno.teste' ? ['10.0.0.5'] : ['93.184.216.34'];
    }

    protected function tearDown(): void
    {
        EnderecoPublico::$resolver = null;
        parent::tearDown();
    }

    private static function rss(array $itens): string
    {
        $xml = '<?xml version="1.0"?><rss version="2.0"><channel><title>Feed</title>';
        foreach ($itens as $i => [$titulo, $descricao]) {
            $xml .= '<item><title>'.$titulo.'</title><link>https://exemplo.teste/n'.$i.'</link><description>'.$descricao.'</description>'
                .'<pubDate>Tue, 16 Dec 2026 10:00:00 +0000</pubDate></item>';
        }

        return $xml.'</channel></rss>';
    }

    public function test_so_entram_noticias_em_portugues_ou_ingles(): void
    {
        $feed = self::rss([
            ['VMware Cloud Foundation 9.1.2 の一般提供（GA）を開始', '本ブログ記事は、VMware Cloud Foundation (VCF) の新機能'],
            ['Simplifier le stockage partagé et la haute disponibilité pour Kubernetes', 'Découvrez comment DataCore simplifie le stockage avec une solution pour les clusters et des volumes.'],
            ['Come ridurre l’impatto dei ritardi legati all’hardware di storage', 'Le aziende che dipendono dallo storage per i carichi di lavoro della produzione.'],
            ['Simplifying shared storage and high availability for Kubernetes', 'Learn how to keep your clusters running with the new release.'],
            ['NVIDIA lança nova GPU para centros de dados', 'A nova placa é mais rápida e gasta menos energia do que a anterior.'],
            ['Die Hard: why backups still fail', ''],
        ]);

        $outra = 0;
        $titulos = array_column(NoticiasIa::lerFeed($feed, 10, $outra), 'titulo');

        $this->assertSame(['Simplifying shared storage and high availability for Kubernetes', 'NVIDIA lança nova GPU para centros de dados',
            'Die Hard: why backups still fail'], $titulos);
        $this->assertSame(3, $outra);
        $this->assertTrue(Idioma::portuguesOuIngles('Microsoft Patch Tuesday'));
        $this->assertFalse(Idioma::portuguesOuIngles('Was ist neu in der Version und wie funktioniert die Installation'));
    }

    public function test_adicionar_uma_fonte_pelo_site_encontra_o_feed_e_o_agente_passa_a_le_la(): void
    {
        $user = User::factory()->create();
        Http::fake(fn (Request $r) => match ($r->url()) {
            'https://exemplo.teste' => Http::response('<html><head><link rel="alternate" type="application/rss+xml" title="Notícias" href="/noticias.xml"></head><body>Olá</body></html>'),
            'https://exemplo.teste/noticias.xml' => Http::response(self::rss([['Nova versão do servidor já está disponível', 'Mais rápido e mais seguro.']])),
            default => Http::response('', 404),
        });

        $this->actingAs($user)->post(route('noticias.fontes.store'), ['ver' => 'noticias', 'nome' => 'Exemplo', 'url' => 'exemplo.teste'])
            ->assertRedirect(route('noticias', ['ver' => 'noticias']))->assertSessionHas('ok');

        $fonte = FonteNoticia::sole();
        $this->assertSame([NoticiaIa::IA, 'https://exemplo.teste/noticias.xml', $user->id], [$fonte->vertente, $fonte->url, $fonte->user_id]);
        $this->actingAs($user)->get(route('noticias', ['ver' => 'noticias']))->assertOk()
            ->assertSee('+ Adicionar')->assertSee('Exemplo')->assertSee(route('noticias.fontes.destroy', $fonte), false);
        // só na vertente onde foi acrescentada
        $this->actingAs($user)->get(route('noticias', ['ver' => 'ciber']))->assertOk()->assertDontSee('Exemplo');

        // a recolha lê-a (a do config também, que aqui falha)
        $resultado = app(NoticiasIa::class)->recolher();
        $this->assertSame(1, $resultado['novas']);
        $this->assertSame(['Exemplo'], NoticiaIa::pluck('fonte')->all());

        // tirar a fonte tira as notícias dela
        $this->actingAs($user)->delete(route('noticias.fontes.destroy', $fonte))->assertRedirect(route('noticias', ['ver' => 'noticias']));
        $this->assertSame(0, FonteNoticia::count());
        $this->assertSame(0, NoticiaIa::count());
    }

    public function test_enderecos_da_rede_interna_e_sites_sem_feed_sao_recusados(): void
    {
        $user = User::factory()->create();
        Http::fake(fn (Request $r) => match ($r->url()) {
            'https://salta.teste/feed' => Http::response('', 302, ['Location' => 'http://127.0.0.1/feed']),
            'https://semfeed.teste' => Http::response('<html><body>Sem feed</body></html>'),
            'https://japao.teste/feed' => Http::response(self::rss([['VCFメモリ階層化（Memory Tiering）', '本ブログ記事は']])),
            default => Http::response('', 404),
        });
        $erro = function (array $dados, string $campo, string $texto) use ($user) {
            $this->actingAs($user)->from(route('noticias', ['ver' => 'noticias']))
                ->post(route('noticias.fontes.store'), $dados + ['ver' => 'noticias', 'nome' => 'Nova'])
                ->assertSessionHasErrorsIn('fonte', [$campo]);
            $this->assertStringContainsString($texto, session('errors')->getBag('fonte')->first($campo));
        };

        $erro(['url' => 'http://192.168.1.10/feed'], 'url', 'rede interna');
        $erro(['url' => 'https://interno.teste/feed'], 'url', 'rede interna');
        $erro(['url' => 'https://salta.teste/feed'], 'url', 'rede interna'); // redirecionamento para dentro
        $erro(['url' => 'https://exemplo.teste:8080/feed'], 'url', 'portas');
        $erro(['url' => 'ftp://exemplo.teste/feed'], 'url', 'http');
        $erro(['url' => 'https://semfeed.teste'], 'url', 'Não encontrei');
        $erro(['url' => 'https://japao.teste/feed'], 'url', 'português nem em inglês');
        $erro(['url' => 'https://exemplo.teste/feed', 'nome' => 'blog rss'], 'nome', 'Já há');

        $this->assertSame(0, FonteNoticia::count());
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '127.0.0.1') || str_contains($r->url(), '192.168.') || str_contains($r->url(), 'interno.teste'));
        // a janela volta a abrir com o erro
        $this->actingAs($user)->from(route('noticias', ['ver' => 'noticias']))->followingRedirects()
            ->post(route('noticias.fontes.store'), ['ver' => 'noticias', 'nome' => 'Blog RSS', 'url' => 'https://exemplo.teste/feed'])
            ->assertSee('id="dlg-fonte" aria-labelledby="dlg-fonte-titulo"  data-abrir-ao-carregar', false)->assertSee('Já há uma fonte com este nome.');
    }

    public function test_site_demasiado_grande_ou_que_nao_responde_da_um_aviso(): void
    {
        $user = User::factory()->create();
        $dados = ['ver' => array_key_first(\App\Http\Controllers\NoticiasIaController::VERTENTES), 'nome' => 'Enorme'];

        // a descarga pára ao passar do limite (o Http::fake não usa o "sink": prova-se à parte, e a mensagem como chega do pedido)
        $sink = EnderecoPublico::comLimite(10);
        $this->assertSame(10, $sink->write('0123456789'));
        $grande = null;
        try {
            $sink->write('x');
        } catch (\RuntimeException $e) {
            $grande = $e->getMessage();
        }
        $this->assertNotNull($grande);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException($grande));
        $this->actingAs($user)->post(route('noticias.fontes.store'), $dados + ['url' => 'https://enorme.teste'])
            ->assertSessionHasErrors(['url' => 'A resposta deste site é demasiado grande.'], null, 'fonte');

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));
        $this->actingAs($user)->post(route('noticias.fontes.store'), $dados + ['url' => 'https://lento.teste'])
            ->assertSessionHasErrors(['url' => 'Não consegui ligar a este site (não respondeu a tempo). Tente mais tarde.'], null, 'fonte');
    }
}
