<?php

namespace Tests\Feature;

use App\Models\ImagemBiblioteca;
use App\Models\User;
use App\Services\VideosBiblioteca;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class VideosBibliotecaTest extends TestCase
{
    use RefreshDatabase;

    private const MP4 = "\0\0\0\x18ftypmp42\0\0\0\0mp42isom";

    private User $user;

    private string $programas;

    /** Pasta de storage só dos testes: a verdadeira pode ter envios a meio. */
    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->storage = sys_get_temp_dir().'/nexus-videos-'.Str::random(8);
        File::ensureDirectoryExists($this->storage.'/framework/views');
        $this->app->useStoragePath($this->storage);

        // ffmpeg e ffprobe a fingir: só têm de existir, os processos são simulados.
        $this->programas = $this->storage.'/programas';
        File::ensureDirectoryExists($this->programas);
        $ext = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
        File::put("{$this->programas}/ffmpeg{$ext}", '');
        File::put("{$this->programas}/ffprobe{$ext}", '');
        config(['services.render.ffmpeg' => "{$this->programas}/ffmpeg{$ext}"]);
    }

    protected function tearDown(): void
    {
        ImagemBiblioteca::all()->each->delete();
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    private function simular(array $video = [], float $duracao = 8.4, bool $converte = true): void
    {
        $json = json_encode([
            'streams' => [['index' => 0, 'codec_type' => 'video', 'width' => 3840, 'height' => 2160, 'avg_frame_rate' => '30000/1001', ...$video],
                ['index' => 1, 'codec_type' => 'audio']],
            'format' => ['duration' => (string) $duracao],
        ]);
        Process::fake(function ($p) use ($json, $converte) {
            if (in_array('-show_streams', $p->command, true)) {
                return Process::result($json);
            }
            if (! $converte) {
                return Process::result('', 'Invalid data', 1);
            }
            File::put(last($p->command), self::MP4);

            return Process::result('');
        });
    }

    private function enviar(string $conteudo, int $inicio = 0, ?int $tamanho = null, ?string $envio = null, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->user)->post(route('biblioteca.videos.store'), [
            'envio' => $envio ?? (string) Str::uuid(), 'inicio' => $inicio, 'tamanho' => $tamanho ?? strlen($conteudo), 'descricao' => 'Montagem do bastidor',
            'bocado' => UploadedFile::fake()->createWithContent('bocado', $conteudo),
        ], ['Accept' => 'application/json']);
    }

    public function test_envio_aos_bocados_converte_e_aparece_na_biblioteca(): void
    {
        $this->simular(['side_data_list' => [['rotation' => -90]]]);
        $id = (string) Str::uuid();
        $um = self::MP4;
        $total = strlen($um) + 5;

        $this->enviar($um, 0, $total, $id)->assertOk()->assertJson(['recebido' => strlen($um)]);
        // o mesmo bocado outra vez (a rede falhou): não se repete no ficheiro
        $this->enviar($um, 0, $total, $id)->assertOk()->assertJson(['recebido' => strlen($um)]);
        $this->assertSame(0, ImagemBiblioteca::count());
        $this->enviar('fim..', strlen($um), $total, $id)->assertCreated();

        $v = ImagemBiblioteca::sole();
        $this->assertSame(['video', 'a_preparar', $this->user->id], [$v->tipo, $v->estado, $v->user_id]);
        $this->assertSame($um.'fim..', File::get(VideosBiblioteca::pasta().'/'.$v->enviado));
        $this->get('/biblioteca')->assertOk()->assertSee('A preparar o vídeo');
        $this->getJson(route('biblioteca.videos.estado'))->assertJson(['a_preparar' => 1]);

        $original = VideosBiblioteca::pasta().'/'.$v->enviado;
        $this->artisan('biblioteca:videos')->assertSuccessful();
        $v->refresh();
        $this->assertSame('pronto', $v->estado, (string) $v->erro);
        $this->assertSame([1080, 1920], [$v->largura, $v->altura]); // gravado ao alto
        $this->assertFileExists($v->caminho());
        $this->assertFileDoesNotExist($original);
        $this->get('/biblioteca?tipo=video')->assertOk()->assertSee('Montagem do bastidor')->assertSee('0:08')->assertSee($v->ficheiro);
        // tira a localização e só abre ficheiros
        Process::assertRan(fn ($p) => in_array('libx264', $p->command, true) && in_array('-map_metadata', $p->command, true)
            && in_array('-protocol_whitelist', $p->command, true));

        $capa = ImagemBiblioteca::pasta().'/'.$v->capa;
        $this->assertFileExists($capa);
        $this->post(route('biblioteca.destroy', $v))->assertSessionHas('ok', 'Vídeo removido da biblioteca.');
        $this->assertFileDoesNotExist($v->caminho());
        $this->assertFileDoesNotExist($capa);
    }

    public function test_recusa_o_que_nao_e_video_ou_e_grande_demais(): void
    {
        $this->simular();
        $this->enviar('<?php echo 1; // isto não é um vídeo')->assertStatus(422);
        $this->enviar("#EXTM3U\nfile:///etc/passwd\n")->assertStatus(422);
        $this->enviar(self::MP4, 0, VideosBiblioteca::MAX_BYTES + 1)->assertStatus(422);
        $this->enviar(self::MP4, 0, 5)->assertStatus(422); // mais bytes do que disse
        $this->simular(duracao: 900);
        $this->enviar(self::MP4)->assertStatus(422)->assertJsonFragment(['message' => 'O vídeo tem mais de 5 minutos. Corte-o no telemóvel e envie só a parte que interessa.']);
        $this->assertSame(0, ImagemBiblioteca::count());
        $this->assertSame([], glob(VideosBiblioteca::pasta().'/*') ?: []);
    }

    public function test_uma_pessoa_nao_mexe_no_envio_de_outra(): void
    {
        $id = (string) Str::uuid();
        $this->enviar(self::MP4, 0, 1000, $id)->assertOk();
        $this->enviar('xxxx', strlen(self::MP4), 1000, $id, User::factory()->create())->assertOk()->assertJson(['recebido' => 0]);
        $this->assertSame(self::MP4, File::get(VideosBiblioteca::pasta()."/{$this->user->id}-{$id}.envio"));
    }

    public function test_conversao_que_falha_fica_com_o_motivo(): void
    {
        $this->simular();
        $this->enviar(self::MP4)->assertCreated();
        $this->simular(converte: false);
        $this->artisan('biblioteca:videos')->assertSuccessful();

        $v = ImagemBiblioteca::sole();
        $this->assertSame('falhou', $v->estado);
        $this->assertSame([], glob(VideosBiblioteca::pasta().'/*') ?: []);
        $this->get('/biblioteca')->assertOk()->assertSee('Não foi possível preparar')->assertSee('Invalid data');
    }

    public function test_criar_post_em_video_marca_os_reels(): void
    {
        $this->actingAs($this->user)->get(route('posts.create'))->assertOk()->assertSee('value="video"', false);
        $this->post(route('posts.store'), ['modelo' => 'aviso', 'title' => 'Feriado', 'formato' => 'video'])->assertRedirect();
        $this->assertTrue(\App\Models\Post::sole()->temReels());
        $this->post(route('posts.store'), ['modelo' => 'dica', 'title' => 'Dica', 'formato' => 'imagem'])->assertRedirect();
        $this->assertFalse(\App\Models\Post::latest('id')->first()->temReels());
    }

    public function test_videos_nao_vao_para_os_campos_dos_posts(): void
    {
        $v = ImagemBiblioteca::create(['tipo' => 'video', 'descricao' => 'Obra', 'ficheiro' => 'video-x.mp4']);
        $this->actingAs($this->user)->getJson('/biblioteca/lista?tipo=foto')->assertJsonCount(0, 'imagens');
        $this->getJson('/biblioteca/lista?tipo=video')->assertStatus(422);
        $this->post(route('biblioteca.update', $v), ['tipo' => 'foto', 'descricao' => 'Obra no Porto'])->assertSessionHas('ok');
        $this->assertSame(['video', 'Obra no Porto'], [$v->fresh()->tipo, $v->fresh()->descricao]);
        $this->post('/biblioteca', ['tipo' => 'video', 'descricao' => 'x', 'ficheiros' => [UploadedFile::fake()->image('a.png')]])->assertSessionHasErrors('tipo');
    }

    public function test_envios_a_meio_saem_ao_fim_de_um_dia_e_medidas(): void
    {
        File::ensureDirectoryExists(VideosBiblioteca::pasta());
        File::put($velho = VideosBiblioteca::pasta().'/1-a.envio', 'x');
        File::put($novo = VideosBiblioteca::pasta().'/1-b.envio', 'x');
        touch($velho, now()->subDays(2)->getTimestamp());
        $this->artisan('biblioteca:videos')->assertSuccessful();
        $this->assertFileDoesNotExist($velho);
        $this->assertFileExists($novo);

        $this->assertSame([1920, 1080], VideosBiblioteca::medidas(3840, 2160));
        $this->assertSame([1080, 1920], VideosBiblioteca::medidas(2160, 3840));
        $this->assertSame([1080, 1080], VideosBiblioteca::medidas(2160, 2160));
        $this->assertSame([640, 360], VideosBiblioteca::medidas(641, 361));
    }
}
