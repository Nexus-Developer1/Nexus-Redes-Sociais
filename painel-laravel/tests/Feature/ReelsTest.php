<?php

namespace Tests\Feature;

use App\Models\Musica;
use App\Models\Post;
use App\Models\User;
use App\Services\PostRenderer;
use App\Services\RitmoMusica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Reels (17 dez): animação, duração e música escolhidas no editor; músicas carregadas pela equipa. */
class ReelsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->user = User::factory()->create();
        // Sem browser nem ffmpeg nos testes
        $this->app->instance(PostRenderer::class, new class extends PostRenderer
        {
            public function render(Post $post): array
            {
                return ['path' => "imagens-posts/design/{$post->id}/post-1.png", 'slides' => [], 'avisos' => []];
            }
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(Musica::pasta());
        File::deleteDirectory(public_path('imagens-posts/design'));
        parent::tearDown();
    }

    /** Um MP3 a sério (cabeçalho ID3 e quadros MPEG), para o tipo do ficheiro ser reconhecido. */
    private function mp3(string $nome = 'musica.mp3'): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'mp3');
        file_put_contents($f, "ID3\x03\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x64".str_repeat("\x00", 413), 4));

        return new UploadedFile($f, $nome, 'audio/mpeg', null, true);
    }

    private function novoPost(): Post
    {
        return Post::create(['title' => 'Dica', 'caption' => 'x', 'networks' => ['Instagram', 'Reels'], 'status' => Post::PENDING,
            'scheduled_at' => now()->addDay(), 'design' => ['modelo' => 'dica', 'formato' => '4:5', 'titulo' => 'Backup']]);
    }

    public function test_opcoes_do_reel_sao_limpas_e_tem_valores_por_defeito(): void
    {
        $p = new Post(['design' => []]);
        $this->assertSame(['estilo' => 'subir', 'segundos' => 10, 'musica' => null], PostRenderer::opcoesReel($p));

        $limpo = PostRenderer::limparDesign(['modelo' => 'dica', 'reel' => ['estilo' => 'deslizar', 'segundos' => '15', 'musica' => '3']], $p);
        $this->assertSame(['estilo' => 'deslizar', 'segundos' => 15, 'musica' => 3], $limpo['reel']);

        $limpo = PostRenderer::limparDesign(['modelo' => 'dica', 'reel' => ['estilo' => 'explodir', 'segundos' => 99, 'musica' => 'x']], $p);
        $this->assertArrayNotHasKey('reel', $limpo);
    }

    public function test_carregar_ouvir_e_remover_musicas(): void
    {
        $this->actingAs($this->user)->get(route('musicas'))->assertOk()->assertSee('Ainda não há músicas');

        $this->actingAs($this->user)->post(route('musicas.store'), ['nome' => 'Tecnologia calma', 'origem' => 'Pixabay Music', 'ficheiro' => $this->mp3()])
            ->assertRedirect()->assertSessionHasNoErrors();
        $m = Musica::firstOrFail();
        $this->assertStringEndsWith('.mp3', $m->ficheiro);
        $this->assertFileExists($m->caminho());
        $this->actingAs($this->user)->get(route('musicas'))->assertSee('Tecnologia calma')->assertSee($m->url(), false);

        // Uma imagem com nome de MP3 não entra
        $tmp = tempnam(sys_get_temp_dir(), 'png');
        imagepng(imagecreatetruecolor(4, 4), $tmp);
        $png = new UploadedFile($tmp, 'falsa.mp3', 'audio/mpeg', null, true);
        $this->actingAs($this->user)->post(route('musicas.store'), ['nome' => 'Falsa', 'ficheiro' => $png])->assertSessionHasErrors('ficheiro');
        $this->assertSame(1, Musica::count());

        $this->actingAs($this->user)->post(route('musicas.destroy', $m))->assertRedirect();
        $this->assertFileDoesNotExist($m->caminho());
        $this->assertSame(0, Musica::count());
    }

    public function test_os_editores_carregam_uma_musica_e_recebem_na_para_a_escolher(): void
    {
        $this->mock(RitmoMusica::class)->shouldReceive('analisar')->once()->andReturn(['bpm' => 120.5, 'forte' => 8.2]);
        $this->actingAs($this->user)->get(route('posts.edit', $this->novoPost()))->assertOk()->assertSee('data-musica-para="[name=reel_musica]"', false);

        $r = $this->postJson(route('musicas.store'), ['nome' => 'Ritmo alegre', 'ficheiro' => $this->mp3()])->assertCreated();

        $m = Musica::sole();
        $r->assertExactJson(['id' => $m->id, 'nome' => 'Ritmo alegre', 'url' => $m->url(), 'ritmo' => ['bpm' => 120.5, 'forte' => 8.2]]);
        $this->assertSame(120.5, $m->batida()['bpm']); // fica guardado: não se mede outra vez
        $this->postJson(route('musicas.store'), ['nome' => 'Falsa', 'ficheiro' => UploadedFile::fake()->create('x.txt', 1)])
            ->assertJsonValidationErrors('ficheiro');
    }

    public function test_o_editor_guarda_a_animacao_a_duracao_e_a_musica(): void
    {
        $this->actingAs($this->user)->post(route('musicas.store'), ['nome' => 'Ritmo', 'ficheiro' => $this->mp3()]);
        $m = Musica::firstOrFail();
        $post = $this->novoPost();

        $this->actingAs($this->user)->get(route('posts.edit', $post))->assertOk()
            ->assertSee('id="reel-opcoes"', false)->assertSee('Deslizar')->assertSee('Ritmo')->assertSee('15 segundos');

        $this->actingAs($this->user)->post(route('posts.update', $post), [
            'title' => 'Dica', 'caption' => 'x', 'networks' => ['Instagram', 'Reels'],
            'design' => json_encode(['modelo' => 'dica', 'formato' => '4:5', 'titulo' => 'Backup']),
            'reel_estilo' => 'suave', 'reel_segundos' => 15, 'reel_musica' => $m->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['estilo' => 'suave', 'segundos' => 15, 'musica' => $m->id], $post->fresh()->design['reel']);

        // Guardar sem as opções (ex.: um formulário antigo) mantém as que tinha
        $this->actingAs($this->user)->post(route('posts.update', $post), [
            'title' => 'Dica', 'caption' => 'x', 'networks' => ['Instagram', 'Reels'],
            'design' => json_encode(['modelo' => 'dica', 'formato' => '4:5', 'titulo' => 'Backup']),
        ])->assertRedirect();
        $this->assertSame('suave', $post->fresh()->design['reel']['estilo']);

        // Valores inventados não passam
        $this->actingAs($this->user)->post(route('posts.update', $post), [
            'title' => 'Dica', 'networks' => ['Instagram', 'Reels'], 'design' => json_encode(['modelo' => 'dica']),
            'reel_estilo' => 'explodir', 'reel_segundos' => 60, 'reel_musica' => 999,
        ])->assertSessionHasErrors(['reel_estilo', 'reel_segundos', 'reel_musica']);
    }

    public function test_sem_a_rede_reels_as_opcoes_ficam_escondidas(): void
    {
        $post = $this->novoPost();
        $post->update(['networks' => ['Instagram']]);
        $this->actingAs($this->user)->get(route('posts.edit', $post))->assertOk()->assertSee('id="reel-opcoes" hidden', false);
    }
}
