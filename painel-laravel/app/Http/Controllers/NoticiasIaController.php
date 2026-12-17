<?php

namespace App\Http\Controllers;

use App\Console\Commands\NoticiasIaCommand;
use App\Models\FonteNoticia;
use App\Models\NoticiaIa;
use App\Models\PostRequest;
use App\Models\ResumoIa;
use App\Services\NoticiasIa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Página "Notícias", em três vertentes: a Inteligência Artificial, os parceiros tecnológicos da NEXUS e a cibersegurança.
 * Cada uma tem três separadores: o resumo da IA (o último ou um anterior, com os destaques por ordem de prioridade ou de
 * perigo), todas as notícias (com filtro por fonte ou marca e procura) e os resumos anteriores.
 */
class NoticiasIaController extends Controller
{
    /** Os separadores (?ver=) de cada vertente: resumo, notícias e resumos anteriores. Os da IA não têm prefixo (links antigos). */
    public const ABAS = [
        // "Geral" (15 dez): só as notícias das três vertentes juntas, sem resumo nem separadores (é o que abre por defeito)
        self::GERAL => ['lista' => 'todas'],
        NoticiaIa::IA => ['resumo' => 'resumo', 'lista' => 'noticias', 'anteriores' => 'anteriores'],
        NoticiaIa::PARCEIROS => ['resumo' => 'parceiros-resumo', 'lista' => 'parceiros', 'anteriores' => 'parceiros-anteriores'],
        NoticiaIa::CIBER => ['resumo' => 'ciber-resumo', 'lista' => 'ciber', 'anteriores' => 'ciber-anteriores'],
    ];

    /** As três vertentes: o separador onde se veem as notícias de cada uma e a lista de fontes da configuração (mais as acrescentadas no painel). */
    public const VERTENTES = [
        'noticias' => [NoticiaIa::IA, 'ia.fontes_noticias'],
        'parceiros' => [NoticiaIa::PARCEIROS, 'ia.fontes_parceiros'],
        'ciber' => [NoticiaIa::CIBER, 'ia.fontes_ciber'],
    ];

    public const GERAL = 'geral';

    public function index(Request $request): View
    {
        // O separador pedido: a vertente (ou "Geral", as três juntas) e a aba (resumo, lista ou anteriores).
        // Sem ?ver= (ou um que já não existe, como ?ver=geral): o Geral, todas as notícias. Com só ?resumo= (links antigos de um
        // resumo de IA): esse resumo de IA.
        [$vertente, $aba, $ver] = $request->filled('resumo') && ! $request->filled('ver')
            ? [NoticiaIa::IA, 'resumo', 'resumo'] : [self::GERAL, 'lista', 'todas'];
        foreach (self::ABAS as $v => $abas) {
            if (($a = array_search($request->query('ver'), $abas, true)) !== false) {
                [$vertente, $aba, $ver] = [$v, $a, $abas[$a]];
            }
        }
        $geral = $vertente === self::GERAL;
        $resumos = $geral ? collect() : ResumoIa::daVertente($vertente)->latest('fim')->limit(30)
            ->get(['id', 'vertente', 'inicio', 'fim', 'conteudo', 'n_noticias', 'created_at']);
        $resumo = $geral ? null : ($request->filled('resumo')
            ? ResumoIa::daVertente($vertente)->find((int) $request->query('resumo')) : $resumos->first());
        // o último resumo de cada vertente (os níveis das notícias e o "Mais recente"; no Geral, os das três)
        $ultimos = collect([NoticiaIa::IA, NoticiaIa::PARCEIROS, NoticiaIa::CIBER])
            ->mapWithKeys(fn ($v) => [$v => $geral || $v === $vertente ? ResumoIa::daVertente($v)->latest('fim')->first() : null]);
        $noticiasDoResumo = $resumo?->noticias() ?? collect();

        // Número de notícias de cada fonte, por vertente, pela ordem da configuração e depois as acrescentadas no painel
        // (mesmo as que ainda não têm nenhuma)
        $contagem = NoticiaIa::selectRaw('vertente, fonte, count(*) as n')->groupBy('vertente', 'fonte')->get()
            ->groupBy('vertente')->map(fn ($l) => $l->pluck('n', 'fonte'));
        $fontes = collect(self::VERTENTES)->map(fn ($v) => collect(array_keys(NoticiasIa::fontes($v[0])))
            ->mapWithKeys(fn ($f) => [$f => (int) ($contagem[$v[0]][$f] ?? 0)]));
        // "Todas" (Geral): só para o total (a lista do Geral não filtra por fonte: primeiro escolhe-se a vertente)
        $fontes['todas'] = collect(['todas' => $fontes->sum(fn ($l) => $l->sum())]);

        // A lista da vertente aberta: filtro por fonte (?fonte=, ou ?marca= nos links antigos) e procura no título e na descrição
        // e, com ?destaque=1, só as que entraram no último resumo. As do último resumo levam o nível do destaque onde entraram.
        $lista = collect();
        $fonte = null;
        $procura = mb_substr(trim((string) $request->query('q')), 0, 80);
        $niveis = [];
        foreach ($ultimos->filter() as $ultimo) {
            foreach ($ultimo->conteudo['destaques'] ?? [] as $d) { // do mais urgente para o menos: fica o nível mais alto
                foreach ((array) ($d['noticias'] ?? []) as $id) {
                    $niveis[(int) $id] ??= $d['nivel'] ?? '';
                }
            }
        }
        $soDestaques = $request->boolean('destaque') && $niveis;
        // ?interesse=sim|nao: só as marcadas com "Tenho interesse" / "Não tenho interesse"
        $interesse = in_array($request->query('interesse'), ['sim', 'nao'], true) ? $request->query('interesse') : null;
        $interesses = collect();
        if ($aba === 'lista') {
            $pedida = $request->query('fonte', $request->query('marca'));
            $fonte = ! $geral && $fontes[$ver]->has($pedida) ? $pedida : null;
            $interesses = NoticiaIa::when(! $geral, fn ($q) => $q->where('vertente', $vertente))->whereNotNull('interesse')
                ->selectRaw('interesse, count(*) as n')->groupBy('interesse')->pluck('n', 'interesse')
                ->mapWithKeys(fn ($n, $v) => [((bool) $v ? 'sim' : 'nao') => (int) $n]);
            $lista = NoticiaIa::when(! $geral, fn ($q) => $q->where('vertente', $vertente))
                ->with('interessePor:id,name')
                ->when($fonte, fn ($q) => $q->where('fonte', $fonte))
                ->when($soDestaques, fn ($q) => $q->whereIn('id', array_keys($niveis)))
                ->when($interesse, fn ($q) => $q->where('interesse', $interesse === 'sim'))
                ->when($procura !== '', fn ($q) => $q->where(fn ($q) => $q->where('titulo', 'like', '%'.$procura.'%')
                    ->orWhere('descricao', 'like', '%'.$procura.'%')->orWhere('titulo_pt', 'like', '%'.$procura.'%')))
                ->orderByDesc('publicada_em')->simplePaginate(30)->withQueryString();
        }
        // As notícias desta página que já têm um post pedido (mostram "Post pedido" ou "Ver o post" em vez de "Post")
        $pedidos = $lista->isEmpty() ? collect() : PostRequest::ativos()->with('post')
            ->whereIn('noticia_id', $lista->pluck('id'))->latest('id')->get()->unique('noticia_id')->keyBy('noticia_id');

        return view('painel.noticias', [
            'geral' => $geral,
            'ultimos' => $ultimos,
            'ver' => $ver,
            'vertente' => $vertente,
            'aba' => $aba,
            'abas' => self::ABAS[$vertente],
            'resumo' => $resumo,
            'noticiasDoResumo' => $noticiasDoResumo,
            'fontesDoResumo' => $noticiasDoResumo->pluck('fonte')->unique()->count(),
            'resumos' => $resumos,
            'fontes' => $fontes,
            'lista' => $lista,
            'fonte' => $fonte,
            'procura' => $procura,
            'pedidos' => $pedidos,
            'niveis' => $niveis,
            'soDestaques' => $soDestaques,
            'interesse' => $interesse,
            'interesses' => $interesses,
            // as fontes acrescentadas no painel desta vertente (podem tirar-se)
            'fontesManuais' => $geral ? collect() : FonteNoticia::where('vertente', $vertente)->get()->keyBy('nome'),
            'aTrabalhar' => Cache::has(NoticiasIaCommand::A_TRABALHAR) || Cache::has(NoticiasIaCommand::PEDIDO),
        ]);
    }

    /**
     * "Tenho interesse" / "Não tenho interesse" numa notícia. Carregar outra vez no mesmo botão tira a marca.
     * Volta à mesma notícia na lista (sem perder os filtros).
     */
    public function interesse(Request $request, NoticiaIa $noticia): RedirectResponse
    {
        $dados = $request->validate(['interesse' => ['required', 'in:sim,nao']]);
        $quer = $dados['interesse'] === 'sim';
        $tirar = $noticia->interesse === $quer;

        $noticia->forceFill([
            'interesse' => $tirar ? null : $quer,
            'interesse_por' => $tirar ? null : $request->user()->id,
            'interesse_em' => $tirar ? null : now(),
        ])->save();

        return redirect()->to(url()->previous(route('noticias')).'#noticia-'.$noticia->id);
    }

    /** "Recolher agora": o agente trabalha no minuto seguinte (no servidor, pelo agendador). */
    public function recolher(): RedirectResponse
    {
        Cache::put(NoticiasIaCommand::PEDIDO, 1, now()->addMinutes(10));

        return redirect()->route('noticias')
            ->with('ok', 'O agente está a recolher as notícias e a fazer o resumo. Aparece aqui sozinho dentro de 1 a 3 minutos.');
    }
}
