<?php

namespace App\Http\Controllers;

use App\Console\Commands\NoticiasIaCommand;
use App\Models\NoticiaIa;
use App\Models\PostRequest;
use App\Models\ResumoIa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Página "Notícias", em três vertentes: a Inteligência Artificial (o resumo, o último ou um anterior; todas as notícias de IA
 * com filtro por fonte; os resumos anteriores), os parceiros tecnológicos da NEXUS (?ver=parceiros, com filtro por marca)
 * e a cibersegurança (?ver=ciber, com filtro por fonte).
 */
class NoticiasIaController extends Controller
{
    public const SEPARADORES = ['resumo', 'noticias', 'parceiros', 'ciber', 'anteriores'];

    /** As três vertentes: o separador onde se veem as notícias de cada uma e a lista de fontes da configuração. */
    public const VERTENTES = [
        'noticias' => [NoticiaIa::IA, 'ia.fontes_noticias'],
        'parceiros' => [NoticiaIa::PARCEIROS, 'ia.fontes_parceiros'],
        'ciber' => [NoticiaIa::CIBER, 'ia.fontes_ciber'],
    ];

    public function index(Request $request): View
    {
        $ver = in_array($request->query('ver'), self::SEPARADORES, true) ? $request->query('ver') : 'resumo';
        $resumos = ResumoIa::latest('fim')->limit(30)->get(['id', 'inicio', 'fim', 'conteudo', 'n_noticias', 'created_at']);
        $resumo = $request->filled('resumo') ? ResumoIa::find((int) $request->query('resumo')) : $resumos->first();
        $noticiasDoResumo = $resumo?->noticias() ?? collect();

        // Número de notícias de cada fonte, por vertente, pela ordem da configuração (mesmo as que ainda não têm nenhuma)
        $contagem = NoticiaIa::selectRaw('vertente, fonte, count(*) as n')->groupBy('vertente', 'fonte')->get()
            ->groupBy('vertente')->map(fn ($l) => $l->pluck('n', 'fonte'));
        $fontes = collect(self::VERTENTES)->map(fn ($v) => collect(array_keys((array) config($v[1])))
            ->mapWithKeys(fn ($f) => [$f => (int) ($contagem[$v[0]][$f] ?? 0)]));

        // A lista da vertente aberta: filtro por fonte (?fonte=, ou ?marca= nos links antigos) e procura no título e na descrição
        $lista = collect();
        $fonte = null;
        $procura = mb_substr(trim((string) $request->query('q')), 0, 80);
        if (isset(self::VERTENTES[$ver])) {
            $pedida = $request->query('fonte', $request->query('marca'));
            $fonte = $fontes[$ver]->has($pedida) ? $pedida : null;
            $lista = NoticiaIa::where('vertente', self::VERTENTES[$ver][0])
                ->when($fonte, fn ($q) => $q->where('fonte', $fonte))
                ->when($procura !== '', fn ($q) => $q->where(fn ($q) => $q->where('titulo', 'like', '%'.$procura.'%')
                    ->orWhere('descricao', 'like', '%'.$procura.'%')->orWhere('titulo_pt', 'like', '%'.$procura.'%')
                    ->orWhere('descricao_pt', 'like', '%'.$procura.'%')))
                ->orderByDesc('publicada_em')->simplePaginate(30)->withQueryString();
        }
        // As notícias desta página que já têm um post pedido (mostram "Post pedido" ou "Ver o post" em vez de "Post")
        $pedidos = $lista->isEmpty() ? collect() : PostRequest::ativos()->with('post')
            ->whereIn('noticia_id', $lista->pluck('id'))->latest('id')->get()->unique('noticia_id')->keyBy('noticia_id');

        return view('painel.noticias', [
            'ver' => $ver,
            'resumo' => $resumo,
            'noticiasDoResumo' => $noticiasDoResumo,
            'fontesDoResumo' => $noticiasDoResumo->pluck('fonte')->unique()->count(),
            'resumos' => $resumos,
            'fontes' => $fontes,
            'lista' => $lista,
            'fonte' => $fonte,
            'procura' => $procura,
            'pedidos' => $pedidos,
            'aTrabalhar' => Cache::has(NoticiasIaCommand::A_TRABALHAR) || Cache::has(NoticiasIaCommand::PEDIDO),
        ]);
    }

    /** "Recolher agora": o agente trabalha no minuto seguinte (no servidor, pelo agendador). */
    public function recolher(): RedirectResponse
    {
        Cache::put(NoticiasIaCommand::PEDIDO, 1, now()->addMinutes(10));

        return redirect()->route('noticias')
            ->with('ok', 'O agente está a recolher as notícias e a fazer o resumo. Aparece aqui sozinho dentro de 1 a 3 minutos.');
    }
}
