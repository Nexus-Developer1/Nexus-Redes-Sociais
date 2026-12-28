<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostRequest;
use App\Models\User;
use App\Notifications\PostParaAprovar;
use App\Services\Ia\PostWriter;
use App\Services\PostRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class IaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ia.chave' => 'chave-de-teste', 'ia.endereco' => 'https://ia.teste/v1']);
        Notification::fake();
        // Sem browser nos testes.
        $this->app->instance(PostRenderer::class, new class extends PostRenderer
        {
            public function render(Post $post): array
            {
                return ['path' => "imagens-posts/design/{$post->id}/post-teste.png", 'avisos' => []];
            }
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(public_path('imagens-posts/design'));
        parent::tearDown();
    }

    private function respostaIa(array $extra = []): array
    {
        $post = array_merge([
            'titulo_interno' => 'UPS Riello para servidores',
            'modelo' => 'produto',
            'formato' => '4:5',
            'titulo' => 'UPS *Riello*\nsempre ligados',
            'texto' => 'Energia sem falhas para o seu servidor.',
            'etiqueta' => '',
            'rodape' => 'Energia',
            'icone' => 'energia',
            'cta' => 'Peça a sua proposta',
            'pontos' => [['destaque' => '', 'texto' => 'Instalação pela NEXUS']],
            'data' => '', 'hora' => '',
            'evento' => ['dia' => '', 'mes' => '', 'hora' => '', 'local' => ''],
            'legenda' => 'Uma falha de energia pode parar a sua empresa.\nContacte‑nos: nexus‑solutions.pt\n#NEXUS #UPS',
            'redes' => ['Instagram', 'LinkedIn', 'TikTok'],
            'publicar_em' => now()->addDays(3)->format('Y-m-d').' 10:00',
        ], $extra);

        return ['choices' => [['message' => ['content' => json_encode($post)]]]];
    }

    public function test_pedido_vira_post_para_aprovar(): void
    {
        Http::fake(['ia.teste/*' => Http::response($this->respostaIa())]);
        $user = User::factory()->create();
        $pedido = PostRequest::create(['topic' => 'post sobre UPS Riello', 'user_id' => $user->id]);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $pedido->refresh();
        $this->assertSame('done', $pedido->status);
        $post = $pedido->post;
        $this->assertSame(Post::PENDING, $post->status);
        $this->assertSame('UPS Riello para servidores', $post->title);
        $this->assertSame("UPS *Riello*\nsempre ligados", $post->design['titulo']);
        // "TikTok" não existe; Instagram, Facebook e LinkedIn vão sempre (a IA deixou o Facebook de fora); os do Instagram vão também para os Stories
        $this->assertSame(['Instagram', 'Stories', 'Facebook', 'LinkedIn'], $post->networks);
        $this->assertTrue($post->enviar_parceiros); // e a outra vertente: o email aos parceiros
        $this->assertSame('10:00', $post->scheduled_at->format('H:i'));
        // "\n" à letra e hífens especiais da IA ficam normais
        $this->assertSame("Uma falha de energia pode parar a sua empresa.\nContacte-nos: nexus-solutions.pt\n#NEXUS #UPS", $post->caption);
        $this->assertNotNull($post->image_path);
        $this->assertSame('auto_created', $post->reviews()->first()->action);
        Notification::assertSentTo($user, PostParaAprovar::class);

        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer chave-de-teste')
            && str_contains($r['messages'][1]['content'], 'post sobre UPS Riello'));
    }

    public function test_pedidos_sem_data_nao_ficam_no_mesmo_dia(): void
    {
        // 17 dez: os posts das notícias ficavam todos no mesmo dia e hora (a IA escolhia sempre o próximo dia útil)
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-14 09:00')); // segunda-feira
        Http::fake(['ia.teste/*' => Http::response($this->respostaIa(['publicar_em' => '2026-12-15 10:00']))]);
        $user = User::factory()->create();
        $p1 = PostRequest::create(['topic' => 'notícia 1', 'user_id' => $user->id]);
        $p2 = PostRequest::create(['topic' => 'notícia 2', 'user_id' => $user->id]);
        $p3 = PostRequest::create(['topic' => 'com data', 'user_id' => $user->id, 'publish_at' => '2026-12-15 15:00']);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $this->assertSame('2026-12-15 10:00', $p1->refresh()->post->scheduled_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-16 10:00', $p2->refresh()->post->scheduled_at->format('Y-m-d H:i'));
        // a data escolhida por quem pediu manda sempre
        $this->assertSame('2026-12-15 15:00', $p3->refresh()->post->scheduled_at->format('Y-m-d H:i'));
    }

    private function fingirPexels(): void
    {
        config(['services.pexels.key' => 'pexels-teste']);
        Http::fake([
            // 1.º a IA escreve o post; 2.º escolhe a foto entre as candidatas
            'ia.teste/*' => Http::sequence()->push($this->respostaIa(['pesquisa_imagem' => 'server room']))
                ->push(['choices' => [['message' => ['content' => '{}']]]]) // revisor PT-PT: nada a mudar
                ->push(['choices' => [['message' => ['content' => '123']]]]),
            'api.pexels.com/v1/search*' => Http::response(['photos' => [
                ['id' => 123, 'alt' => 'Servidores', 'photographer' => 'Ana Silva', 'src' => ['medium' => 'https://images.pexels.com/m.jpg']],
            ]]),
            'api.pexels.com/v1/photos/123' => Http::response(['id' => 123, 'photographer' => 'Ana Silva',
                'src' => ['original' => 'https://images.pexels.com/photos/123/original.jpeg']]),
            'images.pexels.com/*' => Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg']),
        ]);
    }

    public function test_post_da_ia_leva_foto_do_pexels(): void
    {
        $this->fingirPexels();
        PostRequest::create(['topic' => 'UPS Riello']);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post = PostRequest::first()->post;
        $this->assertSame('pexels-123.jpg', $post->design['foto']);
        $this->assertArrayNotHasKey('icone', $post->design);
        $this->assertFileExists(PostRenderer::pasta($post).'/pexels-123.jpg');
        $this->assertStringContainsString('Foto: Ana Silva (Pexels)', $post->source);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'images.pexels.com/photos/123/original.jpeg?')
            && str_contains($r->url(), 'w=1080&h=1350'));
    }

    public function test_fotos_cliche_ficam_de_fora(): void
    {
        $this->assertTrue(\App\Services\BancoFotos::cliche('hacker, mask, computer'));
        $this->assertTrue(\App\Services\BancoFotos::cliche('Anonymous, Hoodie, Laptop'));
        $this->assertTrue(\App\Services\BancoFotos::cliche('security, padlock, keyboard'));
        $this->assertFalse(\App\Services\BancoFotos::cliche('server, data center, network cables'));
        $this->assertFalse(\App\Services\BancoFotos::cliche('blockchain, workstation, office')); // "lock" só como palavra inteira
    }

    public function test_ia_sem_resposta_na_escolha_da_foto_fica_a_mais_relevante(): void
    {
        // Plano gratuito esgotado (429) só na escolha da foto: o post não pode ficar sem foto (padrão do feed).
        config(['services.pexels.key' => null, 'services.pixabay.key' => 'pixabay-teste']);
        $hit = fn (int $id) => ['id' => $id, 'tags' => 'server', 'user' => 'Rui', 'webformatURL' => "https://pixabay.com/get/w{$id}.jpg",
            'largeImageURL' => "https://pixabay.com/get/large{$id}.jpg", 'imageWidth' => 3000, 'imageHeight' => 4000];
        Http::fake([
            'ia.teste/*' => Http::sequence()->push($this->respostaIa(['pesquisa_imagem' => 'server room']))
                ->push(['choices' => [['message' => ['content' => '{}']]]])   // revisor
                ->push(['error' => ['message' => 'Rate limit']], 429),        // escolher a foto
            'pixabay.com/api/*' => Http::response(['hits' => [$hit(31), $hit(32)]]),
            'pixabay.com/get/*' => Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg']),
        ]);
        PostRequest::create(['topic' => 'Servidores']);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $this->assertSame('pixabay-31.jpg', PostRequest::first()->post->design['foto']);
    }

    public function test_procurar_e_usar_foto_no_editor(): void
    {
        $this->fingirPexels();
        $user = User::factory()->create();
        $post = Post::create(['title' => 'x', 'networks' => ['Instagram'], 'status' => Post::CREATING,
            'design' => PostRenderer::exemplo('dica')]);

        $this->actingAs($user)->getJson(route('images.search', ['q' => 'server room']))
            ->assertOk()->assertJsonPath('fotos.0.id', 123);
        $this->actingAs($user)->postJson(route('posts.stock', $post), ['id' => 123])
            ->assertOk()->assertJson(['nome' => 'pexels-123.jpg', 'fotografo' => 'Ana Silva']);
        $this->actingAs($user)->get(route('posts.edit', $post))->assertSee('Procurar imagem grátis');
    }

    public function test_nao_repete_a_foto_de_outro_post(): void
    {
        config(['services.pexels.key' => null, 'services.pixabay.key' => 'pixabay-teste']);
        $hit = fn (int $id) => ['id' => $id, 'tags' => 'server', 'user' => 'Rui', 'webformatURL' => "https://pixabay.com/get/w{$id}.jpg",
            'largeImageURL' => "https://pixabay.com/get/large{$id}.jpg", 'imageWidth' => 3000, 'imageHeight' => 4000];
        // Outro post já usa a foto 77 (e a da biblioteca 5); um rejeitado usa a 9000, que fica livre.
        Post::create(['title' => 'Outro', 'networks' => ['Instagram'], 'status' => Post::PENDING, 'design' => ['modelo' => 'dica', 'foto' => 'pixabay-77.jpg']]);
        Post::create(['title' => 'Biblioteca', 'networks' => ['Instagram'], 'status' => Post::APPROVED, 'design' => ['modelo' => 'dica', 'foto' => 'bib-5.jpg']]);
        Post::create(['title' => 'Rejeitado', 'networks' => ['Instagram'], 'status' => Post::REJECTED, 'design' => ['modelo' => 'dica', 'foto' => 'pixabay-9000.jpg']]);
        $this->assertSame(['banco' => ['pixabay-77'], 'biblioteca' => [5]], Post::fotosEmUso());

        Http::fake([
            'ia.teste/*' => Http::sequence()->push($this->respostaIa(['pesquisa_imagem' => 'server room']))
                ->push(['choices' => [['message' => ['content' => '{}']]]])
                ->push(['choices' => [['message' => ['content' => '9000']]]]),
            'pixabay.com/api/*' => Http::response(['hits' => [$hit(77), $hit(9000)]]),
            'pixabay.com/get/*' => Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg']),
        ]);
        PostRequest::create(['topic' => 'Servidores']);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $this->assertSame('pixabay-9000.jpg', PostRequest::first()->post->design['foto']);
        // A IA nem chegou a ver a foto 77 entre as candidatas.
        Http::assertSent(fn ($r) => str_contains($r->url(), 'ia.teste') && str_contains($r['messages'][1]['content'] ?? '', '9000')
            && ! str_contains($r['messages'][1]['content'] ?? '', '"id":77') && ! preg_match('/\b77\b/', $r['messages'][1]['content'] ?? ''));
    }

    public function test_sem_pexels_usa_o_pixabay(): void
    {
        config(['services.pexels.key' => null, 'services.pixabay.key' => 'pixabay-teste']);
        $hit = ['id' => 77, 'tags' => 'server, rack', 'user' => 'Rui', 'webformatURL' => 'https://pixabay.com/get/w.jpg',
            'largeImageURL' => 'https://pixabay.com/get/large.jpg', 'imageWidth' => 3000, 'imageHeight' => 4000];
        Http::fake([
            'ia.teste/*' => Http::sequence()->push($this->respostaIa(['pesquisa_imagem' => 'server room']))
                ->push(['choices' => [['message' => ['content' => '{}']]]]) // revisor PT-PT: nada a mudar
                ->push(['choices' => [['message' => ['content' => '77']]]]),
            'pixabay.com/api/*' => Http::response(['hits' => [$hit]]),
            'pixabay.com/get/*' => Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg']),
        ]);
        PostRequest::create(['topic' => 'UPS Riello']);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post = PostRequest::first()->post;
        $this->assertSame('pixabay-77.jpg', $post->design['foto']);
        $this->assertStringContainsString('Foto: Rui (Pixabay)', $post->source);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'pixabay.com/api/') && $r['key'] === 'pixabay-teste');
        // primeiro na categoria de informática do Pixabay
        $this->assertSame('computer', collect(Http::recorded())->map(fn ($p) => $p[0])
            ->first(fn ($r) => str_contains($r->url(), 'pixabay.com/api/'))['category'] ?? null);
    }

    public function test_se_nenhuma_foto_serve_fica_sem_foto(): void
    {
        config(['services.pexels.key' => null, 'services.pixabay.key' => 'pixabay-teste']);
        Http::fake([
            'ia.teste/*' => Http::sequence()->push($this->respostaIa(['pesquisa_imagem' => 'office ups']))
                ->push(['choices' => [['message' => ['content' => '{}']]]])
                ->push(['choices' => [['message' => ['content' => '0']]]]),
            'pixabay.com/api/*' => Http::response(['hits' => [['id' => 5, 'tags' => 'ribs, barbecue', 'user' => 'x',
                'webformatURL' => 'https://pixabay.com/get/w.jpg', 'largeImageURL' => 'https://pixabay.com/get/l.jpg', 'imageWidth' => 3000, 'imageHeight' => 4000]]]),
        ]);
        PostRequest::create(['topic' => 'UPS']);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post = PostRequest::first()->post;
        $this->assertSame(Post::PENDING, $post->status);
        $this->assertArrayNotHasKey('foto', $post->design);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'pixabay.com/get/'));
    }

    public function test_outra_foto_escolhe_uma_ainda_nao_usada(): void
    {
        config(['services.pexels.key' => null, 'services.pixabay.key' => 'pixabay-teste']);
        $hit = fn (int $id, string $tags) => ['id' => $id, 'tags' => $tags, 'user' => 'Ana', 'webformatURL' => "https://pixabay.com/get/w{$id}.jpg",
            'largeImageURL' => "https://pixabay.com/get/l{$id}.jpg", 'imageWidth' => 3000, 'imageHeight' => 4000];
        // 838377 é a atual; 838378 é da mesma série (quase igual); 5000 é outra foto a sério
        $hits = [$hit(838377, 'cable'), $hit(838378, 'cable yellow'), $hit(5000, 'technician server room')];
        Http::fake([
            'ia.teste/*' => Http::sequence()
                ->push(['choices' => [['message' => ['content' => 'it technician server room']]]]) // pesquisa nova
                ->push(['choices' => [['message' => ['content' => '5000']]]]),                     // escolha da foto
            'pixabay.com/api/*' => function ($r) use ($hits) {
                return Http::response(['hits' => isset($r['id']) ? array_values(array_filter($hits, fn ($h) => $h['id'] == $r['id'])) : $hits]);
            },
            'pixabay.com/get/*' => Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg']),
        ]);
        $user = User::factory()->create();
        $post = Post::create(['title' => 'Backup', 'networks' => ['Instagram'], 'status' => Post::PENDING,
            'design' => ['modelo' => 'dica', 'titulo' => 'Backup', 'pesquisa' => 'network cables', 'fotos_usadas' => [838377], 'foto' => 'pixabay-838377.jpg']]);
        File::ensureDirectoryExists(PostRenderer::pasta($post));
        File::put(PostRenderer::pasta($post).'/pixabay-838377.jpg', 'x');

        $this->actingAs($user)->get('/')->assertSee('Trocar a foto de fundo');
        $this->actingAs($user)->post(route('posts.otherPhoto', $post))->assertSessionHas('ok');

        $post->refresh();
        $this->assertSame('pixabay-5000.jpg', $post->design['foto']);
        $this->assertSame([838377, 5000], $post->design['fotos_usadas']);
        $this->assertSame(['network cables', 'it technician server room'], $post->design['pesquisas']);
        $this->assertSame(Post::PENDING, $post->status);
        $this->assertFileDoesNotExist(PostRenderer::pasta($post).'/pixabay-838377.jpg'); // a antiga sai
        $this->assertSame('photo_changed', $post->reviews()->first()->action);
        // A pesquisa nova sabe o que já se procurou; a IA só vê a foto 5000 (a 838378 é da mesma série).
        Http::assertSent(fn ($r) => str_contains($r->url(), 'ia.teste') && str_contains($r['messages'][1]['content'] ?? '', 'Pesquisas já usadas: network cables'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'ia.teste') && str_contains($r['messages'][1]['content'] ?? '', '5000:')
            && ! str_contains($r['messages'][1]['content'] ?? '', '838378:'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'pixabay.com/api/') && ($r['q'] ?? '') === 'it technician server room');
    }

    public function test_ia_na_legenda_devolve_legenda_nova_sem_guardar(): void
    {
        Http::fake(['ia.teste/*' => Http::sequence()
            ->push(['choices' => [['message' => ['content' => '"Legenda **mais** curta.\nContacte‑nos.\n#NEXUS"']]]])
            ->push(['choices' => [['message' => ['content' => '{}']]]]), // revisor PT-PT: nada a mudar
        ]);
        $user = User::factory()->create();
        $post = Post::create(['title' => 'Backup', 'caption' => 'Legenda antiga muito comprida', 'networks' => ['Instagram'],
            'status' => Post::PENDING, 'design' => PostRenderer::exemplo('dica')]);

        $this->actingAs($user)->get(route('posts.edit', $post))->assertSee('Mais profissional');
        $this->actingAs($user)->postJson(route('posts.captionAi', $post), [
            'acao' => 'curta', 'legenda' => 'Legenda antiga muito comprida', 'titulo' => 'O seu *backup*',
        ])->assertOk()->assertJson(['legenda' => "Legenda mais curta.\nContacte-nos.\n#NEXUS"]); // sem aspas nem hífen especial

        $this->assertSame('Legenda antiga muito comprida', $post->fresh()->caption); // só guarda com "Guardar"
        Http::assertSent(fn ($r) => str_contains($r['messages'][1]['content'], 'mais curta')
            && str_contains($r['messages'][1]['content'], 'O seu backup'));

        $this->actingAs($user)->postJson(route('posts.captionAi', $post), ['acao' => 'apagar-tudo'])->assertStatus(422);
    }

    public function test_revisor_pt_corrige_os_textos_do_post(): void
    {
        Http::fake(['ia.teste/*' => Http::sequence()
            ->push($this->respostaIa(['texto' => 'Proteja a sua equipe.', 'legenda' => 'Fica atento!
#NEXUS']))
            ->push(['choices' => [['message' => ['content' => json_encode(['legenda' => "Esteja atento!
#NEXUS", 'design.texto' => 'Proteja a sua equipa.'])]]]]),
        ]);
        PostRequest::create(['topic' => 'tema']);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post = PostRequest::first()->post;
        $this->assertSame("Esteja atento!
#NEXUS", $post->caption);
        $this->assertSame('Proteja a sua equipa.', $post->design['texto']);
    }

    public function test_sem_revisor_o_texto_nao_se_usa(): void
    {
        // A IA escreve o post mas o revisor esbarra no limite: o pedido volta à fila, sem post.
        Http::fake(['ia.teste/*' => Http::sequence()
            ->push($this->respostaIa())
            ->push(['error' => ['message' => 'rate limit']], 429),
        ]);
        $pedido = PostRequest::create(['topic' => 'tema']);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $this->assertSame('new', $pedido->fresh()->status);
        $this->assertSame(0, Post::count());
    }

    public function test_ia_pode_escolher_numero_em_destaque(): void
    {
        Http::fake(['ia.teste/*' => Http::sequence()
            ->push($this->respostaIa(['modelo' => 'numero', 'numero' => '5', 'titulo' => 'sinais de que
precisa de *renovar*', 'pontos' => []]))
            ->push(['choices' => [['message' => ['content' => '{}']]]]),
        ]);
        PostRequest::create(['topic' => '5 sinais']);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $d = PostRequest::first()->post->design;
        $this->assertSame(['numero', '5'], [$d['modelo'], $d['numero']]);
    }

    public function test_so_fotos_que_ficam_nitidas(): void
    {
        config(['services.pexels.key' => null, 'services.pixabay.key' => 'pix']);
        Http::fake(['pixabay.com/api/*' => Http::response(['hits' => [
            // panorâmica: teria de ser ampliada 3x para encher o post 4:5 → fica de fora
            ['id' => 1, 'tags' => 'server', 'user' => 'a', 'webformatURL' => 'https://pixabay.com/get/1.jpg', 'imageWidth' => 4000, 'imageHeight' => 1400],
            // vertical: quase não é ampliada → serve
            ['id' => 2, 'tags' => 'server', 'user' => 'b', 'webformatURL' => 'https://pixabay.com/get/2.jpg', 'imageWidth' => 3000, 'imageHeight' => 3750],
        ]])]);

        $fotos = app(\App\Services\BancoFotos::class)->procurar('server room', '4:5', 5);

        $this->assertSame([2], array_column($fotos, 'id'));
    }

    public function test_ia_faz_o_post_a_partir_de_uma_ideia(): void
    {
        Http::fake(['ia.teste/*' => Http::sequence()
            ->push($this->respostaIa(['publicar_em' => now()->addDays(30)->format('Y-m-d').' 09:00']))
            ->push(['choices' => [['message' => ['content' => '{}']]]]),
        ]);
        $user = User::factory()->create();
        $quando = now()->addDays(10)->setTime(10, 0);
        $ideia = Post::create(['title' => 'UPS Riello', 'networks' => ['Instagram'], 'status' => Post::IDEA,
            'scheduled_at' => $quando, 'source' => 'Tipo: produto. Inverno = mais cortes.']);

        $this->actingAs($user)->get('/?ver=ideias')->assertSee('A IA faz este post');
        $this->actingAs($user)->post(route('posts.aiMake', $ideia))->assertSessionHas('ok');
        $this->actingAs($user)->get('/?ver=ideias')->assertSee('A IA está a fazer este post');

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $ideia->refresh();
        $this->assertSame(1, Post::count()); // não cria outro post: a ideia passa a ser o post
        $this->assertSame(Post::PENDING, $ideia->status);
        $this->assertNotNull($ideia->image_path);
        $this->assertSame($quando->format('Y-m-d H:i'), $ideia->scheduled_at->format('Y-m-d H:i')); // mantém a data da ideia
        Http::assertSent(fn ($r) => str_contains($r['messages'][1]['content'] ?? '', 'Inverno = mais cortes'));
    }

    public function test_correcoes_fixas_de_brasileirismos(): void
    {
        $this->assertSame(
            'A sua Equipa deve detetar o ficheiro no ecrã do telemóvel. Contacte-nos. Eletrónico, económico, género. Eles têm. Guarde o trabalho. #equipe',
            \App\Support\PortuguesPt::corrigir('A sua Equipe deve detectar o arquivo na tela do celular. Contate-nos. Eletrônico, econômico, gênero. Eles têm. Salve o trabalho. #equipe')
        );
    }

    public function test_data_escolhida_no_pedido_manda_sobre_a_da_ia(): void
    {
        // A IA sugere outra data; a escolhida por quem pediu é a que fica.
        Http::fake(['ia.teste/*' => Http::response($this->respostaIa(['publicar_em' => now()->addDays(9)->format('Y-m-d').' 10:00']))]);
        $user = User::factory()->create();
        $quando = now()->addDays(20)->setTime(17, 30);

        $this->actingAs($user)->post(route('requests.store'), [
            'topic' => 'Aviso: fechados no feriado',
            'publish_at' => $quando->format('Y-m-d\TH:i'),
            'formato' => 'imagem',
        ])->assertSessionHasNoErrors();
        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post = PostRequest::first()->post;
        $this->assertSame($quando->format('Y-m-d H:i'), $post->scheduled_at->format('Y-m-d H:i'));
        Http::assertSent(fn ($r) => str_contains($r['messages'][1]['content'], 'A data de publicação já está decidida'));
    }

    public function test_data_no_passado_e_recusada(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('requests.store'), [
            'topic' => 'tema', 'publish_at' => now()->subDay()->format('Y-m-d\TH:i'), 'formato' => 'imagem',
        ])->assertSessionHasErrors('publish_at');
        $this->assertSame(0, PostRequest::count());
    }

    public function test_alteracao_pedida_e_feita_pela_ia(): void
    {
        Http::fake(['ia.teste/*' => Http::response($this->respostaIa(['titulo' => 'UPS *Riello*\npara datacenters']))]);
        $post = Post::create([
            'title' => 'UPS', 'caption' => 'antiga', 'networks' => ['Instagram'],
            'design' => PostRenderer::exemplo('produto'), 'status' => Post::REVISING,
            'change_request' => 'fala de datacenters', 'scheduled_at' => now()->addDay(),
        ]);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post->refresh();
        $this->assertSame(Post::PENDING, $post->status);
        $this->assertNull($post->change_request);
        $this->assertSame("UPS *Riello*\npara datacenters", $post->design['titulo']);
        Http::assertSent(fn ($r) => str_contains($r['messages'][1]['content'], 'fala de datacenters'));
    }

    public function test_ao_refazer_um_testemunho_a_ia_mantem_o_tipo_e_os_nomes(): void
    {
        // A IA devolve outro tipo e outro nome: fica o testemunho, com quem o disse de verdade
        Http::fake(['ia.teste/*' => Http::response($this->respostaIa([
            'modelo' => 'dica', 'titulo' => 'A NEXUS resolveu tudo\nem *dois dias*.', 'autor' => 'Nome inventado', 'cargo' => 'CEO',
        ]))]);
        $post = Post::create([
            'title' => 'Testemunho', 'caption' => 'antiga', 'networks' => ['Instagram'], 'status' => Post::REVISING,
            'design' => ['modelo' => 'testemunho', 'formato' => '4:5', 'titulo' => 'A NEXUS resolveu tudo em dois dias.',
                'autor' => 'Ana Silva', 'cargo' => 'Diretora de TI, Clínica do Porto'],
            'change_request' => 'pôr "dois dias" a verde', 'scheduled_at' => now()->addDay(),
        ]);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post->refresh();
        $this->assertSame(Post::PENDING, $post->status);
        $this->assertSame('testemunho', $post->design['modelo']);
        $this->assertSame('Ana Silva', $post->design['autor']);
        $this->assertSame('Diretora de TI, Clínica do Porto', $post->design['cargo']);
        $this->assertSame("A NEXUS resolveu tudo\nem *dois dias*.", $post->design['titulo']);
        Http::assertSent(fn ($r) => str_contains($r['messages'][1]['content'] ?? '', 'pessoas ou clientes reais'));
    }

    public function test_a_ia_nunca_escolhe_caso_testemunho_nem_equipa_num_post_novo(): void
    {
        Http::fake(['ia.teste/*' => Http::response($this->respostaIa(['modelo' => 'testemunho', 'autor' => 'Inventado']))]);
        PostRequest::create(['topic' => 'tema']);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $design = PostRequest::first()->post->design;
        $this->assertSame('dica', $design['modelo']);
        $this->assertArrayNotHasKey('autor', $design);
    }

    public function test_ia_nao_grava_por_cima_de_um_post_aprovado_entretanto(): void
    {
        $post = Post::create([
            'title' => 'UPS', 'caption' => 'antiga', 'networks' => ['Instagram'],
            'design' => PostRenderer::exemplo('produto'), 'status' => Post::REVISING,
            'change_request' => 'fala de datacenters', 'scheduled_at' => now()->addDay(),
        ]);
        // Enquanto a IA pensa, alguém desfaz o pedido e aprova a versão antiga.
        Http::fake(['ia.teste/*' => function () use ($post) {
            Post::whereKey($post->id)->update(['status' => Post::APPROVED, 'change_request' => null]);

            return Http::response($this->respostaIa(['titulo' => 'Versão da IA']));
        }]);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post->refresh();
        $this->assertSame(Post::APPROVED, $post->status);
        $this->assertSame('antiga', $post->caption);
    }

    private function fingirFotoDeNatal(string $modelo): void
    {
        config(['services.pexels.key' => 'pexels-teste']);
        Http::fake([
            // 1.º a IA refaz o post; 2.º o revisor de PT-PT; 3.º escolhe a foto entre as candidatas
            'ia.teste/*' => Http::sequence()->push($this->respostaIa(['modelo' => $modelo, 'pesquisa_imagem' => 'christmas office computer']))
                ->push(['choices' => [['message' => ['content' => '{}']]]])
                ->push(['choices' => [['message' => ['content' => '123']]]]),
            'api.pexels.com/v1/search*' => Http::response(['photos' => [
                ['id' => 55, 'alt' => 'Servidores', 'photographer' => 'Rui', 'src' => ['medium' => 'https://images.pexels.com/a.jpg']],
                ['id' => 123, 'alt' => 'Christmas tree office laptop', 'photographer' => 'Ana Silva', 'src' => ['medium' => 'https://images.pexels.com/m.jpg']],
            ]]),
            'api.pexels.com/v1/photos/123' => Http::response(['id' => 123, 'photographer' => 'Ana Silva',
                'src' => ['original' => 'https://images.pexels.com/photos/123/original.jpeg']]),
            'images.pexels.com/*' => Http::response($this->jpeg(), 200, ['Content-Type' => 'image/jpeg']),
        ]);
    }

    public function test_pedir_outra_imagem_traz_uma_foto_nova_de_acordo_com_o_pedido(): void
    {
        $this->fingirFotoDeNatal('dica');
        $post = Post::create([
            'title' => 'Dica', 'caption' => 'antiga', 'networks' => ['Instagram'],
            'design' => ['foto' => 'pexels-55.jpg', 'fotos_usadas' => [55]] + PostRenderer::exemplo('dica'), 'status' => Post::REVISING,
            'change_request' => 'mete uma imagem alusiva ao natal', 'scheduled_at' => now()->addDays(3),
        ]);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post->refresh();
        $this->assertSame(Post::PENDING, $post->status);
        $this->assertSame('pexels-123.jpg', $post->design['foto']); // a 55 (a que tinha) nem foi candidata
        Http::assertSent(fn ($r) => str_contains($r->url(), 'ia.teste') && str_contains($r['messages'][1]['content'] ?? '', 'FOTO: a alteração pede outra foto'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'ia.teste') && str_contains($r['messages'][0]['content'] ?? '', 'alusiva ao natal') && str_contains($r['messages'][0]['content'] ?? '', 'MELHOR cumpre o pedido')
            && str_contains($r['messages'][1]['content'] ?? '', '123: Christmas') && ! str_contains($r['messages'][1]['content'] ?? '', '55: '));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.pexels.com/v1/search') && str_contains(urldecode($r->url()), 'christmas office computer'));
    }

    public function test_num_aviso_a_foto_pedida_substitui_a_imagem_out_of_office(): void
    {
        $this->fingirFotoDeNatal('aviso');
        $post = Post::create([
            'title' => 'Aviso Encerramento Natal', 'caption' => 'antiga', 'networks' => ['Instagram'],
            'design' => ['foto' => 'pexels-55.jpg'] + PostRenderer::exemplo('aviso'), 'status' => Post::REVISING,
            'change_request' => 'muda a imagem para uma alusiva ao natal', 'scheduled_at' => now()->addDays(3),
        ]);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post->refresh();
        $this->assertSame(Post::PENDING, $post->status);
        $this->assertSame(['aviso', 'pexels-123.jpg', 'foto'], [$post->design['modelo'], $post->design['foto'], $post->design['imagem_aviso']]);

        // um pedido seguinte só de texto mantém a foto no aviso
        $post->update(['status' => Post::REVISING, 'change_request' => 'título mais curto']);
        Http::fake(['ia.teste/*' => Http::response($this->respostaIa(['modelo' => 'aviso']))]);
        $this->artisan('post:tratar-pedidos')->assertSuccessful();
        $this->assertSame(['pexels-123.jpg', 'foto'], [$post->fresh()->design['foto'], $post->fresh()->design['imagem_aviso']]);
    }

    public function test_a_ia_ve_as_imagens_anexadas_e_pode_usar_uma_como_foto(): void
    {
        Http::fake(['ia.teste/*' => Http::response($this->respostaIa(['modelo' => 'dica', 'foto_anexo' => 2]))]);
        $user = User::factory()->create();
        $post = Post::create([
            'title' => 'Dica', 'caption' => 'antiga', 'networks' => ['Instagram'], 'status' => Post::PENDING,
            'design' => PostRenderer::exemplo('dica'), 'scheduled_at' => now()->addDays(3), 'image_path' => 'imagens-posts/teste.png',
        ]);
        $anexos = \App\Support\AnexosPedido::guardar($post, [
            \Illuminate\Http\UploadedFile::fake()->createWithContent('print.jpg', $this->jpeg(300, 200)),
            \Illuminate\Http\UploadedFile::fake()->createWithContent('equipa.jpg', $this->jpeg(400, 500)),
        ]);
        $post->decide('change_requested', Post::REVISING, $user, 'usa a segunda foto como fundo', [Post::PENDING], $anexos);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post->refresh();
        $this->assertSame(Post::PENDING, $post->status);
        $this->assertMatchesRegularExpression('/^foto-[a-z0-9]{16}\.jpg$/', $post->design['foto']);
        $this->assertFileEquals(PostRenderer::pasta($post).'/'.$anexos[1], PostRenderer::pasta($post).'/'.$post->design['foto']);
        // a IA recebeu o pedido com as duas imagens, juntas numa só (limite da Groq)
        Http::assertSent(fn ($r) => is_array($r['messages'][1]['content'] ?? null)
            && count(array_filter($r['messages'][1]['content'], fn ($p) => ($p['type'] ?? '') === 'image_url')) === 1
            && str_contains($r['messages'][1]['content'][0]['text'], 'IMAGENS: a pessoa anexou 2')
            && str_contains($r['messages'][1]['content'][0]['text'], 'ESTE PEDIDO MANDA USAR'));
    }

    public function test_um_print_anexado_nao_vai_para_o_post_e_as_letras_ficam_mais_pequenas(): void
    {
        // a IA diz para usar a imagem 1 como foto, mas o pedido não o diz: o print é só para mostrar o problema
        Http::fake(['ia.teste/*' => Http::response($this->respostaIa(['modelo' => 'dica', 'foto_anexo' => 1, 'tamanho_letra' => 'pequena']))]);
        $user = User::factory()->create();
        $post = Post::create([
            'title' => 'Dica', 'caption' => 'antiga', 'networks' => ['Instagram'], 'status' => Post::PENDING,
            'design' => ['foto' => 'pexels-55.jpg'] + PostRenderer::exemplo('dica'), 'scheduled_at' => now()->addDays(3), 'image_path' => 'imagens-posts/teste.png',
        ]);
        File::ensureDirectoryExists(PostRenderer::pasta($post));
        File::put(PostRenderer::pasta($post).'/pexels-55.jpg', $this->jpeg());
        $anexos = \App\Support\AnexosPedido::guardar($post, [\Illuminate\Http\UploadedFile::fake()->createWithContent('print.jpg', $this->jpeg(300, 200))]);
        $post->decide('change_requested', Post::REVISING, $user, 'as letras estão muito grandes estragaram a imagem', [Post::PENDING], $anexos);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post->refresh();
        $this->assertSame('pexels-55.jpg', $post->design['foto']);
        $this->assertSame('pequena', $post->design['tamanho_letra']);
        $this->assertArrayNotHasKey('foto_anterior', $post->design);
    }

    public function test_volta_a_imagem_anterior(): void
    {
        Http::fake(['ia.teste/*' => Http::response($this->respostaIa(['modelo' => 'aviso']))]);
        $post = Post::create([
            'title' => 'Aviso Natal', 'caption' => 'antiga', 'networks' => ['Instagram'], 'status' => Post::REVISING,
            'design' => ['foto' => 'foto-print.jpg', 'foto_anterior' => 'pixabay-8445643.jpg', 'imagem_aviso' => 'foto'] + PostRenderer::exemplo('aviso'),
            'change_request' => 'muda para a imagem anterior', 'scheduled_at' => now()->addDays(3),
        ]);
        File::ensureDirectoryExists(PostRenderer::pasta($post));
        File::put(PostRenderer::pasta($post).'/pixabay-8445643.jpg', $this->jpeg());

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post->refresh();
        $this->assertSame(['pixabay-8445643.jpg', 'foto-print.jpg', 'foto'],
            [$post->design['foto'], $post->design['foto_anterior'], $post->design['imagem_aviso']]);
    }

    public function test_so_os_pedidos_de_outra_foto_mudam_a_foto(): void
    {
        foreach (['mete uma imagem alusiva ao natal', 'outra foto', 'muda a imagem', 'quero uma fotografia de servidores', 'imagem mais natalícia', 'muda para uma imagem de Natal'] as $p) {
            $this->assertTrue(PostWriter::pedeFoto($p), $p);
        }
        foreach (['título mais curto', 'o texto da imagem está grande', 'acrescenta o LinkedIn', 'muda a data para sexta'] as $p) {
            $this->assertFalse(PostWriter::pedeFoto($p), $p);
        }
    }

    public function test_alteracao_sem_falar_da_data_mantem_a_data_e_as_redes(): void
    {
        $quando = now()->addDays(5)->setTime(10, 0);
        Http::fake(['ia.teste/*' => Http::response($this->respostaIa())]);
        $post = Post::create([
            'title' => 'UPS', 'caption' => 'antiga', 'networks' => ['Instagram', 'Facebook'],
            'design' => PostRenderer::exemplo('produto'), 'status' => Post::REVISING,
            'change_request' => 'título mais curto', 'scheduled_at' => $quando,
        ]);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $post->refresh();
        $this->assertSame(Post::PENDING, $post->status);
        $this->assertTrue($post->scheduled_at->equalTo($quando));
        $this->assertSame(['Instagram', 'Facebook'], $post->networks);
    }

    public function test_falha_da_ia_fica_registada_e_pode_repetir(): void
    {
        Http::fake(['ia.teste/*' => Http::response(['error' => ['message' => 'modelo indisponível']], 500)]);
        $user = User::factory()->create();
        $pedido = PostRequest::create(['topic' => 'tema', 'user_id' => $user->id]);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $pedido->refresh();
        $this->assertSame('failed', $pedido->status);
        $this->assertStringContainsString('modelo indisponível', $pedido->error);
        $this->assertSame(0, Post::count());

        $this->actingAs($user)->post(route('requests.retry', $pedido))->assertRedirect();
        $this->assertSame('new', $pedido->fresh()->status);
    }

    public function test_limite_do_plano_gratuito_deixa_o_pedido_na_fila(): void
    {
        Http::fake(['ia.teste/*' => Http::response(['error' => ['message' => 'rate limit']], 429)]);
        $pedido = PostRequest::create(['topic' => 'tema']);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $this->assertSame('new', $pedido->fresh()->status);
    }

    public function test_sem_chave_nao_faz_nada(): void
    {
        config(['ia.chave' => null]);
        Http::fake();
        $pedido = PostRequest::create(['topic' => 'tema']);

        $this->artisan('post:tratar-pedidos')->assertSuccessful();

        $this->assertSame('new', $pedido->fresh()->status);
        Http::assertNothingSent();
    }
}
