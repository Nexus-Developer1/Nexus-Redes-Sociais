<?php

namespace App\Http\Controllers;

use App\Console\Commands\CalendarioIa;
use App\Models\Post;
use App\Models\PostRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class PainelController extends Controller
{
    /** Secções do menu: chave => [título, estados mostrados]. */
    public const SECTIONS = [
        'fila' => ['Para aprovar', [Post::PENDING, Post::REVISING]],
        'agendados' => ['Agendados', [Post::APPROVED]],
        'ideias' => ['Ideias e em criação', [Post::IDEA, Post::CREATING]],
        // Publicados e rejeitados juntaram-se (24 nov) numa só entrada, com os filtros "Publicados | Rejeitados" (?estado=)
        'historico' => ['Histórico', [Post::PUBLISHED, Post::REJECTED]],
    ];

    /** Filtros de "Histórico": ?estado= => [nome, estado do post]. O primeiro é o de defeito. */
    public const HISTORICO = [
        'publicados' => ['Publicados', Post::PUBLISHED],
        'rejeitados' => ['Rejeitados', Post::REJECTED],
    ];

    /**
     * Ordem dos posts em "Para aprovar" (seletor "Ordenar", como na Nexus Infra): ?ordem= => [nome, coluna, sentido].
     * "Publicado" = a data de publicação marcada. Sem ?ordem= fica "Criado: Mais recente" (o último post feito em cima; escolhido a 15 dez).
     */
    public const ORDENS = [
        'publicado-recente' => ['Publicado: Mais recente', 'scheduled_at', 'desc'],
        'publicado-antigo' => ['Publicado: Mais antigo', 'scheduled_at', 'asc'],
        'criado-recente' => ['Criado: Mais recente', 'created_at', 'desc'],
        'criado-antigo' => ['Criado: Mais antigo', 'created_at', 'asc'],
    ];

    public const ORDEM_DEFEITO = 'criado-recente';

    /** Quantos posts há numa secção (menu e seletor da página). Os que a IA está a refazer contam em "Para aprovar". */
    public static function contagem(string $chave): int
    {
        $porEstado = Post::contagens();
        $total = collect(self::SECTIONS[$chave][1] ?? [])->sum(fn ($e) => $porEstado[$e] ?? 0);
        $aRefazer = once(fn () => Post::emRefacao()->count());

        return match ($chave) {
            'fila' => $total + $aRefazer,
            'ideias' => $total - $aRefazer,
            default => $total,
        };
    }

    /** Ligação para o cartão de um post, na secção onde ele está agora (ex.: da página Notícias, "Ver o post"). */
    public static function linkDoPost(Post $post): string
    {
        $ver = $post->aRefazer() ? 'fila' : match ($post->status) {
            Post::APPROVED => 'agendados',
            Post::IDEA, Post::CREATING => 'ideias',
            Post::PUBLISHED => 'publicados',
            Post::REJECTED => 'rejeitados',
            default => 'fila',
        };

        return route('painel', ['ver' => $ver]).'#post-'.$post->id;
    }

    public function index(Request $request): View
    {
        // Links antigos: "Pedidos de posts" está em "Ideias e em criação"; "Publicados" e "Rejeitados" em "Histórico".
        $ver = $request->query('ver', 'fila');
        $estado = $request->query('estado');
        if ($ver === 'pedidos') {
            $ver = 'ideias';
        } elseif (isset(self::HISTORICO[$ver])) {
            [$estado, $ver] = [$ver, 'historico'];
        }
        if (! isset(self::SECTIONS[$ver])) {
            $ver = 'fila';
        }
        $estado = isset(self::HISTORICO[$estado]) ? $estado : array_key_first(self::HISTORICO);
        $estados = $ver === 'historico' ? [self::HISTORICO[$estado][1]] : self::SECTIONS[$ver][1];

        $sections = array_map(fn ($s) => ['title' => $s[0]], self::SECTIONS);

        $posts = collect();
        // Em "Ideias e em criação", no topo: os pedidos que a IA está a fazer e os que falharam (com "Tentar outra vez").
        // Só os que ainda não têm post ("Pedir um post à IA"): os de uma ideia já aparecem no cartão da ideia.
        $requests = $ver === 'ideias'
            ? PostRequest::with('user')->whereNull('post_id')->whereIn('status', ['new', 'in_progress', 'failed'])->latest()->limit(30)->get()
            : collect();
        $antigos = $ver === 'historico'; // cresce sempre: vai por páginas
        $query = Post::query()
            // só as últimas 8 entradas do histórico de cada post (e o total, para o "Histórico (N)")
            ->with(['reviews' => fn ($q) => $q->with('user')->limit(8)])
            ->withCount('reviews')
            // a IA está a fazer / falhou: perguntado de uma vez, não um pedido por cartão
            ->withExists(['pedidos as ia_a_fazer' => fn ($q) => $q->whereIn('status', ['new', 'in_progress'])])
            ->withExists(['pedidos as ia_falhou' => fn ($q) => $q->where('status', 'failed')])
            ->where(function ($q) use ($estados, $ver) {
                $q->whereIn('status', $estados);
                // 16 dez: os posts que a IA está a refazer ("Pedir alteração") continuam em "Para aprovar" enquanto ela
                // faz a imagem nova (estão "Em criação"), em vez de irem por uns minutos para "Ideias e em criação"
                if ($ver === 'fila') {
                    $q->orWhere(fn ($r) => $r->emRefacao());
                }
            })
            ->when($ver === 'ideias', fn ($q) => $q->whereNot(fn ($r) => $r->emRefacao()))
        ;
        $ordem = $ver === 'fila' && isset(self::ORDENS[$request->query('ordem')]) ? $request->query('ordem') : self::ORDEM_DEFEITO;
        if ($ver === 'fila') {
            [, $coluna, $sentido] = self::ORDENS[$ordem];
            $query->orderByRaw("$coluna is null")->orderBy($coluna, $sentido)->orderBy('id', $sentido); // sem data: no fim
        } else {
            $query->orderByRaw('scheduled_at is null')->orderBy('scheduled_at', $antigos ? 'desc' : 'asc');
        }
        $posts = $antigos ? $query->simplePaginate(20)->withQueryString() : $query->get();

        // No topo da fila só fica o aviso de posts aprovados que não saíram (o resumo com os números saiu a 15 dez).
        $resumo = $ver === 'fila'
            ? ['falhas' => Post::where('status', Post::APPROVED)->whereNotNull('publish_error')->count()]
            : null;

        return view('painel.index', [
            'resumo' => $resumo,
            'ver' => $ver,
            'estado' => $estado,
            'ordem' => $ordem,
            'sections' => $sections,
            'posts' => $posts,
            'requests' => $requests,
            // pedidos à IA ainda sem post (a fazer ou que falharam): contam no número de "Ideias e em criação"
            'pedidosAbertos' => PostRequest::whereNull('post_id')->whereIn('status', ['new', 'in_progress', 'failed'])->count(),
            'pronto' => $request->integer('pronto') ? Post::find($request->integer('pronto')) : null,
        ]);
    }

    /**
     * Para a página se atualizar sozinha quando a IA acaba: estado dos posts e pedidos que a página
     * está à espera (?posts=1,2&pedidos=3), e se ainda está a propor as ideias da semana.
     */
    public function estadoIa(Request $request): JsonResponse
    {
        $ids = fn (string $campo) => array_slice(array_filter(array_map('intval', explode(',', (string) $request->query($campo)))), 0, 50);

        return response()->json([
            'posts' => Post::whereIn('id', $ids('posts'))->get(['id', 'status', 'change_request'])
                ->mapWithKeys(fn ($p) => [$p->id => ['estado' => $p->status, 'troca' => filled($p->change_request)]]),
            // "titulo": para o aviso de "post pronto" da barra lateral
            'pedidos' => PostRequest::with('post:id,title')->whereIn('id', $ids('pedidos'))->get(['id', 'status', 'post_id'])
                ->mapWithKeys(fn ($r) => [$r->id => ['estado' => $r->status, 'post' => $r->post_id, 'titulo' => $r->post?->title]]),
            'propor' => Cache::has(CalendarioIa::PEDIDO_PROPOR) || Cache::has(CalendarioIa::A_PROPOR),
        ]);
    }
}
