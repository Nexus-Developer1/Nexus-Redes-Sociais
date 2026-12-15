{{-- Resumo geral (15 dez): as três vertentes numa só página, a que abre por defeito em "Notícias".
     Em cima, "O mais importante agora": os destaques mais urgentes dos últimos resumos das três, por ordem de perigo/prioridade
     (a empatar, a cibersegurança primeiro). Depois um cartão por vertente (título, panorama, níveis) com as ligações para o
     resumo completo, as notícias e os resumos anteriores. À direita, "Para a NEXUS" e as ideias de posts das três.
     Usa $ultimos (vertente => último ResumoIa ou null), $urgentes e $fontes do controlador; $dia, $tema, $maisIcone, $quantas e
     $tituloResumo da página. Não pede nada à IA: junta os resumos que já existem. --}}
@php
    $abasDe = \App\Http\Controllers\NoticiasIaController::ABAS;
    $vertentesGeral = [
        'ia' => ['Inteligência Artificial', '<rect x="6" y="6" width="12" height="12" rx="2"/><path d="M10 10h4v4h-4zM9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>'],
        'parceiros' => ['Parceiros tecnológicos', '<rect x="3" y="4" width="18" height="6" rx="1.5"/><rect x="3" y="14" width="18" height="6" rx="1.5"/><path d="M7 7h.01M7 17h.01M11 7h6M11 17h6"/>'],
        'ciber' => ['Cibersegurança', '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>'],
    ];
    $prefixoDe = [
        'ia' => 'Post a partir das notícias de IA: ',
        'parceiros' => 'Post a partir das notícias dos parceiros tecnológicos da NEXUS: ',
        'ciber' => 'Post de cibersegurança para empresas (sem alarmismo nem nomes de vítimas), a partir das notícias: ',
    ];
    $comResumo = $ultimos->filter();
    $nomeNivelDe = fn ($v) => $v === 'ciber' ? ['critico' => 'crítico', 'alto' => 'alto', 'medio' => 'médio', 'baixo' => 'baixo']
        : ['critico' => 'alta', 'alto' => 'alta', 'medio' => 'média', 'baixo' => 'baixa'];
    $ligacao = fn ($v, $aba) => route('noticias', ['ver' => $abasDe[$v][$aba]]);
    $icone = fn ($v) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$vertentesGeral[$v][1].'</svg>';
@endphp

@if ($comResumo->isEmpty())
    <div class="vazio">
        <h2>Ainda não há nenhum resumo</h2>
        <p>Os resumos saem à segunda e à quinta-feira às 08:00. Para não esperar, carregue em “Recolher agora”.</p>
    </div>
@else
        <header class="resumo-cabeca geral-cabeca">
            <p class="resumo-cabeca-meta">
                <span class="resumo-periodo">{{ $dia($comResumo->min('inicio')) }} a {{ $dia($comResumo->max('fim')) }}</span>
                {{ $quantas((int) $comResumo->sum('n_noticias')) }} · {{ $comResumo->count() }} {{ $comResumo->count() === 1 ? 'vertente' : 'vertentes' }}
            </p>
            <h2>Resumo geral</h2>
            <p>O mais importante da inteligência artificial, dos parceiros tecnológicos e da cibersegurança num só sítio.
               Para ver tudo de uma vertente, abra o resumo dela.</p>
        </header>

        {{-- Um cartão por vertente, com as ligações para o resto --}}
        <section class="resumo-seccao geral-seccao-vertentes">
            <div class="resumo-seccao-topo">
                <h3 class="resumo-titulo">Por vertente <small>o resumo completo, as notícias e os resumos anteriores</small></h3>
            </div>
            <div class="geral-vertentes">
                @foreach ($vertentesGeral as $v => [$nome])
                    @php
                        $r = $ultimos[$v] ?? null;
                        $destaquesDe = $r?->conteudo['destaques'] ?? [];
                        $niveisDe = collect($destaquesDe)->pluck('nivel')->filter()->countBy()
                            ->sortBy(fn ($n, $k) => array_search($k, \App\Models\ResumoIa::NIVEIS, true));
                        $nomes = $nomeNivelDe($v);
                    @endphp
                    <article class="geral-cartao geral-cartao--{{ $v }}">
                        <p class="geral-cartao-topo">
                            <span class="geral-cartao-icone">{!! $icone($v) !!}</span>
                            <b>{{ $nome }}</b>
                            @if ($r)<small>{{ $dia($r->inicio) }} a {{ $dia($r->fim) }}</small>@endif
                        </p>
                        @if ($r)
                            <h4><a href="{{ $ligacao($v, 'resumo') }}">{{ $tituloResumo($r) }}</a></h4>
                            @if (! empty($r->conteudo['introducao']))<p class="geral-cartao-texto">{{ $r->conteudo['introducao'] }}</p>@endif
                            <p class="niveis-contagem">
                                <span class="geral-cartao-n">{{ count($destaquesDe) }} {{ count($destaquesDe) === 1 ? 'destaque' : 'destaques' }}</span>
                                @foreach ($niveisDe as $nivel => $n)<span class="nivel nivel--{{ $nivel }}">{{ $n }} {{ $nomes[$nivel] }}</span>@endforeach
                            </p>
                        @else
                            <p class="geral-cartao-texto">Ainda sem resumo: sai na próxima recolha.</p>
                        @endif
                        <p class="geral-cartao-acoes">
                            @if ($r)<a class="btn btn-principal" href="{{ $ligacao($v, 'resumo') }}">Ver o resumo</a>@endif
                            <a class="btn" href="{{ $ligacao($v, 'lista') }}">Notícias <span>{{ $fontes[$abasDe[$v]['lista']]->sum() }}</span></a>
                            <a class="geral-cartao-mais" href="{{ $ligacao($v, 'anteriores') }}">Resumos anteriores ›</a>
                        </p>
                    </article>
                @endforeach
            </div>
        </section>

    <div class="resumo-grelha">
        <div class="resumo-principal">
            {{-- O mais importante agora: os destaques mais urgentes das três vertentes --}}
            @if ($urgentes->isNotEmpty())
                <section class="resumo-seccao">
                    <div class="resumo-seccao-topo">
                        <h3 class="resumo-titulo">O mais importante agora <span>{{ $urgentes->count() }}</span>
                            <small>por ordem de perigo e prioridade</small>
                        </h3>
                    </div>
                    <ol class="destaques">
                        @foreach ($urgentes as $i => $d)
                            @php
                                $etiqueta = \App\Models\ResumoIa::etiquetaNivel($d['nivel'] ?? null, $d['vertente']);
                            @endphp
                            <li class="destaque @if ($etiqueta) destaque--{{ $d['nivel'] }} @endif">
                                <span class="destaque-num" aria-hidden="true">{{ $i + 1 }}</span>
                                <div class="destaque-corpo">
                                    <div class="destaque-topo">
                                        <span class="geral-marcas">
                                        @if ($etiqueta)<span class="nivel nivel--{{ $d['nivel'] }}">{{ $etiqueta }}</span>@endif
                                        <a class="geral-etiqueta" href="{{ $ligacao($d['vertente'], 'resumo') }}">{!! $icone($d['vertente']) !!} {{ $vertentesGeral[$d['vertente']][0] }}</a>
                                        </span>
                                        <h4>{{ $d['titulo'] }}</h4>
                                    </div>
                                    <p>{{ $d['resumo'] }}</p>
                                    @if (! empty($d['acao']))<p class="destaque-acao"><b>O que fazer:</b> {{ $d['acao'] }}</p>@endif
                                </div>
                                <form method="POST" action="{{ route('requests.store') }}" class="destaque-post" data-a-enviar="A pedir…">
                                    @csrf
                                    <input type="hidden" name="topic" value="{{ $tema($prefixoDe[$d['vertente']].$d['titulo'].'. '.$d['resumo']) }}">
                                    <input type="hidden" name="formato" value="imagem">
                                    <button type="submit" class="btn-post" title="Pedir à IA um post sobre este tema">{!! $maisIcone !!} Pedir um post</button>
                                </form>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endif

        </div>

        <aside class="resumo-lado">
            @if ($comResumo->contains(fn ($r) => ! empty($r->conteudo['para_a_nexus'])))
                <section class="lado-caixa lado-caixa--nexus">
                    <h3>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18h6M10 22h4M12 2a7 7 0 0 0-4 12.7V17h8v-2.3A7 7 0 0 0 12 2z"/></svg>
                        Para a NEXUS
                    </h3>
                    @foreach ($comResumo as $v => $r)
                        @if (! empty($r->conteudo['para_a_nexus']))
                            <p class="geral-nexus"><b>{{ $vertentesGeral[$v][0] }}</b> {{ $r->conteudo['para_a_nexus'] }}</p>
                        @endif
                    @endforeach
                </section>
            @endif
            @php
                $ideias = $comResumo->flatMap(fn ($r, $v) => collect($r->conteudo['ideias_posts'] ?? [])->take(2)->map(fn ($t) => [$v, $t]));
            @endphp
            @if ($ideias->isNotEmpty())
                <section class="lado-caixa">
                    <h3>Ideias de posts <span>{{ $ideias->count() }}</span></h3>
                    <ul class="ideias-lista">
                        @foreach ($ideias as [$v, $ideia])
                            <li>
                                <form method="POST" action="{{ route('requests.store') }}" data-a-enviar="A pedir…">
                                    @csrf
                                    <input type="hidden" name="topic" value="{{ $tema($ideia) }}">
                                    <input type="hidden" name="formato" value="imagem">
                                    <small class="geral-ideia-vertente">{{ $vertentesGeral[$v][0] }}</small>
                                    <p>{{ $ideia }}</p>
                                    <button type="submit" class="btn-post" title="Pedir à IA este post">{!! $maisIcone !!} Pedir este post</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            <p class="resumo-ia-nota">Junta os últimos resumos de cada vertente, feitos pela IA a partir dos títulos e descrições das notícias: confirme na fonte antes de usar um número ou um dado.</p>
        </aside>
    </div>
@endif
