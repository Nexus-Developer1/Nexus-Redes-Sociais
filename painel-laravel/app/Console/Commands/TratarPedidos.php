<?php

namespace App\Console\Commands;

use App\Models\ImagemBiblioteca;
use App\Models\Post;
use App\Models\PostRequest;
use App\Notifications\PostParaAprovar;
use App\Services\BancoFotos;
use App\Services\FotoDeUrl;
use App\Services\Ia\ClienteIa;
use App\Services\Ia\FotosIa;
use App\Services\Ia\PostWriter;
use App\Services\PostRenderer;
use App\Support\AnexosPedido;
use App\Support\DiaLivre;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Trata sozinho do trabalho que antes esperava pelo Claude (corre a cada minuto no servidor):
 *  - pedidos novos de "Pedir um post"  → a IA escreve o post, o servidor gera a imagem, vai para "Para aprovar";
 *  - "Pedir alteração" em posts feitos com os modelos → a IA refaz os textos e o post volta à fila.
 * Nunca aprova nem publica. Sem IA configurada não faz nada.
 */
class TratarPedidos extends Command
{
    protected $signature = 'post:tratar-pedidos {--max=3 : Máximo de pedidos/alterações por execução}';

    protected $description = 'A IA cria os posts pedidos no painel e refaz os que têm alteração pedida';

    public function handle(ClienteIa $ia, PostWriter $escritor, PostRenderer $renderer): int
    {
        if (! $ia->configurado()) {
            $this->line('IA não configurada (IA_CHAVE): nada a fazer.');

            return self::SUCCESS;
        }

        $this->soltarPresos();
        $restam = (int) $this->option('max');

        foreach (PostRequest::where('status', 'new')->oldest()->limit($restam)->get() as $pedido) {
            $restam--;
            $this->criar($pedido, $escritor, $renderer);
        }

        if ($restam > 0) {
            $alteracoes = Post::where('status', Post::REVISING)
                ->whereNotNull('design')->whereNotNull('change_request')
                ->oldest('updated_at')->limit($restam)->get();
            foreach ($alteracoes as $post) {
                $this->rever($post, $escritor, $renderer);
            }
        }

        return self::SUCCESS;
    }

    private function criar(PostRequest $pedido, PostWriter $escritor, PostRenderer $renderer): void
    {
        $pedido->update(['status' => 'in_progress', 'error' => null]);
        $post = null;
        // Pedido feito a partir de uma ideia do calendário ("A IA faz este post"): o post é essa ideia.
        $ideia = $pedido->post_id ? Post::whereKey($pedido->post_id)->whereIn('status', [Post::IDEA, Post::CREATING])->first() : null;

        try {
            $r = $escritor->criar($pedido->topic, $pedido->publish_at, (bool) $pedido->carrossel);
            // Sem data escolhida por quem pediu: o dia da IA, se estiver livre, ou o próximo dia útil livre
            // (os posts das notícias juntavam-se todos no mesmo dia e hora). Avisos e eventos ficam com a data da IA.
            if (! $pedido->publish_at && ! $ideia && $r['publicar_em'] && ! in_array($r['design']['modelo'] ?? null, ['aviso', 'evento'], true)) {
                $r['publicar_em'] = DiaLivre::aPartirDe($r['publicar_em']);
            }

            $dados = [
                'title' => $r['titulo_interno'],
                'caption' => $r['legenda'],
                'networks' => Post::comStories($r['redes']), // posts novos do Instagram vão também para os Stories
                'scheduled_at' => $r['publicar_em'],
                'status' => Post::CREATING,
                'source' => ($ideia ? 'Ideia do calendário feita pela IA' : 'Pedido de '.($pedido->user?->name ?? 'alguém'))
                    .': “'.$pedido->topic.'”'
                    .($pedido->carrossel && empty($r['design']['carrossel']) ? ' · Foi pedido em carrossel, mas a IA não fez os slides: use “Carrossel” no Editar.' : ''),
                'design' => ['formato' => $r['design']['formato'] ?? '4:5'],
            ];
            if ($ideia) {
                // A IA demorou: confirmar que ninguém descartou a ideia entretanto.
                if (! in_array($ideia->refresh()->status, [Post::IDEA, Post::CREATING], true)) {
                    $pedido->update(['status' => 'failed', 'error' => 'A ideia foi descartada ou mudou enquanto a IA trabalhava.']);

                    return;
                }
                $ideia->update($dados);
                $post = $ideia;
            } else {
                $post = Post::create($dados);
            }
            $design = $r['design'];
            // Produto e parceiro escolhidos pela IA na biblioteca: copia as imagens oficiais para o post.
            foreach (['produto' => $r['produto_biblioteca'] ?? 0, 'parceiro' => $r['parceiro_biblioteca'] ?? 0] as $campo => $id) {
                $img = $id ? ImagemBiblioteca::where('tipo', ImagemBiblioteca::PARA_CAMPO[$campo])->find($id) : null;
                if ($img) {
                    $design[$campo] = $img->copiarPara($post);
                }
            }
            if (($design['modelo'] ?? '') === 'montra' && empty($design['produto'])) {
                $design['modelo'] = 'produto'; // sem a foto do produto, o "produto em destaque" não faz sentido
            }
            // Com a foto do produto, o fundo fica limpo; senão procura-se uma foto de fundo.
            if (empty($design['produto'])) {
                $design = $this->comFotoDaNoticia($post, $design, $pedido->linkDaNoticia(), $r['pesquisa_imagem'] ?? '')
                    ?? $this->comFoto($post, $design, $r['pesquisa_imagem'] ?? '');
            }
            $this->montar($post, $design, $renderer);
            $this->paraAprovacao($post, 'auto_created');

            $pedido->update(['status' => 'done', 'post_id' => $post->id]);
            $this->info("Pedido #{$pedido->id} → post #{$post->id}: {$post->title}");
        } catch (Throwable $e) {
            report($e);
            if ($ideia) {
                // a ideia fica como estava (se ninguém a descartou entretanto)
                Post::whereKey($ideia->id)->where('status', Post::CREATING)->update(['status' => Post::IDEA]);
            } else {
                $post?->delete();
            }
            if (str_contains($e->getMessage(), 'erro 429')) {
                // Limite de pedidos da IA: o pedido volta à fila e tenta-se de novo no minuto seguinte.
                $pedido->update(['status' => 'new', 'error' => 'Limite da IA atingido; volta a tentar sozinho.']);
            } else {
                $pedido->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
            }
            $this->error("Pedido #{$pedido->id} falhou: {$e->getMessage()}");
        }
    }

    private function rever(Post $post, PostWriter $escritor, PostRenderer $renderer): void
    {
        // Se falhou há pouco com este mesmo pedido, espera uma hora antes de tentar de novo.
        $chave = 'ia-falhou:post:'.$post->id.':'.md5((string) $post->change_request);
        if (Cache::has($chave)) {
            return;
        }

        $pedido = (string) $post->change_request;
        $reservado = false;
        try {
            $anexos = $post->anexosDoPedido(); // prints ou fotos anexados ao pedido (17 dez)
            $r = $escritor->rever($post, $pedido, AnexosPedido::paraIa($post, $anexos));

            // A IA demora até um minuto e meio. Entretanto alguém pode ter desfeito o pedido ou aprovado o post:
            // só se grava se o post ainda estiver à espera DESTA alteração. Fica "Em criação" enquanto a imagem
            // é feita, para ninguém o aprovar a meio (aprovar só funciona em "À espera de aprovação").
            $reservado = Post::whereKey($post->id)->where('status', Post::REVISING)->where('change_request', $pedido)
                ->update(['status' => Post::CREATING, 'updated_at' => now()]) === 1;
            if (! $reservado) {
                $this->line("Post #{$post->id}: o pedido de alteração mudou entretanto; nada gravado.");

                return;
            }
            $post->refresh();

            // A data e as redes só mudam se a pessoa pediu isso; senão ficam como estavam.
            $post->fill([
                'title' => $r['titulo_interno'],
                'caption' => $r['legenda'],
                'networks' => self::pedeRedes($pedido) ? Post::comStories(array_merge($r['redes'], $post->temReels() ? ['Reels'] : []), $post->temStories()) : $post->networks,
                'scheduled_at' => self::pedeData($pedido) ? $r['publicar_em'] : $post->scheduled_at,
            ]);
            // As imagens que alguém pôs no post (fundo, foto, parceiro) mantêm-se, a não ser que o pedido peça outra foto
            // (17 dez: "mete uma imagem alusiva ao Natal" não fazia nada). Num aviso, a foto nova substitui a imagem "OUT OF OFFICE".
            // Com a foto do produto não há fundo.
            $antigo = $post->design ?? [];
            // uma imagem anexada que a IA diz ser a foto pedida ("põe esta foto") passa a ser a foto de fundo
            // (só se o texto do pedido o disser: um print é para mostrar o problema, não para ir para o post)
            $fotoAnexo = ($n = (int) ($r['foto_anexo'] ?? 0)) > 0 && empty($antigo['produto']) && PostWriter::pedeUsarAnexo($pedido)
                ? AnexosPedido::caminho($post, (string) ($anexos[$n - 1] ?? '')) : null;
            // "volta à imagem anterior": a foto de antes da última troca, se ainda estiver na pasta
            $anterior = (string) ($antigo['foto_anterior'] ?? '');
            $voltarFoto = ! $fotoAnexo && PostWriter::pedeFotoAnterior($pedido) && $anterior !== '' && is_file(PostRenderer::pasta($post).'/'.basename($anterior));
            $trocarFoto = ! $fotoAnexo && ! $voltarFoto && PostWriter::pedeFoto($pedido) && empty($antigo['produto']);
            $manter = $trocarFoto || $fotoAnexo || $voltarFoto ? ['produto', 'parceiro', 'reel', 'imagem_aviso', 'tamanho_letra']
                : ['foto', 'fundo', 'produto', 'parceiro', 'enquadramento', 'tom', 'reel', 'imagem_aviso', 'tamanho_letra', 'foto_anterior'];
            $design = $r['design'] + array_intersect_key($antigo, array_flip($manter));
            if ($voltarFoto) {
                $design['foto'] = basename($anterior);
                $design['tom'] = $antigo['tom'] ?? 'suave';
                unset($design['icone']);
            }
            if ($fotoAnexo) {
                $nome = 'foto-'.Str::lower(Str::random(16)).'.jpg';
                File::copy($fotoAnexo, PostRenderer::pasta($post).'/'.$nome);
                $design['foto'] = $nome;
                $design['tom'] = $antigo['tom'] ?? 'suave';
                unset($design['icone']); // o ícone tapava a foto
                if ($post->isAviso()) {
                    $design['imagem_aviso'] = 'foto';
                }
            }
            if ($trocarFoto) {
                // a foto que tinha não volta (nem as que já tinha usado)
                $evitar = array_map('intval', (array) ($antigo['fotos_usadas'] ?? []));
                if (preg_match('/-(\d+)\.\w+$/', (string) ($antigo['foto'] ?? ''), $m)) {
                    $evitar[] = (int) $m[1];
                }
                $design = $this->comFoto($post, $design, $r['pesquisa_imagem'] ?? '', $pedido, $evitar);
                if (empty($design['foto'])) { // nenhuma foto servia: fica a que tinha
                    $design += array_intersect_key($antigo, array_flip(['foto', 'fundo', 'enquadramento', 'tom', 'pesquisa', 'fotos_usadas']));
                } elseif ($post->isAviso()) {
                    $design['imagem_aviso'] = 'foto';
                }
            }
            // a foto que tinha fica guardada para "volta à imagem anterior" (só se mudou)
            $fotoAntiga = $antigo['foto'] ?? $antigo['fundo'] ?? null;
            if ($fotoAntiga && ($design['foto'] ?? null) && $design['foto'] !== $fotoAntiga) {
                $design['foto_anterior'] = $fotoAntiga;
                if ($post->isAviso()) {
                    $design['imagem_aviso'] = 'foto';
                }
            }
            // "tamanho_letra": "normal" volta ao habitual
            if (($design['tamanho_letra'] ?? '') === 'normal') {
                unset($design['tamanho_letra']);
            }
            $this->montar($post, $design, $renderer);
            $this->paraAprovacao($post, 'auto_revised');
            $this->info("Post #{$post->id} refeito: {$post->title}");
        } catch (Throwable $e) {
            report($e);
            Cache::put($chave, true, now()->addHour());
            if ($reservado) {
                // Volta a "Alteração pedida" para se ver no painel e tentar de novo daqui a uma hora.
                Post::whereKey($post->id)->where('status', Post::CREATING)->update(['status' => Post::REVISING]);
            }
            $post->reviews()->create(['action' => 'ai_failed', 'comment' => mb_substr($e->getMessage(), 0, 500)]);
            $this->error("Post #{$post->id}: a alteração falhou: {$e->getMessage()}");
        }
    }

    /**
     * Trabalho interrompido (o servidor reiniciou ou a instalação correu a meio): um pedido "a fazer" há mais de
     * 20 minutos já não vai acabar. Fica como falhado, com o botão "Repetir", e a ideia volta a ser ideia.
     * Um post refeito que ficou "Em criação" volta a "Alteração pedida".
     */
    private function soltarPresos(): void
    {
        $limite = now()->subMinutes(20);
        foreach (PostRequest::where('status', 'in_progress')->where('updated_at', '<', $limite)->get() as $pedido) {
            $pedido->update(['status' => 'failed', 'error' => 'O trabalho da IA foi interrompido. Carregue em “Repetir”.']);
            if ($pedido->post_id) {
                Post::whereKey($pedido->post_id)->where('status', Post::CREATING)->whereNull('image_path')
                    ->update(['status' => Post::IDEA]);
            }
        }
        Post::where('status', Post::CREATING)->whereNotNull('change_request')->whereNotNull('design')
            ->where('updated_at', '<', $limite)->update(['status' => Post::REVISING]);
    }

    /** O pedido de alteração fala da data ou da hora? (senão a IA não mexe na data) */
    public static function pedeData(string $pedido): bool
    {
        return (bool) preg_match('/\b(data|dia|hora|horas|amanh[ãa]|hoje|semana|segunda|ter[çc]a|quarta|quinta|sexta|s[áa]bado|domingo|'
            .'janeiro|fevereiro|mar[çc]o|abril|maio|junho|julho|agosto|setembro|outubro|novembro|dezembro|adiar|antecipar|\d{1,2}h|\d{1,2}[\/.-]\d{1,2})\b/iu', $pedido);
    }

    /** O pedido de alteração fala das redes? (senão ficam as que estavam) */
    public static function pedeRedes(string $pedido): bool
    {
        return (bool) preg_match('/\b(instagram|facebook|linkedin|stories|story|redes?)\b/iu', $pedido);
    }

    /**
     * Post feito a partir de uma notícia: a foto de fundo é a da própria notícia (30 dez, a pedido), com o aspeto
     * habitual da NEXUS. Devolve null se não houver link ou a página não der uma imagem que sirva: segue-se a procura normal.
     */
    private function comFotoDaNoticia(Post $post, array $design, ?string $link, string $pesquisa): ?array
    {
        if (! $link) {
            return null;
        }
        try {
            $foto = app(FotoDeUrl::class)->guardar($link, $post, FotoDeUrl::LARGURA_MINIMA);
        } catch (Throwable $e) {
            $this->line("Post #{$post->id}: sem a imagem da notícia ({$e->getMessage()}).");

            return null;
        }
        $design['foto'] = $foto['nome'];
        $design['tom'] = ($design['modelo'] ?? '') === 'frase' ? 'forte' : 'suave';
        if ($pesquisa !== '') {
            $design['pesquisa'] = $pesquisa; // para o botão "Outra foto"
        }
        unset($design['icone']); // o ícone tapava a foto
        $post->source = trim($post->source.' · Imagem da notícia: '.$foto['site']);

        return $design;
    }

    /**
     * Com o Pexels ligado, procura uma foto de fundo para o tema. Se falhar, o post segue sem foto
     * (fundo verde da marca); nunca impede o post de chegar à fila.
     */
    private function comFoto(Post $post, array $design, string $pesquisa, string $pedidoFoto = '', array $evitar = []): array
    {
        $tom = ($design['modelo'] ?? '') === 'frase' ? 'forte' : 'suave';

        // 1.º as fotos da biblioteca da NEXUS (equipa, instalações…), se alguma servir para o tema.
        // (fotos já usadas noutros posts ficam de fora: a mesma foto não se repete em posts diferentes)
        $nossas = ImagemBiblioteca::where('tipo', 'foto')->whereNotIn('id', Post::fotosEmUso($post->id)['biblioteca'])
            ->latest()->limit(40)->get();
        if ($nossas->isNotEmpty()) {
            try {
                $temaBib = trim($post->title.' — '.str_replace(['*', "\n"], ['', ' '], (string) ($design['titulo'] ?? '')));
                $id = app(FotosIa::class)->escolher($temaBib,
                    $nossas->map(fn ($i) => ['id' => $i->id, 'alt' => $i->descricao])->all(), $pedidoFoto);
                if ($id && ($img = $nossas->firstWhere('id', $id))) {
                    $design['foto'] = $img->copiarPara($post);
                    $design['tom'] = $tom;
                    unset($design['icone']);
                    $post->source = trim($post->source.' · Foto da biblioteca NEXUS');

                    return $design;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        // 2.º o banco de fotos grátis.
        $pexels = app(BancoFotos::class);
        if ($pesquisa === '' && $pedidoFoto !== '') {
            $pesquisa = rescue(fn () => app(FotosIa::class)->pesquisaNova($post->title, [], $pedidoFoto), '', false);
        }
        if ($pesquisa === '' || ! $pexels->configurado()) {
            return $design;
        }

        try {
            // A IA vê as candidatas e escolhe a que serve. A foto é o centro do post (padrão do feed), por isso:
            // se nenhuma servir, tenta outra pesquisa; se a IA não responder (limite do plano), fica a 1.ª da
            // pesquisa (o banco ordena pela relevância) em vez de o post ficar sem foto.
            $fotosIa = app(FotosIa::class);
            $tema = trim($post->title.' — '.str_replace(['*', "\n"], ['', ' '], (string) ($design['titulo'] ?? '')));
            $escolhida = null;
            $primeira = null; // a mais relevante da 1.ª pesquisa com resultados
            foreach ([$pesquisa, null] as $tentativa) {
                if ($tentativa === null) {
                    $tentativa = rescue(fn () => $fotosIa->pesquisaNova($tema, [$pesquisa], $pedidoFoto), '', false);
                    if ($tentativa === '' || $tentativa === $pesquisa) {
                        break;
                    }
                }
                $fotos = $pexels->procurarNovas($tentativa, $design['formato'] ?? '4:5', 12, $post, $evitar);
                if (! $fotos) {
                    continue;
                }
                $primeira ??= [$fotos[0]['id'], $tentativa];
                try {
                    $escolhida = $fotosIa->escolher($tema, $fotos, $pedidoFoto);
                } catch (RuntimeException $e) {
                    $escolhida = $fotos[0]['id']; // a IA não respondeu: a mais relevante da pesquisa
                    $this->warn("Post #{$post->id}: {$e->getMessage()} Fica a foto mais relevante de \"{$tentativa}\".");
                }
                if ($escolhida) {
                    $pesquisa = $tentativa;
                    break;
                }
            }
            if (! $escolhida && $pedidoFoto !== '' && $primeira) {
                [$escolhida, $pesquisa] = $primeira; // a pessoa pediu outra foto: muda sempre
            }
            if (! $escolhida) {
                $this->line("Post #{$post->id}: nenhuma foto servia para \"{$pesquisa}\"; fica o fundo verde.");

                return $design;
            }
            $foto = $pexels->descarregar($escolhida, $post);
            $design['foto'] = $foto['nome'];
            $design['pesquisa'] = $pesquisa; // para o botão "Outra foto"
            $design['fotos_usadas'] = [$escolhida];
            $design['tom'] = ($design['modelo'] ?? '') === 'frase' ? 'forte' : 'suave';
            unset($design['icone']); // o ícone tapava a foto
            $post->source = trim($post->source.' · Foto: '.$foto['fotografo'].' ('.$pexels->nome().')');
        } catch (Throwable $e) {
            report($e);
            $this->warn("Post #{$post->id}: sem foto do banco de fotos ({$e->getMessage()}).");
        }

        return $design;
    }

    private function montar(Post $post, array $design, PostRenderer $renderer): void
    {
        $post->design = PostRenderer::limparDesign($design, $post);
        $post->image_alt = trim(str_replace(['*', "\n"], ['', ' '], $post->design['titulo'] ?? $post->title));
        $post->save();

        $post->guardarImagens($renderer->render($post));
    }

    private function paraAprovacao(Post $post, string $acao): void
    {
        // Só passa a "À espera" se ainda estiver em criação (alguém pode ter descartado a ideia entretanto).
        $mudou = Post::whereKey($post->id)->where('status', Post::CREATING)
            ->update(['status' => Post::PENDING, 'change_request' => null, 'updated_at' => now()]);
        $post->refresh();
        if ($mudou !== 1) {
            return;
        }
        $post->reviews()->create(['user_id' => null, 'action' => $acao]);

        try {
            PostParaAprovar::enviar($post);
        } catch (Throwable $e) {
            report($e); // o post fica na fila na mesma
        }
    }
}
