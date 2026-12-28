<?php

namespace App\Services;

use App\Models\Musica;
use App\Models\Post;
use App\Support\Ffmpeg;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Gera a imagem PNG de um post a partir do modelo (public/modelos) e dos dados do post (posts.design).
 * Usa um Chrome/Edge sem janela: no servidor, o chrome-headless-shell em /opt; no Windows, o Edge.
 */
class PostRenderer
{
    public const MODELOS = ['dica', 'produto', 'aviso', 'evento', 'numero', 'frase', 'montra', 'caso', 'testemunho', 'equipa'];

    /**
     * Tipos sobre pessoas e clientes reais (17 dez): só a equipa os faz. A IA nunca os escolhe (não pode inventar clientes,
     * citações nem fotos da equipa) e, ao refazer um, mantém o tipo e não mexe nos nomes (Ia\PostWriter::rever).
     */
    public const MODELOS_MANUAIS = ['caso', 'testemunho', 'equipa'];

    /** Campos com nomes de pessoas e clientes, que a IA nunca muda. */
    public const CAMPOS_PESSOAS = ['cliente', 'autor', 'cargo', 'nafoto'];

    /** Nomes dos tipos de post como aparecem no painel. */
    public const NOMES = [
        'dica' => 'Dica', 'produto' => 'Produto', 'aviso' => 'Aviso', 'evento' => 'Evento',
        'numero' => 'Número em destaque', 'frase' => 'Frase', 'montra' => 'Produto em destaque',
        'caso' => 'Caso de cliente', 'testemunho' => 'Testemunho', 'equipa' => 'Equipa e bastidores',
    ];

    public const FORMATOS = ['4:5' => [1080, 1350], '1:1' => [1080, 1080], '9:16' => [1080, 1920]];

    public const ICONES = ['escudo', 'servidor', 'nuvem', 'rede', 'energia', 'monitor', 'chip'];

    /** Dados iniciais de um modelo (resources/modelos/<modelo>.json). */
    public static function exemplo(string $modelo): array
    {
        $f = resource_path("modelos/{$modelo}.json");

        return is_file($f) ? json_decode(File::get($f), true) : ['modelo' => $modelo, 'titulo' => ''];
    }

    /** Pasta pública com as imagens (fundo, produto, parceiro) e as imagens geradas do post. */
    public static function pasta(Post $post): string
    {
        return public_path("imagens-posts/design/{$post->id}");
    }

    public static function url(Post $post): string
    {
        return asset("imagens-posts/design/{$post->id}").'/';
    }

    /** Slides de conteúdo num carrossel (o Instagram aceita 10 imagens: capa + 8 + contactos). */
    public const MAX_SLIDES = 8;

    /** Número de imagens do post: 1, ou capa + slides + contactos num carrossel. */
    public static function totalImagens(array $design): int
    {
        return ! empty($design['carrossel']) && ! empty($design['slides']) ? count($design['slides']) + 2 : 1;
    }

    /**
     * Gera o(s) PNG e devolve ['path' => capa, relativo a public/, 'slides' => [todas as imagens, por ordem,
     * só num carrossel], 'story' => versão 9:16 para os Stories (ou null), 'avisos' => [...]].
     *
     * @throws RuntimeException se o browser não existir ou não gerar as imagens
     */
    public function render(Post $post): array
    {
        $design = $post->design ?? [];
        [$largura, $altura] = self::FORMATOS[$design['formato'] ?? '4:5'] ?? self::FORMATOS['4:5'];

        $browser = $this->browser();
        $pasta = self::pasta($post);
        File::ensureDirectoryExists($pasta);
        $sessao = $this->pastaDeTrabalho();
        $modelos = $this->fileUrl(public_path('modelos')).'/';
        // Nome com parte aleatória: ninguém consegue adivinhar o endereço da imagem de um post por aprovar.
        $carimbo = now()->format('YmdHis').'-'.strtolower(Str::random(8));
        $total = self::totalImagens($design);

        // Uma página por imagem: o modelos.js desenha a capa (slide 0), os slides e os contactos.
        $paginas = [];
        for ($i = 0; $i < $total; $i++) {
            $paginas[$i] = [$design + ($total > 1 ? ['slide' => $i] : []), $largura, $altura, $i ? '-'.($i + 1) : ''];
        }
        // Stories: a mesma capa em 9:16 (sem o "Deslize", que nos Stories não faz sentido).
        if ($post->temStories() && ($design['formato'] ?? '4:5') !== '9:16') {
            $story = array_diff_key($design, array_flip(['carrossel', 'slides', 'fecho']));
            $story['formato'] = '9:16';
            $paginas['story'] = [$story, ...self::FORMATOS['9:16'], '-story'];
        }

        $trabalhos = [];
        foreach ($paginas as $i => [$dados, $w, $h, $sufixo]) {
            // Os dados entram como JSON (o modelos.js põe-nos sempre como texto, nunca como HTML).
            // < > & escapados (<…): nenhum texto do post consegue fechar ou abrir tags dentro do <script>.
            $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
            $html = '<!doctype html><html lang="pt"><head><meta charset="utf-8">'
                .'<base href="'.$this->fileUrl($pasta).'/">'
                .'<link href="'.$modelos.'modelos.css" rel="stylesheet"></head><body>'
                .'<script>window.POST = '.$json.';</script>'
                .'<script src="'.$modelos.'modelos.js"></script></body></html>';
            $chave = count($trabalhos);
            $ficheiroHtml = "{$sessao}/pagina-{$chave}.html";
            File::put($ficheiroHtml, $html);
            $nome = "post-{$carimbo}{$sufixo}.png";
            $trabalhos[$i] = [
                'nome' => $nome,
                'png' => "{$pasta}/{$nome}",
                // o browser grava na pasta de trabalho; a imagem só passa para a pasta pública no fim
                'temporario' => "{$sessao}/imagem-{$chave}.png",
                'comando' => $this->comando($browser, $ficheiroHtml, "{$sessao}/imagem-{$chave}.png", $w, $h, "{$sessao}/perfil-{$chave}"),
            ];
        }

        try {
            // Até 3 browsers ao mesmo tempo: um carrossel de 10 imagens demora pouco mais do que 3.
            $registos = [];
            foreach (array_chunk($trabalhos, 3, true) as $grupo) {
                $resultados = Process::pool(function ($pool) use ($grupo, $sessao) {
                    foreach ($grupo as $i => $t) {
                        $pool->as((string) $i)->timeout(90)
                            ->env(['HOME' => $sessao, 'XDG_CONFIG_HOME' => $sessao, 'XDG_CACHE_HOME' => $sessao])
                            ->command($t['comando']);
                    }
                })->start()->wait();
                foreach ($grupo as $i => $t) {
                    $r = $resultados[(string) $i];
                    $registos[$i] = $r->output()."\n".$r->errorOutput();
                }
            }

            foreach ($trabalhos as $i => $t) {
                if (! is_file($t['temporario'])) {
                    $qual = $i === 'story' ? ' dos Stories' : ($total > 1 ? ' '.($i + 1) : '');
                    throw new RuntimeException('O browser não gerou a imagem'.$qual.'. '.trim(mb_substr($registos[$i], 0, 500)));
                }
            }
            foreach ($trabalhos as $t) {
                File::copy($t['temporario'], $t['png']);
            }
        } finally {
            File::deleteDirectory($sessao);
        }

        $avisos = [];
        foreach ($trabalhos as $i => $t) {
            $prefixo = $i === 'story' ? 'Stories: '
                : ($total > 1 ? ($i === 0 ? 'Capa: ' : ($i === $total - 1 ? 'Contactos: ' : 'Slide '.($i + 1).': ')) : '');
            if (! str_contains($registos[$i], 'NEXUS-ESTADO:pronto')) {
                $avisos[] = $prefixo.'O modelo não terminou de montar o post. Confirme a imagem antes de a enviar.';
            }
            preg_match_all('/"NEXUS-AVISO:(.*?)", source/s', $registos[$i], $m);
            foreach ($m[1] as $aviso) {
                $avisos[] = $prefixo.$aviso;
            }
        }

        // As imagens antigas só se apagam depois de gravar as novas (Post::guardarImagens → limparGeradas).
        $caminhos = array_map(fn ($t) => "imagens-posts/design/{$post->id}/{$t['nome']}", $trabalhos);
        $story = $caminhos['story'] ?? null;
        unset($caminhos['story']);

        // Reels (16 dez): o vídeo de 10 s. Se falhar, as imagens ficam e o aviso diz porquê.
        $reel = null;
        if ($post->temReels()) {
            try {
                $reel = $this->reel($post);
            } catch (\Throwable $e) {
                report($e);
                $avisos[] = 'Reels: não foi possível fazer o vídeo. '.mb_substr($e->getMessage(), 0, 300);
            }
        }

        return ['path' => $caminhos[0], 'slides' => $total > 1 ? array_values($caminhos) : [], 'story' => $story, 'reel' => $reel, 'avisos' => $avisos];
    }

    /**
     * Apaga da pasta do post as imagens e os Reels gerados que não estão em $manter (caminhos como em image_path).
     * As imagens enviadas, as fotos e as capas do email ficam.
     */
    public static function limparGeradas(Post $post, array $manter): void
    {
        $manter = array_map('basename', array_filter($manter));
        $pasta = self::pasta($post);
        foreach ([...File::glob("{$pasta}/post-*.png"), ...File::glob("{$pasta}/reel-*.mp4")] as $ficheiro) {
            if (! in_array(basename($ficheiro), $manter, true)) {
                File::delete($ficheiro);
            }
        }
    }

    /** Duração do Reel, em segundos (escolhe-se no editor; 10 por defeito). */
    public const REEL_SEGUNDOS = 10;

    public const REEL_DURACOES = [10, 15];

    /** Animações do Reel (17 dez): o nome e o que faz, para o editor. */
    public const REEL_ESTILOS = [
        'subir' => ['Subir', 'O fundo aproxima-se; o título e o texto sobem para o lugar.'],
        'deslizar' => ['Deslizar', 'O fundo corre para o lado; o título entra pela esquerda e o texto pela direita.'],
        'suave' => ['Suave', 'O fundo afasta-se devagar; tudo aparece sem movimento, com calma.'],
    ];

    /**
     * Quando entra cada camada, em cada animação: [início, duração, deslocamento x, deslocamento y] em s e px. O fundo
     * está sempre (com o movimento da animação). Logótipo primeiro, depois o título e por fim o resto do texto.
     */
    private const REEL_ENTRADAS = [
        'subir' => ['cabeca' => [0.3, 0.6, 0, -40], 'titulo' => [0.9, 0.7, 0, 70], 'resto' => [1.6, 0.7, 0, 70]],
        'deslizar' => ['cabeca' => [0.3, 0.6, 0, 0], 'titulo' => [0.8, 0.7, -180, 0], 'resto' => [1.5, 0.7, 180, 0]],
        'suave' => ['cabeca' => [0.4, 1.2, 0, 0], 'titulo' => [1.2, 1.4, 0, 0], 'resto' => [2.4, 1.4, 0, 0]],
    ];

    /** Opções do Reel de um post (design.reel), com os valores por defeito. */
    public static function opcoesReel(Post $post): array
    {
        $o = $post->design['reel'] ?? [];

        return [
            'estilo' => isset(self::REEL_ESTILOS[$o['estilo'] ?? '']) ? $o['estilo'] : 'subir',
            'segundos' => in_array((int) ($o['segundos'] ?? 0), self::REEL_DURACOES, true) ? (int) $o['segundos'] : self::REEL_SEGUNDOS,
            'musica' => isset($o['musica']) ? (int) $o['musica'] : null,
        ];
    }

    /**
     * Reel (16 dez; animações, duração e música a 17 dez): o post em 9:16 desenhado em quatro camadas pelo browser
     * (fundo; logótipo; título; resto, as três últimas com fundo transparente) e juntas pelo ffmpeg num MP4 de 10 ou
     * 15 s, 1080×1920, 30 fps, H.264, com a música escolhida (ou som mudo: o Instagram aceita melhor vídeos com faixa
     * de som). Devolve o caminho relativo a public/.
     *
     * @throws RuntimeException se faltar o ffmpeg ou o browser, ou se não gerarem o vídeo
     */
    public function reel(Post $post): string
    {
        $ffmpeg = Ffmpeg::caminho();
        $design = array_diff_key($post->design ?? [], array_flip(['carrossel', 'slides', 'fecho']));
        $design['formato'] = '9:16';
        [$w, $h] = self::FORMATOS['9:16'];

        $browser = $this->browser();
        $pasta = self::pasta($post);
        File::ensureDirectoryExists($pasta);
        $sessao = $this->pastaDeTrabalho();
        $modelos = $this->fileUrl(public_path('modelos')).'/';
        $camadas = ['fundo', 'cabeca', 'titulo', 'resto'];

        try {
            $resultados = Process::pool(function ($pool) use ($camadas, $design, $pasta, $sessao, $modelos, $browser, $w, $h) {
                foreach ($camadas as $camada) {
                    $json = json_encode($design + ['camada' => $camada], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
                    File::put("{$sessao}/reel-{$camada}.html", '<!doctype html><html lang="pt"><head><meta charset="utf-8">'
                        .'<base href="'.$this->fileUrl($pasta).'/">'
                        .'<link href="'.$modelos.'modelos.css" rel="stylesheet"></head><body>'
                        .'<script>window.POST = '.$json.';</script>'
                        .'<script src="'.$modelos.'modelos.js"></script></body></html>');
                    $pool->as($camada)->timeout(90)
                        ->env(['HOME' => $sessao, 'XDG_CONFIG_HOME' => $sessao, 'XDG_CACHE_HOME' => $sessao])
                        ->command($this->comando($browser, "{$sessao}/reel-{$camada}.html", "{$sessao}/reel-{$camada}.png", $w, $h,
                            "{$sessao}/perfil-reel-{$camada}", $camada !== 'fundo'));
                }
            })->start()->wait();
            foreach ($camadas as $camada) {
                if (! is_file("{$sessao}/reel-{$camada}.png")) {
                    $r = $resultados[$camada];
                    throw new RuntimeException("O browser não gerou a camada \"{$camada}\" do Reel. ".trim(mb_substr($r->output()."\n".$r->errorOutput(), 0, 400)));
                }
            }

            $opcoes = self::opcoesReel($post);
            $entradas = self::REEL_ENTRADAS[$opcoes['estilo']];
            $s = $opcoes['segundos'];
            $fps = 30;
            $quadros = $s * $fps;
            // Fundo: uma imagem só, ampliada para o dobro (o movimento fica suave), com o movimento da animação.
            [$z, $x] = match ($opcoes['estilo']) {
                'deslizar' => ['1.12', "(iw-iw/zoom)*on/{$quadros}"],     // ampliado e a correr da esquerda para a direita
                'suave' => ["1.1-0.1*on/{$quadros}", 'iw/2-(iw/zoom/2)'], // a afastar-se, de 1,1 a 1
                default => ["1+0.08*on/{$quadros}", 'iw/2-(iw/zoom/2)'],  // a aproximar-se, de 1 a 1,08
            };
            $filtro = "[0:v]scale=2160:3840,zoompan=z='{$z}':x='{$x}':y='ih/2-(ih/zoom/2)'"
                .":d={$quadros}:s={$w}x{$h}:fps={$fps},setsar=1[v0]";
            $anterior = 'v0';
            $i = 1;
            foreach ($entradas as $camada => [$inicio, $duracao, $dx, $dy]) {
                // Entra a abrandar no fim (o que falta andar, ao quadrado)
                $falta = "pow(min(1,max(0,1-(t-{$inicio})/{$duracao})),2)";
                $filtro .= ";[{$i}:v]format=rgba,fade=in:st={$inicio}:d={$duracao}:alpha=1[c{$i}]"
                    .";[{$anterior}][c{$i}]overlay=x='{$dx}*{$falta}':y='{$dy}*{$falta}':eval=frame[v{$i}]";
                $anterior = "v{$i}";
                $i++;
            }
            $filtro .= ";[{$anterior}]format=yuv420p[saida]";

            $video = "{$sessao}/reel.mp4";
            $comando = [$ffmpeg, '-y', '-hide_banner', '-loglevel', 'error', '-i', "{$sessao}/reel-fundo.png"];
            foreach (array_keys($entradas) as $camada) {
                array_push($comando, '-loop', '1', '-framerate', (string) $fps, '-t', (string) $s, '-i', "{$sessao}/reel-{$camada}.png");
            }
            // Som: a música escolhida (repete-se se for curta; entra e sai devagar) ou silêncio.
            $musica = $opcoes['musica'] ? Musica::find($opcoes['musica']) : null;
            $somFicheiro = $musica && is_file($musica->caminho()) ? $musica->caminho() : null;
            if ($somFicheiro) {
                array_push($comando, ...$musica->opcoesFfmpeg(), ...['-stream_loop', '-1', '-i', $somFicheiro]);
                $fim = $s - 2;
                $filtro .= ';['.(count($entradas) + 1).":a:0]atrim=0:{$s},asetpts=PTS-STARTPTS,afade=t=in:st=0:d=0.5,afade=t=out:st={$fim}:d=2"
                    .',aformat=sample_rates=44100:channel_layouts=stereo[som]';
                $som = '[som]';
            } else {
                array_push($comando, '-f', 'lavfi', '-t', (string) $s, '-i', 'anullsrc=channel_layout=stereo:sample_rate=44100');
                $som = (count($entradas) + 1).':a';
            }
            array_push($comando,
                '-filter_complex', $filtro, '-map', '[saida]', '-map', $som,
                '-c:v', 'libx264', '-preset', 'medium', '-crf', '20', '-r', (string) $fps, '-pix_fmt', 'yuv420p',
                '-c:a', 'aac', '-b:a', '128k', '-t', (string) $s, '-movflags', '+faststart', $video);
            $r = Process::timeout(240)->run($comando);
            if (! $r->successful() || ! is_file($video) || filesize($video) < 10000) {
                throw new RuntimeException('O ffmpeg não fez o vídeo. '.trim(mb_substr($r->errorOutput(), 0, 400)));
            }

            // Nome com parte aleatória, como as imagens (os Reels antigos saem em limparGeradas).
            $nome = 'reel-'.now()->format('YmdHis').'-'.strtolower(Str::random(8)).'.mp4';
            File::copy($video, "{$pasta}/{$nome}");
        } finally {
            File::deleteDirectory($sessao);
        }

        return "imagens-posts/design/{$post->id}/{$nome}";
    }

    /** Muda quando o desenho da capa do email muda: as capas antigas são refeitas. */
    private const CAPA_EMAIL_VERSAO = 5;

    /** Capa fixa do email nos avisos: a "OUT OF OFFICE" original da newsletter (1200×800). */
    public const CAPA_EMAIL_AVISO = 'modelos/email/out-of-office.jpg';

    /** Onde começa a diagonal do cabeçalho (à esquerda): a foto começa aqui, nunca por trás do verde. */
    private const CAPA_EMAIL_TOPO_FOTO = 282;

    /**
     * Capa do email aos parceiros, no modelo da newsletter da NEXUS (1200 de largura, JPEG): o cabeçalho verde com a
     * diagonal e, logo a partir da diagonal, a foto de fundo do post INTEIRA (a altura da capa segue a proporção da
     * foto; só o canto da diagonal tapa uma ponta), com o tema do post em caixas verde-escuras (como o "OUT / OF
     * OFFICE" do original). Sem foto: o verde da marca. Fica guardada na pasta do post e só é refeita se o
     * post mudar. Devolve o caminho relativo a public/, ou null se o post ainda não foi guardado.
     *
     * @throws RuntimeException se o browser não gerar a imagem
     */
    public function capaEmail(Post $post): ?string
    {
        if (! $post->exists) {
            return null;
        }
        // Avisos de fecho e feriados: a capa é a original da newsletter (escritório da NEXUS + "OUT OF OFFICE"),
        // como no email "Esta sexta-feira estaremos encerrados" (24 nov, a pedido). As datas vão no texto do email.
        // Um aviso com a sua própria foto ("imagem_aviso" = "foto", 17 dez) leva a capa normal, com essa foto.
        if ($post->isAviso() && ($post->design['imagem_aviso'] ?? '') !== 'foto' && is_file(public_path(self::CAPA_EMAIL_AVISO))) {
            return self::CAPA_EMAIL_AVISO;
        }
        $design = $post->design ?? [];
        $pasta = self::pasta($post);
        $foto = (string) ($design['foto'] ?? $design['fundo'] ?? '');
        $foto = $foto !== '' && basename($foto) === $foto && is_file("{$pasta}/{$foto}") ? $foto : '';
        $caixas = self::caixasEmail($post);
        $chave = substr(md5(json_encode([self::CAPA_EMAIL_VERSAO, $caixas, $foto, $foto ? filemtime("{$pasta}/{$foto}") : 0,
            $design['enquadramento'] ?? 'centro'])), 0, 12);
        $relativo = "imagens-posts/design/{$post->id}/email-{$chave}.jpg";
        if (is_file(public_path($relativo))) {
            return $relativo;
        }

        File::ensureDirectoryExists($pasta);
        $sessao = $this->pastaDeTrabalho();
        try {
            $modelos = $this->fileUrl(public_path('modelos')).'/';
            // A zona da foto tem a altura da própria foto a 1200 de largura (fotos ao baixo e quadradas: inteiras).
            // Fotos muito altas (ao alto) ou muito largas aparam só as pontas (até ficarem no máximo quadradas):
            // faixas desfocadas dos lados ficavam feias. O enquadramento do post escolhe que parte fica.
            $alturaFoto = 598;
            if ($foto && ([$fw, $fh] = @getimagesize("{$pasta}/{$foto}") ?: [0, 0]) && $fw > 0) {
                $alturaFoto = max(560, min(1200, (int) round(1200 * $fh / $fw)));
            }
            $posicao = ['topo' => 'center 20%', 'baixo' => 'center 80%'][$design['enquadramento'] ?? ''] ?? 'center 50%';
            $alturaTotal = self::CAPA_EMAIL_TOPO_FOTO + $alturaFoto;
            $src = $foto ? e(rawurlencode($foto)) : '';
            $fundo = $foto
                ? '<img class="foto" src="'.$src.'" alt="" style="object-fit:cover;object-position:'.$posicao.'">'
                : '<div class="gerado"></div>';
            $linhas = implode('', array_map(fn ($c) => '<div class="caixa">'.$c.'</div>', $caixas));
            $html = '<!doctype html><html lang="pt"><head><meta charset="utf-8"><base href="'.$this->fileUrl($pasta).'/">'
                .'<style>'
                .'@font-face{font-family:Rajdhani;font-weight:700;src:url("'.$modelos.'fontes/rajdhani-700.woff2") format("woff2")}'
                .'html,body{margin:0;width:1200px;height:'.$alturaTotal.'px;overflow:hidden;background:#021a0a}'
                .'.gerado{position:absolute;left:0;top:0;width:1200px;height:'.$alturaTotal.'px}'
                // A foto começa onde começa a diagonal: o cabeçalho só tapa o canto da diagonal à direita,
                // nunca a metade de cima da foto (antes a foto ia de 0 a 800 e o verde escondia o que importava).
                .'.foto,.tom{position:absolute;left:0;top:'.self::CAPA_EMAIL_TOPO_FOTO.'px;width:1200px;height:'.$alturaFoto.'px}'
                .'.tom{background:linear-gradient(180deg,rgba(2,26,10,0) 40%,rgba(2,26,10,.35) 100%)}'
                .'.gerado{background:radial-gradient(circle at 78% 72%,#13a24c 0%,#06602c 38%,#022d14 75%,#021a0a 100%)}'
                .'.gerado:after{content:"";position:absolute;inset:0;background-image:linear-gradient(rgba(255,255,255,.06) 1px,transparent 1px),'
                .'linear-gradient(90deg,rgba(255,255,255,.06) 1px,transparent 1px);background-size:60px 60px}'
                .'.cabecalho{position:absolute;left:0;top:0;width:1200px}'
                .'.caixas{position:absolute;left:188px;bottom:100px;display:flex;flex-direction:column;align-items:flex-start;gap:22px}'
                .'.caixa{background:#004d31;color:#fff;font:700 64px/1 Rajdhani,sans-serif;text-transform:uppercase;letter-spacing:1px;'
                .'padding:22px 24px 14px;border-radius:12px;white-space:nowrap}'
                .'.caixa b{color:#3dff7a;font-weight:700}'
                .'</style></head><body>'.$fundo.'<div class="tom"></div>'
                .'<img class="cabecalho" src="'.$modelos.'email/cabecalho.png" alt="">'
                .'<div class="caixas">'.$linhas.'</div>'
                // As caixas não podem passar da margem direita nem subir até à diagonal: a letra diminui até caber.
                .'<script>document.fonts.ready.then(function(){var c=document.querySelector(".caixas"),t=64;'
                .'function cabe(){var r=c.getBoundingClientRect();return r.right<=1140&&r.top>=440}'
                .'while(!cabe()&&t>34){t-=2;c.querySelectorAll(".caixa").forEach(function(e){e.style.fontSize=t+"px"})}'
                .'console.log("NEXUS-ESTADO:pronto")});</script>'
                .'</body></html>';
            File::put("{$sessao}/email.html", $html);
            $png = "{$sessao}/email.png";
            $r = Process::timeout(90)->path($sessao) // corre na pasta de trabalho (o browser não chega a outras)
                ->env(['HOME' => $sessao, 'XDG_CONFIG_HOME' => $sessao, 'XDG_CACHE_HOME' => $sessao])
                ->run($this->comando($this->browser(), "{$sessao}/email.html", $png, 1200, $alturaTotal, "{$sessao}/perfil"));
            if (! is_file($png)) {
                throw new RuntimeException('O browser não gerou a capa do email. '.trim(mb_substr($r->errorOutput(), 0, 300)));
            }
            // JPEG: a foto em PNG pesaria mais de 1 MB no email.
            $img = imagecreatefrompng($png);
            imagejpeg($img, public_path($relativo), 86);
            imagedestroy($img);
        } finally {
            File::deleteDirectory($sessao);
        }
        foreach (File::glob("{$pasta}/email-*.jpg") as $antiga) {
            if (basename($antiga) !== basename($relativo)) {
                File::delete($antiga);
            }
        }

        return $relativo;
    }

    /**
     * Texto das caixas da capa do email: o tema do post (o rodapé da imagem, ex.: "UPS & Proteção") em uma ou duas
     * caixas, como "OUT / OF OFFICE". Já em HTML seguro; *palavra* fica a verde.
     *
     * @return string[]
     */
    public static function caixasEmail(Post $post): array
    {
        $d = $post->design ?? [];
        $tema = trim((string) ($d['rodape'] ?? '')) ?: (self::NOMES[$d['modelo'] ?? ''] ?? 'NEXUS');
        $tema = mb_substr(preg_replace('/\s+/u', ' ', $tema), 0, 40);
        $palavras = explode(' ', $tema);
        if (count($palavras) === 1) {
            $linhas = [$tema];
        } elseif (($e = array_search('&', $palavras, true)) !== false && $e > 0 && $e < count($palavras) - 1) {
            $linhas = [implode(' ', array_slice($palavras, 0, $e + 1)), implode(' ', array_slice($palavras, $e + 1))];
        } else {
            $linhas = [$palavras[0], implode(' ', array_slice($palavras, 1))];
        }

        return array_map(fn ($l) => preg_replace('/\*([^*]+)\*/u', '<b>$1</b>', e($l)), $linhas);
    }

    /**
     * Pasta de trabalho só deste render (páginas HTML e imagens antes de irem para a pasta pública).
     * No servidor fica em RENDER_PASTA, partilhada com o utilizador que corre o browser (RENDER_UTILIZADOR),
     * que não consegue ler o .env nem o resto da aplicação. Cada render tem a sua: dois ao mesmo tempo não se atrapalham.
     */
    /** Pasta só deste trabalho, onde o browser pode ler e escrever. Quem a pede apaga-a no fim. */
    public function pastaDeTrabalho(): string
    {
        $base = config('services.render.pasta') ?: storage_path('app/render');
        File::ensureDirectoryExists($base);
        // restos de renders interrompidos (ex.: o servidor reiniciou a meio) saem ao fim de uma hora
        foreach (File::glob(rtrim($base, '/\\').'/r-*') as $antiga) {
            if (is_dir($antiga) && filemtime($antiga) < time() - 3600) {
                File::deleteDirectory($antiga);
            }
        }
        $sessao = rtrim($base, '/\\').DIRECTORY_SEPARATOR.'r-'.strtolower(Str::random(16));
        File::ensureDirectoryExists($sessao);
        if (config('services.render.utilizador')) {
            @chmod($sessao, 02770); // o grupo do browser escreve aqui (a pasta base tem o grupo dele)
        }

        return $sessao;
    }

    /**
     * Tira a "fotografia" de várias páginas (3 de cada vez) para "{$sessao}/<nome>.png" (ou jpeg, três vezes mais rápido:
     * é o das montagens, que têm centenas e por isso correm com menos prioridade do que o resto do servidor).
     *
     * @param  array<string, array{html: string, transparente: bool}>  $paginas
     *
     * @throws RuntimeException se o browser não gerar alguma
     */
    public function fotografar(string $sessao, array $paginas, int $largura, int $altura, string $extensao = 'png'): void
    {
        $browser = $this->browser();
        foreach (array_chunk($paginas, 3, true) as $grupo) {
            // De vez em quando um browser encrava: as imagens que faltarem fazem-se outra vez, uma só vez.
            for ($vez = 1; $vez <= 2; $vez++) {
                $faltam = array_filter($grupo, fn ($nome) => ! is_file("{$sessao}/{$nome}.{$extensao}"), ARRAY_FILTER_USE_KEY);
                if (! $faltam) {
                    break;
                }
                $resultados = [];
                try {
                    $resultados = Process::pool(function ($pool) use ($faltam, $sessao, $browser, $largura, $altura, $vez, $extensao) {
                        foreach ($faltam as $nome => $pagina) {
                            File::put("{$sessao}/{$nome}.html", $pagina['html']);
                            $pool->as($nome)->timeout($vez === 1 ? 45 : 90)
                                ->env(['HOME' => $sessao, 'XDG_CONFIG_HOME' => $sessao, 'XDG_CACHE_HOME' => $sessao])
                                ->command([...($extensao === 'jpeg' && PHP_OS_FAMILY !== 'Windows' ? ['nice', '-n', '15'] : []),
                                    ...$this->comando($browser, "{$sessao}/{$nome}.html", "{$sessao}/{$nome}.{$extensao}", $largura, $altura,
                                        "{$sessao}/perfil-{$nome}-{$vez}", $pagina['transparente'])]);
                        }
                    })->start()->wait();
                } catch (ProcessTimedOutException $e) {
                    report($e);
                }
            }
            foreach (array_keys($grupo) as $nome) {
                if (! is_file("{$sessao}/{$nome}.{$extensao}")) {
                    $r = $resultados[$nome] ?? null;
                    throw new RuntimeException("O browser não gerou a imagem \"{$nome}\". ".($r ? trim(mb_substr($r->output()."\n".$r->errorOutput(), 0, 200)) : 'Demorou demasiado.'));
                }
            }
        }
    }

    private function comando(string $browser, string $html, string $png, int $largura, int $altura, string $perfil, bool $transparente = false): array
    {
        // No servidor o browser corre com um utilizador próprio, sem acesso às chaves da aplicação
        // (se um dia houver uma falha do Chrome numa imagem, quem a explorar não chega ao .env).
        $utilizador = config('services.render.utilizador');
        $comando = $utilizador ? ['sudo', '-n', '-u', $utilizador, $browser] : [$browser];
        if (str_contains(strtolower(basename($browser)), 'msedge') || str_contains(strtolower(basename($browser)), 'chrome.exe')) {
            $comando[] = '--headless=new';
        }
        array_push($comando,
            '--disable-gpu', '--hide-scrollbars', '--force-device-scale-factor=1',
            '--virtual-time-budget=10000', '--allow-file-access-from-files',
            "--window-size={$largura},{$altura}",
            '--enable-logging=stderr', '--v=0',
            '--screenshot='.$png,
        );
        if ($transparente) {
            $comando[] = '--default-background-color=00000000'; // camadas do Reel
        }
        if (! $utilizador) {
            // perfil só deste browser (o Edge do Windows precisa; com outro utilizador o Chrome usa um temporário)
            $comando[] = '--user-data-dir='.$perfil;
        }
        if (PHP_OS_FAMILY !== 'Windows') {
            // O utilizador da app não tem as permissões que a sandbox do Chrome pede; o conteúdo é só o nosso modelo.
            $comando[] = '--no-sandbox';
        }
        $comando[] = $this->fileUrl($html);

        return $comando;
    }

    /** Só guarda os campos que os modelos conhecem, com limites de tamanho (editor do painel e IA). */
    public static function limparDesign(array $d, Post $post): array
    {
        $texto = fn ($v, int $max) => is_scalar($v) ? mb_substr(trim(str_replace("\r", '', (string) $v)), 0, $max) : '';

        $limpo = [
            'modelo' => in_array($d['modelo'] ?? '', self::MODELOS, true) ? $d['modelo'] : 'dica',
            'formato' => isset(self::FORMATOS[$d['formato'] ?? '']) ? $d['formato'] : '4:5',
        ];
        foreach (['numero' => 4, 'titulo' => 300, 'texto' => 600, 'rodape' => 80, 'site' => 60,
            'cta' => 80, 'data' => 80, 'hora' => 40, 'fecho' => 80, 'cliente' => 80, 'autor' => 60, 'cargo' => 90, 'nafoto' => 100] as $campo => $max) {
            if (isset($d[$campo]) && ($v = $texto($d[$campo], $max)) !== '') {
                $limpo[$campo] = $v;
            }
        }
        // Foto de fundo (qualquer tipo): enquadramento (para não cortar caras) e intensidade do tom verde.
        if (in_array($d['enquadramento'] ?? '', ['topo', 'centro', 'baixo'], true)) {
            $limpo['enquadramento'] = $d['enquadramento'];
        }
        if (in_array($d['tom'] ?? '', ['nenhum', 'suave', 'forte'], true)) {
            $limpo['tom'] = $d['tom'];
        }
        // Aviso com a foto de fundo em vez da imagem "OUT OF OFFICE" (17 dez)
        if (($d['imagem_aviso'] ?? '') === 'foto') {
            $limpo['imagem_aviso'] = 'foto';
        }
        // Tamanho da letra (17 dez) e a foto que estava antes da última troca ("muda para a imagem anterior")
        if (in_array($d['tamanho_letra'] ?? '', ['pequena', 'grande'], true)) {
            $limpo['tamanho_letra'] = $d['tamanho_letra'];
        }
        if (is_string($d['foto_anterior'] ?? null) && basename($d['foto_anterior']) === $d['foto_anterior']) {
            $limpo['foto_anterior'] = $d['foto_anterior'];
        }
        if (in_array($d['icone'] ?? '', self::ICONES, true)) {
            $limpo['icone'] = $d['icone'];
        }
        if (! empty($d['pontos']) && is_array($d['pontos'])) {
            foreach (array_slice($d['pontos'], 0, 4) as $p) {
                if (is_array($p)) {
                    if (($t = $texto($p['texto'] ?? '', 90)) !== '') {
                        $limpo['pontos'][] = ['destaque' => $texto($p['destaque'] ?? '', 12), 'texto' => $t];
                    }
                } elseif (($v = $texto($p, 90)) !== '') {
                    $limpo['pontos'][] = $v;
                }
            }
        }
        if (! empty($d['evento']) && is_array($d['evento'])) {
            foreach (['dia' => 4, 'mes' => 12, 'hora' => 40, 'local' => 80] as $campo => $max) {
                if (($v = $texto($d['evento'][$campo] ?? '', $max)) !== '') {
                    $limpo['evento'][$campo] = $v;
                }
            }
        }
        // Carrossel (feed: 4:5 ou 1:1): capa + um slide por ponto + contactos.
        if (! empty($d['carrossel']) && $limpo['formato'] !== '9:16' && is_array($d['slides'] ?? null)) {
            $slides = [];
            foreach (array_slice($d['slides'], 0, self::MAX_SLIDES) as $s) {
                if (! is_array($s)) {
                    continue;
                }
                $slide = array_filter([
                    'destaque' => $texto($s['destaque'] ?? '', 12),
                    'titulo' => $texto($s['titulo'] ?? '', 120),
                    'texto' => $texto($s['texto'] ?? '', 400),
                ], fn ($v) => $v !== '');
                if (isset($slide['titulo']) || isset($slide['texto'])) {
                    $slides[] = $slide;
                }
            }
            if ($slides) {
                $limpo['carrossel'] = true;
                $limpo['slides'] = $slides;
            }
        }
        if (empty($limpo['carrossel'])) {
            unset($limpo['fecho']);
        }
        // Opções do Reel (animação, duração e música), escolhidas no passo "Publicação" do editor.
        if (is_array($d['reel'] ?? null)) {
            $reel = array_filter([
                'estilo' => isset(self::REEL_ESTILOS[$d['reel']['estilo'] ?? '']) ? $d['reel']['estilo'] : null,
                'segundos' => in_array((int) ($d['reel']['segundos'] ?? 0), self::REEL_DURACOES, true) ? (int) $d['reel']['segundos'] : null,
                'musica' => ($m = (int) ($d['reel']['musica'] ?? 0)) > 0 ? $m : null,
            ]);
            if ($reel) {
                $limpo['reel'] = $reel;
            }
        }
        // Para o botão "Outra foto": a pesquisa usada e as fotos do banco já usadas neste post.
        if (isset($d['pesquisa']) && ($v = $texto($d['pesquisa'], 80)) !== '') {
            $limpo['pesquisa'] = $v;
        }
        if (! empty($d['pesquisas']) && is_array($d['pesquisas'])) {
            $limpo['pesquisas'] = array_values(array_slice(array_filter(array_map(fn ($p) => $texto($p, 80), $d['pesquisas'])), -10));
        }
        if (! empty($d['fotos_usadas']) && is_array($d['fotos_usadas'])) {
            $limpo['fotos_usadas'] = array_values(array_slice(array_unique(array_filter(array_map('intval', $d['fotos_usadas']))), -50));
        }
        // Imagens: só ficheiros que existem na pasta do post.
        foreach (['foto', 'fundo', 'produto', 'parceiro'] as $campo) {
            $nome = (string) ($d[$campo] ?? '');
            if (preg_match('/^[a-z0-9-]+\.(png|jpg|webp)$/', $nome) && is_file(self::pasta($post).'/'.$nome)) {
                $limpo[$campo] = $nome;
            }
        }

        return $limpo;
    }

    private function browser(): string
    {
        $configurado = config('services.render.browser');
        $candidatos = $configurado ? [$configurado] : [
            '/opt/chrome-headless-shell/chrome-headless-shell',
            'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe',
            'C:\Program Files\Microsoft\Edge\Application\msedge.exe',
        ];
        foreach ($candidatos as $c) {
            if (is_file($c)) {
                return $c;
            }
        }

        throw new RuntimeException('Não encontrei o browser para gerar imagens (RENDER_BROWSER no .env).');
    }

    public function fileUrl(string $caminho): string
    {
        $caminho = str_replace('\\', '/', $caminho);

        $partes = array_map(
            fn ($p) => preg_match('/^[A-Za-z]:$/', $p) ? $p : rawurlencode($p), // "C:" fica como está
            explode('/', ltrim($caminho, '/'))
        );

        return 'file:///'.implode('/', $partes);
    }
}
