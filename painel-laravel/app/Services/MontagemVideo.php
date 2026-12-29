<?php

namespace App\Services;

use App\Models\ImagemBiblioteca;
use App\Models\Musica;
use App\Models\Post;
use App\Support\Autocolantes;
use App\Support\Ffmpeg;
use App\Support\LinhaMontagem;
use App\Support\Miniatura;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Montagens (28 dez): um post em vídeo feito com os vídeos e fotos da biblioteca que a equipa escolhe (ex.: o recap do
 * ano). 1080×1920, 30 fps, para os Reels e o Facebook. Tudo no servidor e sem custos, e sem textos feitos por IA.
 *
 * Os tempos vêm de App\Support\LinhaMontagem, com os cortes na batida da música. O browser desenha todos os quadros com o
 * motor dos estilos (public/modelos/montagem-motor.js, o mesmo do ensaio) e o ffmpeg junta-os e põe o som.
 */
class MontagemVideo
{
    public const MAX_CENAS = 20;

    /** Três minutos (29 dez, a pedido; eram 90 s). Cada segundo de vídeo custa vários ao servidor. */
    public const MAX_SEGUNDOS = 180;

    /** A partir daqui o Instagram pode deixar de o mostrar no separador Reels (fica no perfil e no feed): o editor avisa. */
    public const SEGUNDOS_REELS = 90;

    /** O Instagram recusa vídeos com mais de 300 MB: nos compridos a qualidade máxima baixa para caber. */
    private const MAX_MEGABITS = 2200;

    public const MIN_CENA = 0.5;

    public const MAX_FOTO = 10.0;

    public const MAX_TEXTO = 80;

    /** Quantas ordens de efeitos diferentes ("Baralhar efeitos"; a função "vez" do motor). */
    public const VARIACOES = 1000;

    public const SEGUNDOS_ABERTURA = 2.5;

    public const SEGUNDOS_FECHO = 3.0;

    /** Como um vídeo deitado (ou uma foto) entra no ecrã ao alto. */
    public const ENQUADRAMENTOS = [
        'centro' => 'Encher o ecrã (centro)',
        'esquerda' => 'Encher o ecrã (lado esquerdo)',
        'direita' => 'Encher o ecrã (lado direito)',
        'inteiro' => 'Mostrar tudo, com fundo desfocado',
    ];

    private const LARGURA = 1080;

    private const ALTURA = 1920;

    /** Quantos quadros do vídeo vão em cada folha que o browser fotografa (colunas e linhas). */
    private const FOLHA = [4, 2];

    /** Segundos de vídeo a mais de cada lado de uma cena, para as transições (o ensaio usa o mesmo). */
    public const FOLGA = 0.6;

    private const MAX_TENTATIVAS = 3;

    public function __construct(private PostRenderer $renderer, private VideosBiblioteca $videos) {}

    /** @return array{cenas: list<array<string, mixed>>, abertura: string, fecho: bool, musica: ?int, som: bool, estilo: string, ritmo: bool, variacao: int} */
    public static function vazia(): array
    {
        return ['cenas' => [], 'abertura' => '', 'fecho' => true, 'musica' => null, 'som' => false, 'estilo' => 'batida', 'ritmo' => true, 'variacao' => 0];
    }

    /** O que o editor manda, só com o que existe na biblioteca e com os tempos dentro do que cada vídeo tem. */
    public static function limpar(array $m): array
    {
        $texto = fn (mixed $v): string => is_scalar($v) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $v)), 0, self::MAX_TEXTO) : '';
        $numero = fn (mixed $v, float $defeito): float => is_numeric($v) ? round((float) $v, 1) : $defeito;
        $recebidas = array_slice(array_values(array_filter((array) ($m['cenas'] ?? []), is_array(...))), 0, self::MAX_CENAS);
        $itens = self::itens($recebidas);

        $cenas = [];
        foreach ($recebidas as $c) {
            $item = $itens->get((int) ($c['id'] ?? 0));
            if (! $item) {
                continue; // foi removido da biblioteca, ou não serve para montagens
            }
            if ($item->eVideo()) {
                $total = max(self::MIN_CENA, floor((float) $item->duracao * 10) / 10);
                $inicio = min(max(0.0, $numero($c['inicio'] ?? 0, 0.0)), $total - self::MIN_CENA);
                $duracao = min(max(self::MIN_CENA, $numero($c['duracao'] ?? 3, 3.0)), $total - $inicio);
            } else {
                $inicio = 0.0;
                $duracao = min(max(self::MIN_CENA, $numero($c['duracao'] ?? 3, 3.0)), self::MAX_FOTO);
            }
            $cena = [
                'id' => $item->id,
                'inicio' => round($inicio, 1),
                'duracao' => round($duracao, 1),
                'texto' => $texto($c['texto'] ?? ''),
                'enquadramento' => isset(self::ENQUADRAMENTOS[$c['enquadramento'] ?? '']) ? $c['enquadramento'] : 'centro',
            ];
            // Só quando há autocolante, para as montagens que não o usam não contarem como mudadas.
            if (is_string($c['autocolante'] ?? null) && isset(Autocolantes::LISTA[$c['autocolante']])) {
                $cena['autocolante'] = $c['autocolante'];
                $cena['canto'] = is_string($c['canto'] ?? null) && isset(Autocolantes::CANTOS[$c['canto']]) ? $c['canto'] : array_key_first(Autocolantes::CANTOS);
            }
            $cenas[] = $cena;
        }

        return [
            'cenas' => $cenas,
            'abertura' => $texto($m['abertura'] ?? ''),
            'fecho' => (bool) ($m['fecho'] ?? true),
            'musica' => Musica::whereKey((int) ($m['musica'] ?? 0))->value('id'),
            'som' => (bool) ($m['som'] ?? false),
            'estilo' => is_string($m['estilo'] ?? null) && isset(LinhaMontagem::ESTILOS[$m['estilo']]) ? $m['estilo'] : 'batida',
            'ritmo' => (bool) ($m['ritmo'] ?? true),
            'variacao' => is_numeric($m['variacao'] ?? null) ? abs((int) $m['variacao']) % self::VARIACOES : 0,
        ];
    }

    /** Quando começa e acaba cada parte (ver LinhaMontagem). */
    public static function linha(array $m): array
    {
        $m += self::vazia();
        $musica = $m['ritmo'] && $m['musica'] ? Musica::find($m['musica']) : null;

        return LinhaMontagem::fazer($m, self::itens($m['cenas']), $musica?->batida(), self::SEGUNDOS_ABERTURA, self::SEGUNDOS_FECHO);
    }

    /** Duração do vídeo todo, com a abertura e o fecho. */
    public static function segundos(array $m): float
    {
        return round(self::linha($m)['total'] / LinhaMontagem::FPS, 1);
    }

    /** O momento que serve de capa: a abertura com o título ou a primeira cena, já com a frase à vista. */
    public static function segundoDaCapa(array $m): float
    {
        return ($m['abertura'] ?? '') !== '' ? 2.0 : round(self::linha($m)['partes'][0]['ate'] / LinhaMontagem::FPS * 0.75, 1);
    }

    /** Vídeos e fotos da biblioteca usados nestas cenas (só os que servem para montagens). */
    public static function itens(array $cenas): Collection
    {
        return ImagemBiblioteca::whereIn('id', array_map(fn ($c) => (int) ($c['id'] ?? 0), $cenas))
            ->whereIn('tipo', [ImagemBiblioteca::VIDEO, 'foto'])->where('estado', ImagemBiblioteca::PRONTO)
            ->get()->keyBy('id');
    }

    /**
     * Faz o vídeo de um post e guarda-o. Demora uns minutos: se entretanto alguém mudou a montagem, este vídeo
     * já não serve e apaga-se (o post continua "a fazer", com a versão nova).
     */
    public function fazer(Post $post): void
    {
        $pedido = $post->montagem_pedido;
        Post::withoutTimestamps(fn () => $post->increment('montagem_tentativas'));
        try {
            if ($post->montagem_tentativas > self::MAX_TENTATIVAS) {
                throw new RuntimeException('O vídeo parou a meio várias vezes. Tente com menos cenas.');
            }
            $novo = $this->gerar($post);
        } catch (\Throwable $e) {
            report($e);
            Post::whereKey($post->id)->where('montagem_pedido', $pedido)->update([
                'montagem_estado' => Post::MONTAGEM_FALHOU,
                'montagem_erro' => mb_substr($e instanceof RuntimeException ? $e->getMessage() : 'Não consegui fazer o vídeo.', 0, 300),
            ]);

            return;
        }

        $guardado = DB::transaction(function () use ($post, $pedido, $novo): bool {
            $atual = Post::whereKey($post->id)->lockForUpdate()->first();
            if (! $atual || $atual->montagem_pedido !== $pedido || ! $atual->isEditable()) {
                return false;
            }

            return $atual->update([
                'image_path' => $novo['path'], 'video_reel' => $novo['reel'], 'image_alt' => $post->title,
                'montagem_estado' => Post::MONTAGEM_PRONTA, 'montagem_erro' => null,
            ]);
        });
        if ($guardado) {
            PostRenderer::limparGeradas($post, [$novo['path'], $novo['reel']]);
        } else {
            File::delete([public_path($novo['path']), public_path($novo['reel'])]);
            if (! Post::whereKey($post->id)->exists()) {
                File::deleteDirectory(PostRenderer::pasta($post)); // o post foi eliminado enquanto o vídeo era feito
            }
        }
        $post->refresh();
    }

    /**
     * Gera o vídeo e a capa na pasta do post.
     *
     * @return array{path: string, reel: string}
     *
     * @throws RuntimeException com um motivo que se pode mostrar no painel
     */
    protected function gerar(Post $post): array
    {
        $m = ($post->montagem ?? []) + self::vazia();
        $itens = self::itens($m['cenas']);
        if (! $m['cenas']) {
            throw new RuntimeException('A montagem ainda não tem vídeos nem fotos.');
        }
        foreach ($m['cenas'] as $i => $c) {
            $item = $itens->get($c['id']);
            if (! $item || ! is_file($item->caminho())) {
                throw new RuntimeException('O vídeo ou a foto da cena '.($i + 1).' já não está na biblioteca. Tire essa cena e guarde outra vez.');
            }
        }
        if (! $this->videos->haEspaco(1024 * 1024 * 1024)) {
            throw new RuntimeException('O servidor está quase sem espaço. Apague vídeos antigos da biblioteca.');
        }

        $sessao = $this->renderer->pastaDeTrabalho();
        try {
            $linha = self::linha($m);
            $this->desenhar($sessao, $m, $itens, $linha);
            $this->juntar($sessao, $m, $itens, $linha);

            // Nomes com parte aleatória, como nos outros posts (os antigos saem em limparGeradas).
            $pasta = PostRenderer::pasta($post);
            File::ensureDirectoryExists($pasta);
            $marca = now()->format('YmdHis').'-'.Str::lower(Str::random(8));
            File::copy("{$sessao}/montagem.mp4", "{$pasta}/reel-{$marca}.mp4");
            File::copy("{$sessao}/capa.png", "{$pasta}/post-{$marca}.png");
        } finally {
            File::deleteDirectory($sessao);
        }
        $base = "imagens-posts/design/{$post->id}";

        return ['path' => "{$base}/post-{$marca}.png", 'reel' => "{$base}/reel-{$marca}.mp4"];
    }

    /**
     * O browser desenha todos os quadros do vídeo com o motor (public/modelos/montagem-motor.js), o mesmo do ensaio do
     * editor. Vão vários em cada folha, porque o que demora é abrir o browser; juntar() separa-os.
     */
    private function desenhar(string $sessao, array $m, Collection $itens, array $linha): void
    {
        // O browser só lê a pasta de trabalho, por isso leva uma cópia de cada foto (e, dos vídeos, da capa e dos quadros).
        $ficheiros = $cenas = $formas = [];
        foreach ($m['cenas'] as $i => $c) {
            $item = $itens->get($c['id']);
            if (! isset($ficheiros[$item->id])) {
                $original = 'imagens-posts/biblioteca/'.($item->eVideo() ? $item->capa : $item->ficheiro);
                $caminho = Miniatura::caminho($original, $item->razao() > 1 ? (int) min(3200, 2000 * $item->razao()) : 1440);
                if (! $caminho) {
                    throw new RuntimeException('Falta a imagem da cena '.($i + 1).'. Tire essa cena e guarde outra vez.');
                }
                $ficheiros[$item->id] = "item-{$item->id}.".pathinfo($caminho, PATHINFO_EXTENSION);
                File::copy($caminho, "{$sessao}/{$ficheiros[$item->id]}");
                $formas[$item->id] = ['video' => $item->eVideo(), 'razao' => round($item->razao(), 3), 'duracao' => (float) $item->duracao];
            }
            $cenas[] = ['foto' => $ficheiros[$item->id], 'video' => $item->eVideo() ? $this->quadros($sessao, $i, $c, $item, $linha) : null];
        }

        $modelos = $this->renderer->fileUrl(public_path('modelos')).'/';
        $dados = json_encode(['montagem' => $m, 'linha' => $linha, 'itens' => $formas, 'cenas' => $cenas, 'logo' => $modelos.'logo-nexus.png',
            'autocolantes' => Autocolantes::paraMotor($modelos)],
            JSON_HEX_TAG | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        File::put("{$sessao}/dados.js", "window.FOLHA = {$dados};");

        [$colunas, $linhas] = self::FOLHA;
        $paginas = [];
        for ($n = 0; $n * $colunas * $linhas < $linha['total']; $n++) {
            $paginas[sprintf('folha-%04d', $n)] = ['transparente' => false, 'html' => '<!doctype html><html lang="pt"><head><meta charset="utf-8">'
                .'<link href="'.$modelos.'montagem.css" rel="stylesheet"><style>body{margin:0;background:#000}</style></head><body>'
                .'<script src="'.$modelos.'montagem-motor.js"></script><script src="dados.js"></script>'
                ."<script>MontagemMotor.folha(window.FOLHA, {$n}, {$colunas}, {$linhas});</script></body></html>"];
        }
        $this->renderer->fotografar($sessao, $paginas, $colunas * self::LARGURA, $linhas * self::ALTURA, 'jpeg');
    }

    /**
     * Os quadros de um vídeo que se veem numa cena, com uma folga para as transições de cada lado.
     *
     * @return array{nome: string, inicio: float, quantos: int} inicio: o segundo da cena (negativo) do primeiro quadro
     */
    private function quadros(string $sessao, int $i, array $cena, ImagemBiblioteca $item, array $linha): array
    {
        $parte = collect($linha['partes'])->firstWhere('cena', $i);
        $de = max(0.0, $cena['inicio'] - self::FOLGA);
        $antes = $cena['inicio'] - $de;
        $dura = $antes + ($parte['ate'] - $parte['de']) / LinhaMontagem::FPS + self::FOLGA;
        $this->ffmpeg(['-ss', sprintf('%.3F', $de), '-protocol_whitelist', 'file', '-f', 'mov', '-i', $item->caminho(), '-t', sprintf('%.3F', $dura),
            '-an', '-vf', 'fps='.LinhaMontagem::FPS, '-q:v', '3', "{$sessao}/video-{$i}-%05d.jpeg"],
            "{$sessao}/video-{$i}-00001.jpeg", 'Não consegui abrir o vídeo da cena '.($i + 1).'.');

        return ['nome' => "video-{$i}-", 'inicio' => -round($antes, 3), 'quantos' => count(File::glob("{$sessao}/video-{$i}-*.jpeg"))];
    }

    /** Separa os quadros das folhas, põe o som dos vídeos e a música, e tira a capa. */
    private function juntar(string $sessao, array $m, Collection $itens, array $linha): void
    {
        $fps = LinhaMontagem::FPS;
        [$colunas, $linhas] = self::FOLHA;
        $s = sprintf('%.3F', $linha['total'] / $fps);
        $entradas = ['-framerate', $fps.'/'.($colunas * $linhas), '-i', "{$sessao}/folha-%04d.jpeg",
            '-f', 'lavfi', '-t', $s, '-i', 'anullsrc=channel_layout=stereo:sample_rate=48000'];
        // As folhas são JPEG (cores do bt601); o vídeo fica em bt709, como os do telemóvel.
        $filtros = ["[0:v]untile={$colunas}x{$linhas},scale=in_color_matrix=bt601:in_range=pc:out_color_matrix=bt709:out_range=tv,setsar=1,format=yuv420p[v]"];
        $sons = '[1:a]';
        $n = 2;
        foreach ($m['som'] ? $linha['partes'] : [] as $p) {
            $cena = $m['cenas'][$p['cena'] ?? -1] ?? null;
            $item = $cena ? $itens->get($cena['id']) : null;
            if (! $item?->eVideo() || ! $this->videos->analisar($item->caminho())['som']) {
                continue;
            }
            $dura = ($p['ate'] - $p['de']) / $fps;
            array_push($entradas, '-ss', sprintf('%.3F', $cena['inicio']), '-t', sprintf('%.3F', $dura), '-protocol_whitelist', 'file', '-f', 'mov', '-i', $item->caminho());
            $filtros[] = "[{$n}:a:0]asetpts=PTS-STARTPTS,aresample=48000,aformat=channel_layouts=stereo,afade=t=in:d=0.06,afade=t=out:st=".sprintf('%.3F', max(0, $dura - 0.06))
                .':d=0.06,adelay='.(int) round(1000 * $p['de'] / $fps).":all=1[s{$n}]";
            $sons .= "[s{$n}]";
            $n++;
        }
        $musica = $m['musica'] ? Musica::find($m['musica']) : null;
        if ($musica && is_file($musica->caminho())) {
            array_push($entradas, ...$musica->opcoesFfmpeg(), ...['-stream_loop', '-1', '-i', $musica->caminho()]);
            // Com o som dos vídeos, a música fica mais baixa, por trás.
            $filtros[] = "[{$n}:a:0]atrim=".$linha['musica'].':'.sprintf('%.3F', $linha['musica'] + (float) $s).',asetpts=PTS-STARTPTS,aresample=48000,aformat=channel_layouts=stereo,volume='.($m['som'] ? '0.35' : '1')
                .',afade=t=in:d=0.3,afade=t=out:st='.sprintf('%.2F', max(0, (float) $s - 2)).":d=2[s{$n}]";
            $sons .= "[s{$n}]";
            $n++;
        }
        $filtros[] = $sons.'amix=inputs='.($n - 1).':duration=first:normalize=0,alimiter=limit=0.95[som]';

        $megabits = min(14, (int) floor(self::MAX_MEGABITS / (float) $s));
        $video = "{$sessao}/montagem.mp4";
        $this->ffmpeg([...$entradas, '-filter_complex', implode(';', $filtros), '-map', '[v]', '-map', '[som]',
            '-frames:v', (string) $linha['total'], '-r', (string) $fps, '-threads', '3',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '19', '-maxrate', "{$megabits}M", '-bufsize', (2 * $megabits).'M', '-g', '60', '-pix_fmt', 'yuv420p',
            '-color_primaries', 'bt709', '-color_trc', 'bt709', '-colorspace', 'bt709',
            '-c:a', 'aac', '-b:a', '160k', '-ar', '48000', '-t', $s, '-movflags', '+faststart', $video], $video, 'Não consegui juntar o vídeo.');
        $capa = "{$sessao}/capa.png";
        $this->ffmpeg(['-ss', sprintf('%.2F', self::segundoDaCapa($m)), '-i', $video, '-frames:v', '1', '-update', '1', $capa],
            $capa, 'Não consegui tirar a capa do vídeo.');
    }

    private function ffmpeg(array $argumentos, string $resultado, string $erro): void
    {
        // Com menos prioridade: o servidor é partilhado com as outras apps.
        $calma = PHP_OS_FAMILY === 'Windows' ? [] : ['nice', '-n', '15'];
        $r = Process::timeout(1500)->run([...$calma, Ffmpeg::caminho(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error', '-filter_threads', '2', ...$argumentos]);
        if (! $r->successful() || ! is_file($resultado) || filesize($resultado) === 0) {
            Log::error('Montagem: '.$erro, ['ffmpeg' => mb_substr($r->errorOutput(), 0, 2000)]);
            throw new RuntimeException($erro);
        }
    }
}
