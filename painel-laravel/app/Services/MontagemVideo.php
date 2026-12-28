<?php

namespace App\Services;

use App\Models\ImagemBiblioteca;
use App\Models\Musica;
use App\Models\Post;
use App\Support\Ffmpeg;
use App\Support\LinhaMontagem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Montagens (28 dez): um post em vídeo feito com os vídeos e fotos da biblioteca que a equipa escolhe (ex.: o recap do
 * ano). 1080×1920, 30 fps, para os Reels e o Facebook. Tudo no servidor e sem custos: o browser desenha os textos, o
 * logótipo, a abertura e o fecho (os textos nunca são feitos por IA) e o ffmpeg corta, junta e põe a música.
 *
 * Os cortes, os movimentos e as transições vêm de App\Support\LinhaMontagem, com os cortes na batida da música. Cada
 * parte é gravada à parte, já com o movimento e as frases, e no fim juntam-se com as transições, o logótipo e a música.
 */
class MontagemVideo
{
    public const MAX_CENAS = 20;

    /** Mais do que isto e o Instagram mostra menos o Reel (e o servidor demora mais a fazê-lo). */
    public const MAX_SEGUNDOS = 90;

    public const MIN_CENA = 0.5;

    public const MAX_FOTO = 10.0;

    public const MAX_TEXTO = 80;

    /** Quantas ordens de efeitos diferentes (ver LinhaMontagem::vez). */
    public const VARIACOES = 1000;

    public const SEGUNDOS_ABERTURA = 2.5;

    public const SEGUNDOS_FECHO = 3.0;

    /** Como um vídeo deitado (ou uma foto) entra no ecrã ao alto. */
    public const ENQUADRAMENTOS = [
        'centro' => 'Encher o ecrã (centro)',
        'esquerda' => 'Encher o ecrã (lado esquerdo)',
        'direita' => 'Encher o ecrã (lado direito)',
        'inteiro' => 'Mostrar tudo, numa moldura',
    ];

    private const LARGURA = 1080;

    private const ALTURA = 1920;

    private const FPS = 30;

    /** Cada foto da abertura fica no ecrã estes segundos, por trás do título. */
    private const RAJADA = 0.3;

    private const MAX_TENTATIVAS = 3;

    public function __construct(private PostRenderer $renderer, private VideosBiblioteca $videos) {}

    /** @return array{cenas: list<array<string, mixed>>, abertura: string, fecho: bool, musica: ?int, som: bool, estilo: string, ritmo: bool, variacao: int} */
    public static function vazia(): array
    {
        return ['cenas' => [], 'abertura' => '', 'fecho' => true, 'musica' => null, 'som' => false, 'estilo' => 'dinamico', 'ritmo' => true, 'variacao' => 0];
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
            $cenas[] = [
                'id' => $item->id,
                'inicio' => round($inicio, 1),
                'duracao' => round($duracao, 1),
                'texto' => $texto($c['texto'] ?? ''),
                'enquadramento' => isset(self::ENQUADRAMENTOS[$c['enquadramento'] ?? '']) ? $c['enquadramento'] : 'centro',
            ];
        }

        return [
            'cenas' => $cenas,
            'abertura' => $texto($m['abertura'] ?? ''),
            'fecho' => (bool) ($m['fecho'] ?? true),
            'musica' => Musica::whereKey((int) ($m['musica'] ?? 0))->value('id'),
            'som' => (bool) ($m['som'] ?? false),
            'estilo' => is_string($m['estilo'] ?? null) && isset(LinhaMontagem::ESTILOS[$m['estilo']]) ? $m['estilo'] : 'dinamico',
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
        return ($m['abertura'] ?? '') !== '' ? 1.5 : round(min(1.0, self::linha($m)['partes'][0]['ate'] / LinhaMontagem::FPS * 0.7), 1);
    }

    /** Vídeos e fotos da biblioteca usados nestas cenas (só os que servem para montagens). */
    public static function itens(array $cenas): Collection
    {
        return ImagemBiblioteca::whereIn('id', array_map(fn ($c) => (int) ($c['id'] ?? 0), $cenas))
            ->whereIn('tipo', [ImagemBiblioteca::VIDEO, 'foto'])->where('estado', ImagemBiblioteca::PRONTO)
            ->get()->keyBy('id');
    }

    /**
     * Faz o vídeo de um post e guarda-o. Demora um ou dois minutos: se entretanto alguém mudou a montagem, este vídeo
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
        if (! $this->videos->haEspaco(200 * 1024 * 1024)) {
            throw new RuntimeException('O servidor está quase sem espaço. Apague vídeos antigos da biblioteca.');
        }

        $sessao = $this->renderer->pastaDeTrabalho();
        try {
            $linha = self::linha($m);
            $this->desenhar($sessao, $m, $itens);
            foreach ($linha['partes'] as $k => $parte) {
                $this->filmar($sessao, $k, $parte, $m, $itens, $linha);
            }
            $this->juntar($sessao, $linha, $m);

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

    /** O browser desenha o que não é vídeo: as fotos, o logótipo, as frases, a abertura, o fecho e as faixas. */
    private function desenhar(string $sessao, array $m, Collection $itens): void
    {
        $modelos = $this->renderer->fileUrl(public_path('modelos')).'/';
        $pagina = fn (string $corpo, bool $transparente = true, int $zoom = 1): array => [
            'html' => '<!doctype html><html lang="pt"><head><meta charset="utf-8"><link href="'.$modelos.'montagem.css" rel="stylesheet">'
                .'<style>body{margin:0;zoom:'.$zoom.'}</style></head><body>'.$corpo.'</body></html>',
            'transparente' => $transparente,
        ];
        $estilo = LinhaMontagem::ESTILOS[$m['estilo']];
        $tela = fn (string $classe, string $corpo): string => '<div class="tela e-'.$m['estilo'].' '.$classe.'">'.$corpo.'</div>';
        $logo = '<div class="logo"><img src="'.$modelos.'logo-nexus.png" alt=""><span>IT SOLUTIONS</span></div>';
        // Um ficheiro por frase, com três telas umas por baixo das outras: em cada uma só se vê um bocado, no seu lugar.
        $frase = function (string $texto, string $classe) use ($estilo, $tela): string {
            $blocos = LinhaMontagem::blocos($texto, $estilo['blocos']);
            $telas = '';
            foreach (array_keys($blocos) as $j) {
                $spans = [];
                foreach ($blocos as $k => $b) {
                    $spans[] = '<span class="'.($k === $j ? '' : 'outro ').($k && $k === count($blocos) - 1 ? 'realce' : '').'">'.e($b).'</span>';
                }
                $telas .= $tela($classe, '<p class="frase '.self::tamanhoDaFrase($texto).'">'.implode(' ', $spans).'</p>');
            }

            return $telas;
        };
        // O browser só lê a pasta de trabalho, por isso leva uma cópia de cada foto.
        $copia = function (string $caminho, string $nome) use ($sessao): string {
            $nome .= '.'.pathinfo($caminho, PATHINFO_EXTENSION);
            File::copy($caminho, "{$sessao}/{$nome}");

            return '<img src="'.$nome.'" alt="">';
        };

        $telas = ['logo' => $pagina($tela('', $logo)), 'sombra' => $pagina($tela('', '<i class="sombra"></i>')), 'cartao' => $pagina($tela('cartao', ''), false)];
        $frases = $fotos = [];
        if ($m['abertura'] !== '') {
            $frases['titulo'] = $pagina($frase($m['abertura'], 'titulo'));
            $capas = [];
            foreach ($estilo['abertura'] === 'cartao' ? [] : $this->rajada($m, $itens) as $k => $caminho) {
                $capas[] = $copia($caminho, "capa-{$k}");
            }
            if ($estilo['abertura'] === 'rajada') {
                foreach ($capas as $k => $capa) {
                    $telas["rajada-{$k}"] = $pagina($tela('rajada', $capa), false);
                }
            } elseif ($capas) {
                // 5 fotos deixavam um buraco: repete-se a primeira
                $capas = count($capas) === 5 ? [...$capas, $capas[0]] : $capas;
                $telas['mosaico'] = $pagina($tela('rajada mosaico'.(count($capas) > 3 ? ' duas' : ''), implode('', $capas)), false);
            }
        }
        foreach ($m['cenas'] as $i => $c) {
            if ($c['texto'] !== '') {
                $frases["texto-{$i}"] = $pagina($frase($c['texto'], ''));
            }
            $item = $itens->get($c['id']);
            if ($item->eVideo()) {
                continue;
            }
            $img = $copia($item->caminho(), "original-{$i}");
            // Ao dobro, para não perder definição quando a imagem se aproxima.
            if (LinhaMontagem::inteiro($m, $c)) {
                $telas["foto-{$i}"] = $pagina($tela('foto fundo', $img), false);
                $fotos["moldura-{$i}"] = $pagina($tela('moldura'.($item->razao() < 0.8 ? ' alta' : '').($i % 2 ? ' par' : ''), $img), true, 2);
            } else {
                $fotos["foto-{$i}"] = $pagina($tela('foto '.$c['enquadramento'], $img), false, 2);
            }
        }
        if ($m['fecho']) {
            $frases['fecho'] = $pagina($tela('fim', $logo).$tela('fim', '<p class="lema">We make IT for you</p>').$tela('fim', '<p class="site">nexus-solutions.pt</p>'));
        }

        [$w, $h] = [self::LARGURA, self::ALTURA];
        $this->renderer->fotografar($sessao, $telas, $w, $h);
        $this->renderer->fotografar($sessao, $frases, $w, 3 * $h);
        $this->renderer->fotografar($sessao, $fotos, 2 * $w, 2 * $h);
        $this->renderer->fotografar($sessao, ['faixa' => $pagina('<div class="faixa"><i></i><i></i><i></i><i></i></div>')], 3100, $h);
    }

    /**
     * As fotos que passam por trás do título (de um vídeo, a capa), até 6.
     *
     * @return list<string>
     */
    private function rajada(array $m, Collection $itens): array
    {
        $caminhos = [];
        foreach ($m['cenas'] as $c) {
            $item = $itens->get($c['id']);
            $caminho = $item->eVideo() ? ImagemBiblioteca::pasta().'/'.$item->capa : $item->caminho();
            if (is_file($caminho)) {
                $caminhos[$caminho] = true;
            }
        }

        return array_slice(array_keys($caminhos), 0, 6);
    }

    private static function tamanhoDaFrase(string $texto): string
    {
        return match (true) {
            mb_strlen($texto) <= 20 => 'grande',
            mb_strlen($texto) <= 45 => 'media',
            default => 'pequena',
        };
    }

    /** Grava uma parte (a abertura, uma cena ou o fecho) com o movimento e as frases, incluindo o que se vê nas transições. */
    private function filmar(string $sessao, int $k, array $parte, array $m, Collection $itens, array $linha): void
    {
        [$w, $h, $fps] = [self::LARGURA, self::ALTURA, self::FPS];
        $estilo = LinhaMontagem::ESTILOS[$m['estilo']];
        $quadros = $parte['sai'] - $parte['entra'];
        $s = sprintf('%.3F', $quadros / $fps);
        $margem = ($parte['de'] - $parte['entra']) / $fps; // o que se vê antes do corte, durante a transição
        $n = fn (float $v): string => sprintf('%.5F', $v);

        // O empurrão ao entrar e a "batida" com a música, a somar ao zoom. $t é o tempo dentro da parte.
        $vida = function (string $t, float $quanto = 1.0) use ($estilo, $linha, $parte, $fps, $n): string {
            $z = $estilo['entrada'] ? '+'.$n($estilo['entrada'] * $quanto)."*exp(-8*{$t})" : '';
            if ($estilo['pulso'] && $linha['batida']) {
                $desde = $parte['entra'] / $fps - $linha['compasso'] + 8 * $linha['batida'];
                $z .= '+'.$n($estilo['pulso'] * $quanto)."*exp(-6*mod({$t}+".$n($desde).','.$n($linha['batida']).'))';
            }

            return $z;
        };
        $zoom = fn (string $z, string $x = '0.5', string $y = '0.5', ?int $d = null): string => "zoompan=z='{$z}':x='(iw-iw/zoom)*({$x})':y='(ih-ih/zoom)*({$y})':d=".($d ?? $quadros).":s={$w}x{$h}:fps={$fps}";
        $cor = 'scale=out_color_matrix=bt709:out_range=tv,setsar=1,format=yuv420p';
        $viva = ',eq=contrast='.$n($estilo['cor'][0]).':saturation='.$n($estilo['cor'][1]);
        $p = "(on/{$quadros})";
        $entradas = $filtros = [];
        $entra = function (array $opcoes) use (&$entradas): int {
            $entradas[] = $opcoes;

            return count($entradas) - 1;
        };
        $som = null;

        if ($parte['tipo'] === 'cena') {
            $c = $m['cenas'][$parte['cena']];
            $item = $itens->get($c['id']);
            $inteiro = LinhaMontagem::inteiro($m, $c);
            if ($item->eVideo()) {
                // Começa um pouco antes, para o corte cair no segundo escolhido; se não houver, o primeiro quadro fica parado.
                $inicio = max(0.0, $c['inicio'] - $margem);
                $falta = $n($margem - ($c['inicio'] - $inicio));
                $v = $entra(['-ss', sprintf('%.3F', $inicio), '-t', sprintf('%.2F', $quadros / $fps + 1), '-protocol_whitelist', 'file', '-f', 'mov', '-i', $item->caminho()]);
                $base = "[{$v}:v:0]setpts=PTS-STARTPTS,fps={$fps}";
                $fixa = "tpad=start_mode=clone:start_duration={$falta}:stop_mode=clone:stop_duration=3,trim=end_frame={$quadros}";
                [$lado, $baixo, $corDaBorda] = $estilo['borda'];
                $x = ['esquerda' => '0', 'direita' => 'iw-ow'][$c['enquadramento']] ?? '(iw-ow)/2';
                $filtros[] = $inteiro
                    ? "{$base},{$fixa},split[a][b];[a]scale=270:480:force_original_aspect_ratio=increase,crop=270:480,gblur=sigma=9,scale={$w}:{$h},setsar=1,eq=brightness=-0.16:saturation=1.3[f];"
                        .'[b]scale=1000:1300:force_original_aspect_ratio=decrease:force_divisible_by=2,setsar=1,pad=iw+'.(2 * $lado).':ih+'.($lado + $baixo).":{$lado}:{$lado}:color={$corDaBorda}[c]".';[f][c]overlay=(W-w)/2:H*0.45-h/2,format=yuv420p'.$viva.','.$zoom('1'.$vida('(on/30)', 0.6), d: 1).',setsar=1[v]'
                    : "{$base},{$fixa},scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h}:{$x}:(ih-oh)/2,setsar=1,format=yuv420p".$viva.','.$zoom('1.001'.$vida('(on/30)'), d: 1).',setsar=1[v]';
                if ($m['som'] && $this->videos->analisar($item->caminho())['som']) {
                    $som = "[{$v}:a:0]asetpts=PTS-STARTPTS,aresample=48000,aformat=sample_fmts=s16:channel_layouts=stereo,adelay=".(int) round(1000 * (float) $falta).':all=1,apad,atrim=0:'.$s;
                }
            } else {
                $foto = $entra(['-i', "{$sessao}/foto-{$parte['cena']}.png"]);
                if ($inteiro) {
                    $moldura = $entra(['-i', "{$sessao}/moldura-{$parte['cena']}.png"]);
                    // A moldura está desenhada a 80%: 1.25 é o tamanho certo, e cresce desde os 80% quando entra.
                    $salto = $estilo['entrada'] ? '-0.25*exp(-9*(on/30))' : '';
                    $filtros[] = "[{$foto}:v]".$zoom("1.02+0.1*{$p}").','.$cor.'[f]';
                    $filtros[] = "[{$moldura}:v]format=yuva444p,".$zoom("1.25+0.05*{$p}{$salto}".($estilo['entrada'] ? '+'.substr($vida('(on/30)', 0.7), 1) : '')).',scale=out_color_matrix=bt709:out_range=tv,format=yuva420p[c]';
                    $filtros[] = '[f][c]overlay=0:0,format=yuv420p'.$viva.'[v]';
                } else {
                    $mov = LinhaMontagem::MOVIMENTOS[$parte['movimento']];
                    $de = fn (array $par): string => $n($par[0]).($par[1] === $par[0] ? '' : sprintf('%+.5F', $par[1] - $par[0])."*{$p}");
                    $filtros[] = "[{$foto}:v]".$zoom($de($mov['zoom']).$vida('(on/30)'), $de($mov['x']), $de($mov['y'])).','.$cor.$viva.'[v]';
                }
            }
            $frase = $c['texto'] !== '' ? ["texto-{$parte['cena']}", count(LinhaMontagem::blocos($c['texto'], $estilo['blocos']))] : null;
        } elseif ($parte['tipo'] === 'abertura' && $estilo['abertura'] === 'rajada' && ($fotos = glob("{$sessao}/rajada-*.png"))) {
            $partes = '';
            $vezes = (int) ceil($quadros / $fps / self::RAJADA);
            for ($j = 0; $j < $vezes; $j++) {
                $i = $entra(['-loop', '1', '-framerate', (string) $fps, '-t', sprintf('%.3F', self::RAJADA), '-i', $fotos[$j % count($fotos)]]);
                $partes .= "[{$i}:v]";
            }
            $filtros[] = $partes."concat=n={$vezes}:v=1:a=0,".$zoom('1.02+0.16*exp(-9*mod(on/30,'.self::RAJADA.'))', d: 1).','.$cor.$viva.'[v]';
            $frase = ['titulo', count(LinhaMontagem::blocos($m['abertura'], $estilo['blocos']))];
        } elseif ($parte['tipo'] === 'abertura' && is_file("{$sessao}/mosaico.png")) {
            $mosaico = $entra(['-i', "{$sessao}/mosaico.png"]);
            $filtros[] = "[{$mosaico}:v]".$zoom("1.25-0.2*{$p}").','.$cor.$viva.'[v]';
            $frase = ['titulo', count(LinhaMontagem::blocos($m['abertura'], $estilo['blocos']))];
        } else {
            $cartao = $entra(['-i', "{$sessao}/cartao.png"]);
            $filtros[] = "[{$cartao}:v]".$zoom("1+0.12*{$p}").','.$cor.'[v]';
            $frase = $parte['tipo'] === 'abertura' ? ['titulo', count(LinhaMontagem::blocos($m['abertura'], $estilo['blocos']))] : ['fecho', 3];
        }

        $anterior = 'v';
        if ($parte['tipo'] === 'cena') { // por baixo das frases
            $i = $entra(['-i', "{$sessao}/sombra.png"]);
            $filtros[] = "[{$i}:v]format=yuva420p[sombra];[v][sombra]overlay=0:0[vs]";
            $anterior = 'vs';
        }
        if ($frase) {
            [$ficheiro, $blocos] = $frase;
            $suave = $estilo['frases'] === 'suave';
            // Nos estilos suaves os bocados aparecem devagar (precisa da imagem em todos os quadros, por causa do "fade").
            $i = $entra([...($suave ? ['-loop', '1', '-framerate', (string) $fps, '-t', $s] : []), '-i', "{$sessao}/{$ficheiro}.png"]);
            $nomes = array_map(fn ($j) => "[t{$j}]", range(0, $blocos - 1));
            $filtros[] = "[{$i}:v]scale=out_color_matrix=bt709:out_range=tv,format=yuva420p,split={$blocos}".implode('', $nomes);
            foreach ($nomes as $j => $nome) {
                $em = $margem + 0.06 + ['suave' => 0.3, 'corte' => 0.16, 'bocados' => 0.11][$estilo['frases']] * $j;
                $filtro = $nome."crop={$w}:{$h}:0:".($j * $h);
                if ($suave) {
                    $filtro .= ',fade=in:st='.$n($em).':d=0.45:alpha=1';
                    $sitio = "x=0:y='50*pow(min(1,max(0,1-(t-".$n($em).")/0.5)),2)'";
                } elseif ($estilo['frases'] === 'corte') {
                    $sitio = "x=0:y=0:enable='gte(t,".$n($em).")'";
                } else {
                    [$x, $y] = LinhaMontagem::ENTRADAS[$parte['tipo'] === 'cena' ? LinhaMontagem::vez($parte['cena'], 3, $m['variacao']) : 2][$j];
                    $falta = '(1-('.self::saltinho('min(1,max(0,(t-'.$n($em).')/0.38))').'))';
                    $sitio = "x='{$x}*{$falta}':y='{$y}*{$falta}':enable='gte(t,".$n($em).")'";
                }
                $filtros[] = "{$filtro}[u{$j}]";
                $filtros[] = "[{$anterior}][u{$j}]overlay={$sitio}:eval=frame[w{$j}]";
                $anterior = "w{$j}";
            }
        }
        if ($som) {
            $filtros[] = $som.'[som]';
        } else {
            $i = $entra(['-f', 'lavfi', '-t', $s, '-i', 'anullsrc=channel_layout=stereo:sample_rate=48000']);
        }

        $video = "{$sessao}/parte-{$k}.mkv";
        $this->ffmpeg([...array_merge(...$entradas), '-filter_complex', implode(';', $filtros), '-map', "[{$anterior}]", '-map', $som ? '[som]' : "{$i}:a",
            '-frames:v', (string) $quadros, '-t', $s, '-r', (string) $fps, '-threads', '2',
            '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '12', '-pix_fmt', 'yuv420p',
            '-color_primaries', 'bt709', '-color_trc', 'bt709', '-colorspace', 'bt709', '-c:a', 'pcm_s16le', $video],
            $video, 'Não consegui preparar a parte '.($k + 1).' do vídeo.');
    }

    /** Chega ao lugar, passa um bocadinho e volta (easeOutBack). */
    private static function saltinho(string $u): string
    {
        return "1+2.4*pow({$u}-1,3)+1.4*pow({$u}-1,2)";
    }

    /** Junta as partes com as transições, põe o logótipo, as faixas e a música, e tira a capa. */
    private function juntar(string $sessao, array $linha, array $m): void
    {
        $fps = self::FPS;
        $partes = $linha['partes'];
        $n = count($partes);
        $entradas = $filtros = $borroes = $faixas = $cortes = [];
        $sons = '';
        foreach ($partes as $k => $p) {
            array_push($entradas, '-i', "{$sessao}/parte-{$k}.mkv");
            $filtros[] = "[{$k}:v]settb=1/{$fps},setpts=N,format=yuv420p[p{$k}]";
            $filtros[] = "[{$k}:a]atrim=start=".sprintf('%.4F', ($p['de'] - $p['entra']) / $fps).':duration='.sprintf('%.4F', ($p['ate'] - $p['de']) / $fps).',asetpts=PTS-STARTPTS'
                .($m['som'] ? ',afade=t=in:d=0.06' : '')."[s{$k}]";
            $sons .= "[s{$k}]";
        }
        $v = 'p0';
        for ($k = 1; $k < $n; $k++) {
            $p = $partes[$k];
            $dura = 2 * ($p['de'] - $p['entra']);
            $tipo = ['esquerda' => 'slideleft', 'direita' => 'slideright', 'cima' => 'slideup', 'baixo' => 'slidedown', 'zoom' => 'zoomin',
                'circulo' => 'circleopen', 'flash' => 'fadewhite', 'preto' => 'fadeblack', 'abre' => 'vertopen', 'abre_alto' => 'horzopen',
                'limpa_esquerda' => 'wipeleft', 'limpa_direita' => 'wiperight', 'limpa_cima' => 'wipeup'][$p['transicao']] ?? 'fade';
            $filtros[] = "[{$v}][p{$k}]xfade=transition={$tipo}:duration=".sprintf('%.5F', $dura / $fps).':offset='.sprintf('%.5F', $p['entra'] / $fps)."[x{$k}]";
            $v = "x{$k}";
            $entre = fn (float $de, float $ate): string => 'between(t,'.sprintf('%.4F,%.4F', $de / $fps, $ate / $fps).')';
            if (in_array($p['transicao'], ['esquerda', 'direita'], true)) {
                $borroes['sizeX=46:sizeY=1'][] = $entre($p['entra'] + 0.5, $p['entra'] + $dura - 0.5);
            } elseif (in_array($p['transicao'], ['cima', 'baixo'], true)) {
                $borroes['sizeX=1:sizeY=46'][] = $entre($p['entra'] + 0.5, $p['entra'] + $dura - 0.5);
            } elseif ($p['transicao'] === 'desfoca') {
                $borroes['sizeX=30:sizeY=30'][] = $entre($p['entra'] + 0.5, $p['entra'] + $dura - 0.5);
            } elseif ($p['transicao'] === 'faixas') {
                $faixas[] = $p['de'];
            }
            if (LinhaMontagem::ESTILOS[$m['estilo']]['cores'] && $p['tipo'] === 'cena') {
                $cortes[] = $entre($p['de'] - 0.5, $p['de'] + 3.5);
            }
        }
        // O arrasto dos "chicotes" e, nalguns estilos, as cores a desencontrarem-se um instante em cada corte.
        $efeitos = [];
        foreach ($borroes as $tamanho => $quando) {
            $efeitos[] = "avgblur={$tamanho}:enable='".implode('+', $quando)."'";
        }
        if ($cortes) {
            $efeitos[] = "chromashift=cbh=-16:crh=16:enable='".implode('+', $cortes)."'";
        }
        $filtros[] = "[{$v}]".implode(',', $efeitos ?: ['null']).'[junto]';

        // O logótipo fica quieto por cima de tudo, menos do fecho, que tem o seu.
        $ate = end($partes)['tipo'] === 'fecho' ? end($partes)['entra'] : $linha['total'];
        array_push($entradas, '-i', "{$sessao}/logo.png", '-i', "{$sessao}/faixa.png");
        $filtros[] = "[{$n}:v]scale=out_color_matrix=bt709:out_range=tv,format=yuva420p[logo]";
        $filtros[] = "[junto][logo]overlay=0:0:enable='lt(t,".sprintf('%.4F', $ate / $fps - 0.01).")'[v0]";
        $v = 'v0';
        if ($faixas) {
            // De fora à direita até fora à esquerda em 18 quadros, com o corte a meio.
            $x = $quando = '';
            foreach ($faixas as $de) {
                $inicio = sprintf('%.4F', ($de - 9) / $fps);
                $x .= "if(between(t,{$inicio},".sprintf('%.4F', ($de + 9) / $fps)."),1080-4180*(t-{$inicio})/0.6,";
                $quando .= ($quando ? '+' : '')."between(t,{$inicio},".sprintf('%.4F', ($de + 9) / $fps).')';
            }
            $filtros[] = '['.($n + 1).':v]scale=out_color_matrix=bt709:out_range=tv,format=yuva420p[faixa]';
            $filtros[] = "[v0][faixa]overlay=x='{$x}3000".str_repeat(')', count($faixas))."':y=0:enable='{$quando}'[v1]";
            $v = 'v1';
        }

        $filtros[] = "{$sons}concat=n={$n}:v=0:a=1[cenas]";
        $s = sprintf('%.3F', $linha['total'] / $fps);
        $som = '[cenas]';
        $musica = $m['musica'] ? Musica::find($m['musica']) : null;
        if ($musica && is_file($musica->caminho())) {
            array_push($entradas, ...$musica->opcoesFfmpeg(), ...['-stream_loop', '-1', '-i', $musica->caminho()]);
            // Com o som dos vídeos, a música fica mais baixa, por trás.
            $filtros[] = '['.($n + 2).':a:0]atrim='.$linha['musica'].':'.sprintf('%.3F', $linha['musica'] + (float) $s).',asetpts=PTS-STARTPTS,aresample=48000,aformat=channel_layouts=stereo,volume='.($m['som'] ? '0.35' : '1')
                .',afade=t=in:d=0.3,afade=t=out:st='.sprintf('%.2F', max(0, (float) $s - 2)).':d=2[musica]';
            $filtros[] = '[cenas][musica]amix=inputs=2:duration=first:normalize=0,alimiter=limit=0.95[som]';
            $som = '[som]';
        }
        $video = "{$sessao}/montagem.mp4";
        $this->ffmpeg([...$entradas, '-filter_complex', implode(';', $filtros), '-map', "[{$v}]", '-map', $som,
            '-frames:v', (string) $linha['total'], '-r', (string) $fps, '-threads', '3',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '19', '-maxrate', '14M', '-bufsize', '28M', '-g', '60', '-pix_fmt', 'yuv420p',
            '-color_primaries', 'bt709', '-color_trc', 'bt709', '-colorspace', 'bt709',
            '-c:a', 'aac', '-b:a', '160k', '-ar', '48000', '-t', $s, '-movflags', '+faststart', $video], $video, 'Não consegui juntar as partes do vídeo.');
        $capa = "{$sessao}/capa.png";
        $this->ffmpeg(['-ss', sprintf('%.2F', self::segundoDaCapa($m)), '-i', $video, '-frames:v', '1', '-update', '1', $capa],
            $capa, 'Não consegui tirar a capa do vídeo.');
    }

    private function ffmpeg(array $argumentos, string $resultado, string $erro): void
    {
        // Com menos prioridade: o servidor é partilhado com as outras apps.
        $calma = PHP_OS_FAMILY === 'Windows' ? [] : ['nice', '-n', '15'];
        $r = Process::timeout(600)->run([...$calma, Ffmpeg::caminho(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error', '-filter_threads', '2', ...$argumentos]);
        if (! $r->successful() || ! is_file($resultado) || filesize($resultado) === 0) {
            Log::error('Montagem: '.$erro, ['ffmpeg' => mb_substr($r->errorOutput(), 0, 2000)]);
            throw new RuntimeException($erro);
        }
    }
}
