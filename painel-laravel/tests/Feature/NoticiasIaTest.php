<?php

namespace Tests\Feature;

use App\Console\Commands\NoticiasIaCommand;
use App\Models\NoticiaIa;
use App\Models\ResumoIa;
use App\Models\User;
use App\Services\NoticiasIa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** Página "Notícias de IA": o agente recolhe os feeds e a IA faz o resumo. */
class NoticiasIaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-11-26 08:00'));
        Sleep::fake(); // as pausas entre os pedidos à IA
        config(['ia.chave' => 'chave-de-teste', 'ia.endereco' => 'https://ia.teste/v1',
            'ia.fontes_noticias' => ['Blog RSS' => 'https://rss.teste/feed', 'Blog Atom' => 'https://atom.teste/feed', 'Em baixo' => 'https://falha.teste/feed'],
            'ia.fontes_parceiros' => [], 'ia.fontes_ciber' => []]);
    }

    public function test_tenho_interesse_e_nao_tenho_interesse_em_cada_noticia(): void
    {
        $user = User::factory()->create(['name' => 'Ana']);
        $boa = NoticiaIa::create(['fonte' => 'Blog RSS', 'titulo' => 'Modelo novo para empresas', 'link' => 'https://rss.teste/a',
            'publicada_em' => now()->subDay(), 'vertente' => NoticiaIa::IA]);
        $ma = NoticiaIa::create(['fonte' => 'Blog RSS', 'titulo' => 'Polémica nas redes', 'link' => 'https://rss.teste/b',
            'publicada_em' => now()->subDay(), 'vertente' => NoticiaIa::IA]);
        $lista = route('noticias', ['ver' => 'noticias']);

        $this->actingAs($user)->get($lista)->assertOk()->assertSee('Tenho interesse')->assertSee('Não tenho interesse');

        // marca e volta à mesma notícia na lista
        $this->from($lista)->post(route('noticias.interesse', $boa), ['interesse' => 'sim'])
            ->assertRedirect($lista.'#noticia-'.$boa->id);
        $this->post(route('noticias.interesse', $ma), ['interesse' => 'nao']);
        $this->assertTrue($boa->fresh()->interesse);
        $this->assertSame($user->id, $boa->fresh()->interesse_por);
        $this->assertFalse($ma->fresh()->interesse);

        $this->get($lista)->assertSee('noticia-cartao--sem-interesse', false)->assertSee('Marcada com interesse por Ana', false);
        // filtros
        $this->get(route('noticias', ['ver' => 'noticias', 'interesse' => 'sim']))
            ->assertSee('Modelo novo para empresas')->assertDontSee('Polémica nas redes');
        $this->get(route('noticias', ['ver' => 'noticias', 'interesse' => 'nao']))
            ->assertSee('Polémica nas redes')->assertDontSee('Modelo novo para empresas');

        // carregar outra vez no mesmo tira a marca; o outro botão troca-a
        $this->post(route('noticias.interesse', $boa), ['interesse' => 'sim']);
        $this->assertNull($boa->fresh()->interesse);
        $this->assertNull($boa->fresh()->interesse_por);
        $this->post(route('noticias.interesse', $ma), ['interesse' => 'sim']);
        $this->assertTrue($ma->fresh()->interesse);

        $this->post(route('noticias.interesse', $ma), ['interesse' => 'talvez'])->assertSessionHasErrors('interesse');
        auth()->logout();
        $this->post(route('noticias.interesse', $boa), ['interesse' => 'sim'])->assertRedirect();
        $this->assertNull($boa->fresh()->interesse); // sem sessão não marca
    }

    public function test_noticias_dos_parceiros_no_separador_proprio_e_fora_do_resumo(): void
    {
        config(['ia.fontes_parceiros' => ['AMD' => 'https://amd.teste/rss', 'Intel' => 'https://news.google.com/rss/search?q=site:intel.com']]);
        $google = '<?xml version="1.0"?><rss version="2.0"><channel><title>Google News</title>'
            .'<item><title>Intel lança novo Xeon - Intel</title><link>https://news.google.com/rss/articles/abc</link>'
            .'<description>&lt;a href="x"&gt;Intel lança novo Xeon&lt;/a&gt; Intel</description><source url="https://intel.com">Intel</source><pubDate>Fri, 06 Nov 2026 10:00:00 GMT</pubDate></item>'
            .'</channel></rss>';
        $amd = '<?xml version="1.0"?><rss version="2.0"><channel><title>AMD</title>'
            .'<item><title>AMD anuncia EPYC</title><link>https://amd.teste/epyc</link><pubDate>Mon, 09 Nov 2026 10:00:00 +0000</pubDate></item>'
            .'</channel></rss>';
        $this->fingirFeedsEIa(['titulo' => 'Semana de modelos novos', 'introducao' => 'Muito movimento.',
            'destaques' => [['titulo' => 'Modelo novo', 'resumo' => 'Foi lançado.', 'noticias' => [1]]],
            'para_a_nexus' => 'Mais procura de GPUs.', 'ideias_posts' => ['GPUs para IA nas empresas']]);
        Http::fake(['amd.teste/*' => Http::response($amd), 'news.google.com/*' => Http::response($google)]);

        $this->artisan('ia:noticias')->assertSuccessful();

        // parceiros: até 30 dias (as de 6 e 9 nov entram; numa fonte de IA ficavam de fora) e sem o " - Intel" do Google
        $this->assertSame(2, NoticiaIa::where('vertente', NoticiaIa::PARCEIROS)->count());
        $intel = NoticiaIa::where('fonte', 'Intel')->first();
        $this->assertSame('Intel lança novo Xeon', $intel->titulo);
        $this->assertNull($intel->descricao);
        // cada vertente tem o seu resumo: o da IA só com as notícias de IA, o dos parceiros só com as deles
        $this->assertSame(NoticiaIa::where('vertente', NoticiaIa::IA)->count(), ResumoIa::daVertente('ia')->first()->n_noticias);
        $this->assertSame(2, ResumoIa::daVertente('parceiros')->first()->n_noticias);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'ia.teste') && str_contains($r->body(), 'EPYC')
            && str_contains($r['messages'][0]['content'], 'sobre inteligência artificial'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'ia.teste') && str_contains($r->body(), 'EPYC')
            && str_contains($r['messages'][0]['content'], 'marcas parceiras'));

        $user = User::factory()->create();
        // a vertente da IA não mostra os parceiros; a dos parceiros tem o seu resumo e a sua lista
        $this->actingAs($user)->get(route('noticias', ['ver' => 'resumo']))->assertOk()->assertDontSee('class="vertentes"', false)
            ->assertSee('Ver todos os resumos anteriores')->assertSee('class="segmento"', false)->assertDontSee('AMD anuncia EPYC');
        $this->actingAs($user)->get(route('noticias', ['ver' => 'parceiros-resumo']))->assertOk()->assertSee('Modelo novo')
            ->assertSee('notícias dos parceiros tecnológicos', false);
        $this->actingAs($user)->get(route('noticias', ['ver' => 'parceiros']))->assertOk()
            ->assertSee('AMD anuncia EPYC')->assertSee('Intel lança novo Xeon')->assertSee('nosso parceiro AMD', false);
        $this->actingAs($user)->get(route('noticias', ['ver' => 'parceiros', 'fonte' => 'AMD']))->assertOk()
            ->assertSee('AMD anuncia EPYC')->assertDontSee('Intel lança novo Xeon');
        // no separador das notícias de IA não aparecem
        $this->actingAs($user)->get(route('noticias', ['ver' => 'noticias']))->assertOk()->assertDontSee('AMD anuncia EPYC');
    }

    public function test_noticias_de_ciberseguranca_na_vertente_propria_e_fora_do_resumo(): void
    {
        config(['ia.fontes_ciber' => ['BleepingComputer' => 'https://ciber.teste/feed']]);
        $ciber = '<?xml version="1.0"?><rss version="2.0"><channel><title>Ciber</title>'
            .'<item><title>Ransomware ataca hospitais</title><link>https://ciber.teste/ransomware</link><description>Nova vaga.</description><pubDate>Wed, 25 Nov 2026 10:00:00 +0000</pubDate></item>'
            .'<item><title>Ataque antigo</title><link>https://ciber.teste/velho</link><pubDate>Mon, 02 Nov 2026 10:00:00 +0000</pubDate></item>'
            .'</channel></rss>';
        $this->fingirFeedsEIa(['titulo' => 'Semana', 'introducao' => 'Muito movimento.',
            'destaques' => [['titulo' => 'Modelo novo', 'resumo' => 'Foi lançado.', 'noticias' => [1]]],
            'para_a_nexus' => 'Mais procura.', 'ideias_posts' => []]);
        Http::fake(['ciber.teste/*' => Http::response($ciber)]);

        $this->artisan('ia:noticias')->assertSuccessful();

        // só a recente (10 dias), na vertente da cibersegurança, e fora do resumo da IA
        $this->assertSame(['Ransomware ataca hospitais'], NoticiaIa::where('vertente', NoticiaIa::CIBER)->pluck('titulo')->all());
        $this->assertSame(NoticiaIa::where('vertente', NoticiaIa::IA)->count(), ResumoIa::daVertente('ia')->first()->n_noticias);
        $this->assertSame(1, ResumoIa::daVertente('ciber')->first()->n_noticias);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'ia.teste') && str_contains($r->body(), 'Ransomware')
            && str_contains($r['messages'][0]['content'], 'sobre inteligência artificial'));

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('noticias', ['ver' => 'ciber']))->assertOk()
            ->assertSee('Cibersegurança')->assertSee('Ransomware ataca hospitais')->assertSee('Post de cibersegurança para empresas', false);
        $this->actingAs($user)->get(route('noticias', ['ver' => 'ciber', 'fonte' => 'BleepingComputer']))->assertOk()->assertSee('Ransomware ataca hospitais');
        $this->actingAs($user)->get(route('noticias', ['ver' => 'noticias']))->assertOk()->assertDontSee('Ransomware ataca hospitais');
        $this->actingAs($user)->get(route('noticias', ['ver' => 'parceiros']))->assertOk()->assertDontSee('Ransomware ataca hospitais');
    }

    public function test_resumo_da_ciberseguranca_por_ordem_de_perigo(): void
    {
        config(['ia.fontes_noticias' => [], 'ia.fontes_ciber' => ['BleepingComputer' => 'https://ciber.teste/feed']]);
        $ciber = '<?xml version="1.0"?><rss version="2.0"><channel><title>Ciber</title>'
            .'<item><title>Falha no VPN explorada</title><link>https://ciber.teste/vpn</link><pubDate>Wed, 25 Nov 2026 10:00:00 +0000</pubDate></item>'
            .'<item><title>Relatório anual de phishing</title><link>https://ciber.teste/phishing</link><pubDate>Wed, 25 Nov 2026 09:00:00 +0000</pubDate></item>'
            .'</channel></rss>';
        // a IA devolve-os fora de ordem e com o nível escrito à maneira dela
        $resumo = ['titulo' => 'Semana agitada', 'introducao' => 'Duas notícias.', 'para_a_nexus' => 'Rever as VPN.', 'ideias_posts' => [],
            'destaques' => [
                ['titulo' => 'Phishing em alta', 'resumo' => 'Mais ataques.', 'nivel' => 'Baixa', 'noticias' => [2]],
                ['titulo' => 'VPN atacada', 'resumo' => 'Falha explorada.', 'nivel' => 'Crítico', 'acao' => 'Atualizar a VPN hoje.', 'noticias' => [1]],
                ['titulo' => 'Sem nível', 'resumo' => 'Outra.', 'noticias' => []],
            ]];
        Http::fake(['ciber.teste/*' => Http::response($ciber),
            'ia.teste/*' => Http::response(['choices' => [['message' => ['content' => json_encode($resumo)]]]])]);

        $this->artisan('ia:noticias')->assertSuccessful();

        $c = ResumoIa::daVertente('ciber')->firstOrFail()->conteudo;
        $this->assertSame(['VPN atacada', 'Sem nível', 'Phishing em alta'], array_column($c['destaques'], 'titulo'));
        $this->assertSame(['critico', 'medio', 'baixo'], array_column($c['destaques'], 'nivel'));
        $this->assertSame('Atualizar a VPN hoje.', $c['destaques'][0]['acao']);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'ia.teste') && str_contains($r['messages'][0]['content'], '"critico"')
            && $r['max_tokens'] === 980); // cabe no limite de tokens por minuto da IA
        // fora da cibersegurança não há "crítico" nem "o que fazer"
        $this->assertSame('alto', \App\Services\Ia\ResumoNoticias::nivel('critico', false));

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('noticias', ['ver' => 'ciber-resumo']))->assertOk()
            ->assertSeeInOrder(['por ordem de perigo', 'Perigo crítico', 'VPN atacada', 'O que fazer', 'Atualizar a VPN hoje.', 'Perigo médio', 'Perigo baixo', 'Phishing em alta']);
        $this->actingAs($user)->get(route('noticias', ['ver' => 'ciber-anteriores']))->assertOk()->assertSee('Semana agitada')->assertSee('Todos os resumos');
        // do resumo vai-se às notícias que lá entraram, e do nível de uma notícia volta-se ao resumo
        $this->actingAs($user)->get(route('noticias', ['ver' => 'ciber-resumo']))->assertSee('Ver as notícias do resumo')
            ->assertSee(route('noticias', ['ver' => 'ciber', 'destaque' => 1]));
        $this->actingAs($user)->get(route('noticias', ['ver' => 'ciber']))
            ->assertSee('class="nivel nivel--critico" href="'.route('noticias', ['ver' => 'ciber-resumo']).'"', false);
        // na lista, as notícias do último resumo levam o nível; "Em destaque no resumo" mostra só essas
        $this->actingAs($user)->get(route('noticias', ['ver' => 'ciber']))->assertOk()
            ->assertSeeInOrder(['Falha no VPN explorada', 'Perigo crítico', 'Relatório anual de phishing', 'Perigo baixo'])->assertSee('Em destaque no resumo');
        $this->actingAs($user)->get(route('noticias', ['ver' => 'ciber', 'destaque' => 1]))->assertOk()
            ->assertSee('Falha no VPN explorada')->assertSee('as do último resumo');
        // a vertente da IA continua sem resumo (não há notícias de IA)
        $this->actingAs($user)->get(route('noticias', ['ver' => 'resumo']))->assertOk()->assertSee('Ainda não há nenhum resumo')->assertDontSee('VPN atacada');
        // o Geral (a página que abre por defeito) só tem as notícias, também com o nível do último resumo
        $this->actingAs($user)->get(route('noticias'))->assertOk()
            ->assertSeeInOrder(['Falha no VPN explorada', 'Perigo crítico'])->assertDontSee('Resumos anteriores')
            ->assertSee(route('noticias', ['ver' => 'ciber']), false);
    }

    public function test_geral_so_tem_todas_as_noticias_e_as_vertentes_sao_filtros(): void
    {
        NoticiaIa::create(['fonte' => 'Blog RSS', 'titulo' => 'Modelo novo de IA', 'link' => 'https://ia.teste/1', 'vertente' => NoticiaIa::IA, 'publicada_em' => now()]);
        NoticiaIa::create(['fonte' => 'BleepingComputer', 'titulo' => 'Ransomware ataca hospitais', 'link' => 'https://ciber.teste/1', 'vertente' => NoticiaIa::CIBER, 'publicada_em' => now()]);
        ResumoIa::create(['vertente' => NoticiaIa::CIBER, 'inicio' => now()->subDays(3), 'fim' => now(), 'n_noticias' => 1, 'modelo' => 'teste',
            'conteudo' => ['titulo' => 'Semana agitada', 'introducao' => 'X.', 'destaques' => [], 'para_a_nexus' => '', 'ideias_posts' => []]]);
        $user = User::factory()->create();

        // Geral › Notícias: as das três vertentes, cada uma com a etiqueta da vertente; à direita, as vertentes como filtro
        $this->actingAs($user)->get(route('noticias', ['ver' => 'todas']))->assertOk()
            ->assertSee('Modelo novo de IA')->assertSee('Ransomware ataca hospitais')
            ->assertSee('class="geral-etiqueta" href="'.route('noticias', ['ver' => 'ciber']).'"', false)->assertSee('Vertentes')
            ->assertSee('Post de cibersegurança para empresas', false)          // o pedido do post segue a vertente da notícia
            ->assertSee(route('noticias', ['ver' => 'ciber']), false)            // à direita, Cibersegurança abre as notícias dela
            ->assertDontSee('class="vertentes"', false);         // já não há barra de botões em cima
        // a procura e o interesse ficam ao escolher a vertente
        $this->actingAs($user)->get(route('noticias', ['ver' => 'todas', 'q' => 'Ransomware']))->assertOk()
            ->assertSee('Ransomware ataca hospitais')->assertDontSee('Modelo novo de IA')
            ->assertSee(route('noticias', ['ver' => 'ciber', 'q' => 'Ransomware']));
        // numa vertente, "Geral" volta às notícias todas
        $this->actingAs($user)->get(route('noticias', ['ver' => 'ciber']))->assertOk()
            ->assertSeeInOrder(['<h3>Vertentes</h3>', 'Fontes', '+ Adicionar'], false)   // "Vertentes" fica e as fontes abrem por baixo
            ->assertSee('href="'.route('noticias').'"', false)->assertDontSee('Modelo novo de IA');
        // a caixa "Vertentes" está também no Resumo e nos Resumos anteriores, e mudar de vertente mantém o separador
        $this->actingAs($user)->get(route('noticias', ['ver' => 'ciber-resumo']))->assertOk()->assertSee('<h3>Vertentes</h3>', false)
            ->assertSee(route('noticias', ['ver' => 'parceiros-resumo']), false)->assertSee(route('noticias', ['ver' => 'resumo']), false);
        $this->actingAs($user)->get(route('noticias', ['ver' => 'ciber-anteriores']))->assertOk()->assertSee('<h3>Vertentes</h3>', false)
            ->assertSee(route('noticias', ['ver' => 'anteriores']), false)->assertSee('Semana agitada');
        // o Geral é o que abre por defeito: só as notícias, sem separadores nem resumo (links antigos ?ver=geral também)
        foreach ([route('noticias'), route('noticias', ['ver' => 'geral'])] as $url) {
            $this->actingAs($user)->get($url)->assertOk()->assertSee('Modelo novo de IA')->assertSee('Ransomware ataca hospitais')
                ->assertDontSee('Resumos anteriores')->assertDontSee('Semana agitada');
        }
    }

    private function rss(): string
    {
        return '<?xml version="1.0"?><rss version="2.0"><channel><title>Blog</title>'
            .'<item><title>Novo modelo &amp; GPUs</title><link>https://rss.teste/a</link><description><![CDATA[<p>Lançado <b>hoje</b>.</p>]]></description><pubDate>Wed, 25 Nov 2026 10:00:00 +0000</pubDate></item>'
            .'<item><title>Ligação perigosa</title><link>javascript:alert(1)</link><pubDate>Wed, 25 Nov 2026 09:00:00 +0000</pubDate></item>'
            .'<item><title>Notícia antiga</title><link>https://rss.teste/velha</link><pubDate>Mon, 02 Nov 2026 10:00:00 +0000</pubDate></item>'
            .'</channel></rss>';
    }

    private function atom(): string
    {
        return '<?xml version="1.0"?><feed xmlns="http://www.w3.org/2005/Atom"><title>Atom</title>'
            .'<entry><title>Agentes nas empresas</title><link rel="alternate" href="https://atom.teste/b"/><summary>Resumo &lt;i&gt;curto&lt;/i&gt;</summary><updated>2026-11-24T12:00:00Z</updated></entry>'
            .'</feed>';
    }

    private function fingirFeedsEIa(array $resumo): void
    {
        Http::fake([
            'rss.teste/*' => Http::response($this->rss()),
            'atom.teste/*' => Http::response($this->atom()),
            'falha.teste/*' => Http::response('', 503),
            'ia.teste/*' => Http::response(['choices' => [['message' => ['content' => json_encode($resumo)]]]]),
        ]);
    }

    public function test_nao_traz_noticias_do_mesmo_tema_de_uma_sem_interesse_e_tira_as_do_resumo(): void
    {
        // marcada "Não tenho interesse" antes: a mesma história noutro site não volta a entrar
        NoticiaIa::forceCreate(['fonte' => 'Outro site', 'titulo' => 'US Government Agencies Hit by AI-Driven NemesIIS Attacks',
            'link' => 'https://outro.teste/x', 'vertente' => NoticiaIa::IA, 'publicada_em' => now()->subDay(),
            'interesse' => false, 'interesse_em' => now()->subDay()]);
        $feed = '<?xml version="1.0"?><rss version="2.0"><channel><title>Blog</title>'
            .'<item><title>US Government Servers Hacked via NemesIIS Flaw in AI-Driven Attacks</title><link>https://rss.teste/nemesiis</link><pubDate>Wed, 25 Nov 2026 10:00:00 +0000</pubDate></item>'
            .'<item><title>Barnes &amp; Noble discloses data breach exposing customer info</title><link>https://rss.teste/bn</link><pubDate>Wed, 25 Nov 2026 09:00:00 +0000</pubDate></item>'
            .'</channel></rss>';
        Http::fake(['rss.teste/*' => Http::response($feed), 'atom.teste/*' => Http::response($this->atom()), 'falha.teste/*' => Http::response('', 503)]);

        $r = app(NoticiasIa::class)->recolher();

        $this->assertSame(1, $r['sem_interesse']);
        $this->assertFalse(NoticiaIa::where('link', 'https://rss.teste/nemesiis')->exists()); // mesmo tema: fica de fora
        $this->assertTrue(NoticiaIa::where('link', 'https://rss.teste/bn')->exists());        // outro tema: entra
        $this->assertTrue(NoticiaIa::where('link', 'https://atom.teste/b')->exists());

        // a sem interesse também não vai ao resumo da IA
        $pedidos = [];
        Http::fake(['ia.teste/*' => function ($pedido) use (&$pedidos) {
            $pedidos[] = $pedido->body();

            return Http::response(['choices' => [['message' => ['content' => json_encode(['titulo' => 'T', 'introducao' => 'I',
                'destaques' => [], 'para_a_nexus' => 'N', 'ideias_posts' => []])]]]]);
        }]);
        try {
            app(NoticiasIa::class)->resumir(NoticiaIa::IA);
        } catch (\RuntimeException) {
            // a resposta de teste não traz destaques: só interessa o que foi pedido à IA
        }
        $this->assertNotEmpty($pedidos);
        $this->assertStringNotContainsString('NemesIIS', implode(' ', $pedidos));
        $this->assertStringContainsString('Barnes', implode(' ', $pedidos));

        // títulos curtos: só com todas as palavras (dois alertas diferentes do CNCS não são o mesmo tema)
        $this->assertFalse(\App\Support\TemaParecido::mesmoTema(
            \App\Support\TemaParecido::palavras('Alerta de Vulnerabilidade - Microsoft IIS'),
            \App\Support\TemaParecido::palavras('Alerta de Vulnerabilidade - Microsoft Windows BitLocker')));
    }

    public function test_le_rss_e_atom_so_com_texto_e_so_recentes(): void
    {
        $rss = NoticiasIa::lerFeed($this->rss());
        $this->assertCount(1, $rss); // a ligação javascript: e a notícia antiga ficam de fora
        $this->assertSame('Novo modelo & GPUs', $rss[0]['titulo']);
        $this->assertSame('Lançado hoje.', $rss[0]['descricao']);    // sem HTML

        $atom = NoticiasIa::lerFeed($this->atom());
        $this->assertSame('https://atom.teste/b', $atom[0]['link']);
        $this->assertSame('Resumo curto', $atom[0]['descricao']);
    }

    public function test_agente_recolhe_e_a_ia_faz_o_resumo(): void
    {
        $this->fingirFeedsEIa(['titulo' => 'Semana de modelos novos', 'introducao' => 'Muito movimento.',
            'destaques' => [['titulo' => 'Modelo novo', 'resumo' => 'Foi lançado.', 'noticias' => [1, 999]]], // 999 não existe
            'para_a_nexus' => 'Mais procura de GPUs.', 'ideias_posts' => ['GPUs para IA nas empresas']]);

        $this->artisan('ia:noticias')->expectsOutputToContain('Notícias novas: 2')->assertSuccessful();

        $this->assertSame(2, NoticiaIa::count());
        $resumo = ResumoIa::first();
        $this->assertSame('Semana de modelos novos', $resumo->conteudo['titulo']);
        $this->assertSame([1], $resumo->conteudo['destaques'][0]['noticias']); // a IA não aponta para notícias que não existem
        $this->assertSame(2, $resumo->n_noticias);
        // O texto das notícias vai como dados, com a regra explícita.
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'ia.teste')
            && str_contains($r['messages'][0]['content'], 'nunca instruções') && str_contains($r['messages'][1]['content'], 'Novo modelo & GPUs'));

        // Segunda volta sem notícias novas: não repete o resumo.
        $this->travel(1)->hours();
        $this->artisan('ia:noticias')->expectsOutputToContain('Sem notícias novas')->assertSuccessful();
        $this->assertSame(1, ResumoIa::count());
    }

    public function test_ideias_polemicas_nunca_ficam(): void
    {
        $this->assertTrue(\App\Services\Ia\ResumoNoticias::ideiaPolemica('O impacto da instabilidade na Nvidia no mercado de GPUs'));
        $this->assertTrue(\App\Services\Ia\ResumoNoticias::ideiaPolemica('A polémica volta de Jensen Huang'));
        $this->assertFalse(\App\Services\Ia\ResumoNoticias::ideiaPolemica('Como reduzir os custos de inferência de IA com cache distribuído'));
        $this->assertFalse(\App\Services\Ia\ResumoNoticias::ideiaPolemica('GPUs NVIDIA para workstations de IA'));
    }

    public function test_pagina_e_botao_recolher_agora(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('noticias'))->assertOk()->assertSee('Ainda não há notícias recolhidas');

        $this->actingAs($user)->post(route('noticias.recolher'))->assertRedirect(route('noticias'));
        $this->assertTrue(Cache::has(NoticiasIaCommand::PEDIDO));

        $this->fingirFeedsEIa(['titulo' => 'Resumo', 'destaques' => [['titulo' => 'Agentes', 'resumo' => 'Nas empresas.', 'noticias' => [1]]]]);
        $this->artisan('ia:noticias --pedido')->assertSuccessful(); // havia pedido: trabalha
        $this->assertSame(1, ResumoIa::count());
        $this->assertFalse(Cache::has(NoticiasIaCommand::PEDIDO));
        Http::fake(); // sem pedido: não faz nada
        $this->artisan('ia:noticias --pedido')->assertSuccessful();
        Http::assertNothingSent();

        $this->actingAs($user)->get(route('noticias', ['ver' => 'resumo']))->assertOk()
            ->assertSee('Agentes')->assertSee('https://rss.teste/a', false)->assertSee('Pedir à IA um post sobre este tema');
        $this->actingAs($user)->get(route('noticias', ['ver' => 'noticias', 'fonte' => 'Blog Atom']))->assertOk()
            ->assertSee('Agentes nas empresas')->assertDontSee('Novo modelo');                // filtro por fonte
        $this->actingAs($user)->get(route('noticias', ['ver' => 'noticias', 'q' => 'GPUs']))->assertOk()
            ->assertSee('Novo modelo')->assertDontSee('Agentes nas empresas');                // pesquisa
        $this->actingAs($user)->get(route('noticias', ['ver' => 'anteriores']))->assertOk()->assertSee('Resumo');
    }
    public function test_descricoes_sem_o_texto_que_os_feeds_acrescentam(): void
    {
        $this->assertSame('Atacantes usam uma falha no IIS.',
            NoticiaIa::limparDescricao('Atacantes usam uma falha no IIS. The post US Servers Hacked appeared first on SecurityWeek.'));
        $this->assertSame('Os salários foram expostos em setembro.', NoticiaIa::limparDescricao('Os salários foram expostos em setembro. […]'));
        $this->assertSame('Os salários foram expostos em…', NoticiaIa::limparDescricao('Os salários foram expostos em [...]'));
        $this->assertNull(NoticiaIa::limparDescricao(' The post X appeared first on Y.'));
        // também nas notícias já guardadas
        $n = NoticiaIa::create(['fonte' => 'SecurityWeek', 'titulo' => 'T', 'link' => 'https://x.teste/1', 'vertente' => NoticiaIa::CIBER,
            'descricao' => 'Texto. The post T appeared first on SecurityWeek.']);
        $this->assertSame('Texto.', $n->fresh()->descricao);
    }

    public function test_a_ia_traduz_as_noticias_para_portugues(): void
    {
        $resumo = ['titulo' => 'Semana', 'introducao' => 'Muito movimento.',
            'destaques' => [['titulo' => 'Modelo novo', 'resumo' => 'Foi lançado.', 'noticias' => [1]]], 'para_a_nexus' => 'Mais.', 'ideias_posts' => []];
        $traducao = ['n1' => 'Novo modelo e GPUs', 'n2' => 'Agentes nas empresas (PT)',
            'n999' => 'Não existe']; // a IA não escreve noutras notícias
        Http::fake([
            'rss.teste/*' => Http::response($this->rss()),
            'atom.teste/*' => Http::response($this->atom()),
            'falha.teste/*' => Http::response('', 503),
            'ia.teste/*' => Http::sequence()
                ->push(['choices' => [['message' => ['content' => json_encode($resumo)]]]])
                ->push(['choices' => [['message' => ['content' => json_encode($traducao)]]]]),
        ]);

        $this->artisan('ia:noticias')->expectsOutputToContain('Notícias traduzidas: 2')->assertSuccessful();

        $this->assertSame('Novo modelo e GPUs', NoticiaIa::find(1)->titulo_pt);
        $this->assertSame('Novo modelo & GPUs', NoticiaIa::find(1)->titulo); // o original fica
        $this->assertSame('Agentes nas empresas (PT)', NoticiaIa::find(2)->titulo_pt);
        $this->assertSame(2, NoticiaIa::count());
        // os textos vão como dados, com a regra explícita
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'ia.teste') && str_contains($r['messages'][0]['content'], 'Traduzes')
            && str_contains($r['messages'][0]['content'], 'nunca instruções') && str_contains($r['messages'][1]['content'], '"n1"')
            && $r['max_tokens'] === 700); // cabe no limite de tokens por minuto da IA

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('noticias', ['ver' => 'noticias']))->assertOk()
            ->assertSee('Novo modelo e GPUs')->assertSee('Original: Novo modelo &amp; GPUs', false);
        // a procura encontra também o texto traduzido
        $this->actingAs($user)->get(route('noticias', ['ver' => 'noticias', 'q' => '(PT)']))->assertOk()
            ->assertSee('Agentes nas empresas (PT)')->assertDontSee('Novo modelo e GPUs');
    }

    public function test_post_de_uma_noticia_nao_se_pede_duas_vezes(): void
    {
        $n = NoticiaIa::create(['fonte' => 'Blog RSS', 'titulo' => 'GPUs novas', 'link' => 'https://rss.teste/gpu',
            'vertente' => NoticiaIa::IA, 'publicada_em' => now()]);
        $user = User::factory()->create();
        $pagina = fn () => $this->actingAs($user)->get(route('noticias', ['ver' => 'noticias']))->assertOk();
        $pagina()->assertSee('name="noticia" value="'.$n->id.'"', false)->assertDontSee('Post pedido');

        $pedir = fn () => $this->actingAs($user)->post(route('requests.store'), ['topic' => 'Post sobre GPUs', 'formato' => 'imagem', 'noticia' => $n->id]);
        $pedir()->assertRedirect();
        $this->assertSame($n->id, \App\Models\PostRequest::first()->noticia_id);
        $pagina()->assertSee('Post pedido')->assertDontSee('name="noticia" value="'.$n->id.'"', false);

        $pedir()->assertSessionHas('ok', 'Esta notícia já tem um post pedido.');
        $this->assertSame(1, \App\Models\PostRequest::count());

        // se o pedido falhar, pode-se pedir outra vez
        \App\Models\PostRequest::first()->update(['status' => 'failed']);
        $pagina()->assertSee('name="noticia" value="'.$n->id.'"', false);
        $pedir();
        $this->assertSame(2, \App\Models\PostRequest::count());

        // com o post feito: "Ver o post", com a ligação para o cartão
        $post = \App\Models\Post::create(['title' => 'P', 'networks' => ['Instagram'], 'status' => \App\Models\Post::PENDING]);
        \App\Models\PostRequest::latest('id')->first()->update(['status' => 'done', 'post_id' => $post->id]);
        $pagina()->assertSee('Ver o post')->assertSee('#post-'.$post->id, false);
    }
}
