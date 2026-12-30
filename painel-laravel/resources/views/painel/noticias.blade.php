@extends('layout')

@section('title', 'Notícias')

@section('body')
@php
    $dia = fn ($d) => $d?->locale('pt_PT')->translatedFormat('j \d\e F');
    // "Pedir um post sobre isto": vai para a IA como um pedido normal (fica em "Para aprovar"; nada sai sem aprovação)
    $tema = fn (string $t) => mb_substr($t, 0, 1900);
    // Ícone oficial de cada fonte (guardado em public/img/fontes/<nome>.png); sem ícone, as iniciais
    $logo = function (string $fonte) {
        $ficheiro = 'img/fontes/'.\Illuminate\Support\Str::slug($fonte).'.png';

        return is_file(public_path($ficheiro)) ? asset($ficheiro) : null;
    };
    // Logótipo oficial de cada parceiro (public/img/marcas/<marca>.svg ou .png); o nome aparece sempre ao lado.
    $logoMarca = function (string $marca) {
        foreach (['svg', 'png'] as $ext) {
            $ficheiro = 'img/marcas/'.\Illuminate\Support\Str::slug($marca).'.'.$ext;
            if (is_file(public_path($ficheiro))) {
                return asset($ficheiro);
            }
        }

        return null;
    };
    $quantas = fn (int $n) => $n.' '.($n === 1 ? 'notícia' : 'notícias');
    // O título do resumo sem "Resumo de IA:", "Resumo de Cibersegurança:"… (a página já diz o que é) e sem só uma data
    $tituloResumo = function ($r) {
        $t = trim(preg_replace('/^\s*resumo\b[^:\-–]{0,50}[:\-–]\s*/iu', '', $r->conteudo['titulo'] ?? ''));

        $t = mb_strtoupper(mb_substr($t, 0, 1)).mb_substr($t, 1); // "phishing e …" → "Phishing e …"

        return preg_match('/\p{L}{4,}/u', preg_replace('/\b(jan|fev|mar|abr|mai|jun|jul|ago|set|out|nov|dez)[a-zç]*\b/iu', '', $t)) ? $t : 'Resumo da semana';
    };
    // As três vertentes (IA, parceiros tecnológicos e cibersegurança), cada uma com Resumo, Notícias e Resumos anteriores, e o
    // "Geral": só as notícias das três juntas (a página que abre por defeito).
    $abasDe = \App\Http\Controllers\NoticiasIaController::ABAS;
    $vertentesGeral = [
        'ia' => ['Inteligência Artificial', '<rect x="6" y="6" width="12" height="12" rx="2"/><path d="M10 10h4v4h-4zM9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>'],
        'parceiros' => ['Parceiros tecnológicos', '<rect x="3" y="4" width="18" height="6" rx="1.5"/><rect x="3" y="14" width="18" height="6" rx="1.5"/><path d="M7 7h.01M7 17h.01M11 7h6M11 17h6"/>'],
        'ciber' => ['Cibersegurança', '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>'],
    ];
    $nomeVertente = $geral ? 'Geral' : $vertentesGeral[$vertente][0];
    $ciber = $vertente === \App\Models\NoticiaIa::CIBER;
    // O que vai no pedido do post de um destaque (na cibersegurança, as mesmas regras do "Post" de cada notícia)
    $prefixoDe = [
        'ia' => 'Post a partir das notícias de IA: ',
        'parceiros' => 'Post a partir das notícias dos parceiros tecnológicos da NEXUS: ',
        'ciber' => 'Post de cibersegurança para empresas (sem alarmismo nem nomes de vítimas), a partir das notícias: ',
    ];
    $prefixoPost = $prefixoDe[$vertente] ?? '';
    $nomeNivelDe = fn ($v) => $v === 'ciber' ? ['critico' => 'crítico', 'alto' => 'alto', 'medio' => 'médio', 'baixo' => 'baixo']
        : ['critico' => 'alta', 'alto' => 'alta', 'medio' => 'média', 'baixo' => 'baixa'];
    $icone = fn ($v) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$vertentesGeral[$v][1].'</svg>';
    $maisIcone = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>';
@endphp

<div class="pagina">
    <x-cabecalho titulo="Notícias" sub="Um agente recolhe as notícias à segunda e à quinta-feira, às 08:00.">
        <form method="POST" action="{{ route('noticias.recolher') }}" data-a-enviar="A pedir…">
            @csrf
            <button type="submit" class="btn btn-principal" @disabled($aTrabalhar)>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>
                Recolher agora
            </button>
        </form>
    </x-cabecalho>

    @if (session('ok'))<div class="aviso" role="status">{{ session('ok') }}</div>@endif
    @if ($aTrabalhar)
        <p class="faixa-info" role="status">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
            O agente está a recolher as notícias e a fazer o resumo. A página atualiza-se sozinha.
        </p>
    @endif

    {{-- Em cima (16 dez): onde se está (o nome da vertente, ou "Geral") e, nas vertentes, o seletor Resumo | Notícias.
         Os resumos anteriores escolhem-se na data do resumo (menu), e "Ver todos" abre a lista completa. --}}
    <div class="noticias-topo">
        <h2 class="noticias-onde">
            @if ($geral)
                <span class="noticias-onde-icone" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg></span>
                <span class="noticias-onde-texto">Geral <small>{{ $quantas($fontes['todas']->sum()) }} das três vertentes</small></span>
            @else
                <span class="noticias-onde-icone" aria-hidden="true">{!! $icone($vertente) !!}</span>
                <span class="noticias-onde-texto">{{ $nomeVertente }}</span>
            @endif
        </h2>
        @unless ($geral)
            <nav class="segmento" aria-label="{{ $nomeVertente }}">
                <a href="{{ route('noticias', ['ver' => $abas['resumo']]) }}" @if ($aba !== 'lista') aria-current="page" @endif>Resumo</a>
                <a href="{{ route('noticias', ['ver' => $abas['lista']]) }}" @if ($aba === 'lista') aria-current="page" @endif>Notícias <span>{{ $fontes[$abas['lista']]->sum() }}</span></a>
            </nav>
        @endunless
    </div>

    @if ($aba === 'resumo')
        @if (! $resumo)
            <div class="resumo-grelha">
                <div class="resumo-principal">
                    <div class="vazio">
                        <h2>Ainda não há nenhum resumo</h2>
                        <p>O primeiro sai na próxima segunda ou quinta-feira às 08:00. Para não esperar, carregue em “Recolher agora”.</p>
                    </div>
                </div>
                <aside class="resumo-lado">@include('painel.noticias-vertentes')</aside>
            </div>
        @else
            @php
                $c = $resumo->conteudo;
                $destaques = $c['destaques'] ?? [];
                // quantos destaques há de cada nível (ex.: "1 crítico · 2 alto")
                $porNivel = collect($destaques)->pluck('nivel')->filter()->countBy()
                    ->sortBy(fn ($n, $k) => array_search($k, \App\Models\ResumoIa::NIVEIS, true));
                $nomeNivel = $ciber ? ['critico' => 'crítico', 'alto' => 'alto', 'medio' => 'médio', 'baixo' => 'baixo']
                    : ['critico' => 'alta', 'alto' => 'alta', 'medio' => 'média', 'baixo' => 'baixa'];
            @endphp
            @if ($resumos->isNotEmpty() && $resumo->id !== $resumos->first()->id)
                <p class="faixa-info" role="note">Está a ver um resumo anterior. <a href="{{ route('noticias', ['ver' => $abas['resumo']]) }}">Ver o mais recente ›</a></p>
            @endif

            {{-- Duas colunas: à esquerda o panorama e os destaques por ordem de prioridade (perigo, na cibersegurança);
                 à direita o que interessa à NEXUS e as ideias de posts --}}
            <div class="resumo-grelha">
                <div class="resumo-principal">
                    <header class="resumo-cabeca">
                        <div class="resumo-cabeca-meta">
                            {{-- A data abre o menu dos resumos desta vertente (os 8 mais recentes e "Ver todos") --}}
                            <details class="resumo-escolher" data-fecha-fora>
                                <summary class="resumo-periodo" title="Escolher outro resumo">{{ $dia($resumo->inicio) }} a {{ $dia($resumo->fim) }}
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                                </summary>
                                <div class="resumo-escolher-lista">
                                    <p>Resumos de {{ $nomeVertente }}</p>
                                    @foreach ($resumos->take(8) as $r)
                                        <a href="{{ route('noticias', array_filter(['ver' => $abas['resumo'], 'resumo' => $loop->first ? null : $r->id])) }}"
                                           @if ($r->id === $resumo->id) aria-current="true" @endif>
                                            <b>{{ $dia($r->inicio) }} a {{ $dia($r->fim) }}</b>
                                            <span>{{ $tituloResumo($r) }}</span>
                                            @if ($loop->first)<small>Mais recente</small>@endif
                                        </a>
                                    @endforeach
                                    <a class="resumo-escolher-todos" href="{{ route('noticias', ['ver' => $abas['anteriores']]) }}">Ver todos os resumos anteriores ({{ $resumos->count() }}) ›</a>
                                </div>
                            </details>
                            <span class="resumo-contagem">{{ $quantas($resumo->n_noticias) }} · {{ $fontesDoResumo }} {{ $fontesDoResumo === 1 ? 'fonte' : 'fontes' }}</span>
                            {{-- do último resumo: as notícias que entraram nos destaques, na lista (com o filtro "Em destaque") --}}
                            @if ($niveis && $resumo->id === $resumos->first()?->id)
                                <a class="resumo-ver-noticias" href="{{ route('noticias', ['ver' => $abas['lista'], 'destaque' => 1]) }}">Ver as notícias do resumo ›</a>
                            @endif
                        </div>
                        <h2>{{ $tituloResumo($resumo) }}</h2>
                        @if (! empty($c['introducao']))<p class="resumo-intro">{{ $c['introducao'] }}</p>@endif
                        @if ($porNivel->isNotEmpty())
                            <div class="resumo-niveis">
                                <span>{{ count($destaques) }} {{ count($destaques) === 1 ? 'destaque' : 'destaques' }}</span>
                                @foreach ($porNivel as $nivel => $n)<span class="nivel nivel--{{ $nivel }}">{{ $n }} {{ $nomeNivel[$nivel] }}</span>@endforeach
                            </div>
                        @endif
                    </header>

                    <section class="resumo-seccao">
                        <div class="resumo-seccao-topo">
                            <h3 class="resumo-titulo">Destaques <span>{{ count($destaques) }}</span>
                                @if ($porNivel->isNotEmpty())<small>por ordem de {{ $ciber ? 'perigo' : 'prioridade' }}</small>@endif
                            </h3>
                        </div>
                        <ol class="destaques">
                            @foreach ($destaques as $i => $d)
                                @php
                                    $deste = collect($d['noticias'] ?? [])->map(fn ($id) => $noticiasDoResumo[$id] ?? null)->filter();
                                    $etiqueta = \App\Models\ResumoIa::etiquetaNivel($d['nivel'] ?? null, $vertente);
                                @endphp
                                <li class="destaque @if ($etiqueta) destaque--{{ $d['nivel'] }} @endif">
                                    <span class="destaque-num" aria-hidden="true">{{ $i + 1 }}</span>
                                    <div class="destaque-corpo">
                                        <div class="destaque-topo">
                                            @if ($etiqueta)<span class="nivel nivel--{{ $d['nivel'] }}">{{ $etiqueta }}</span>@endif
                                            <h4>{{ $d['titulo'] }}</h4>
                                        </div>
                                        <p>{{ $d['resumo'] }}</p>
                                        @if (! empty($d['acao']))
                                            <div class="destaque-acao">
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6L9 17l-5-5"/></svg>
                                                <p><b>O que fazer</b> {{ $d['acao'] }}</p>
                                            </div>
                                        @endif
                                        @if ($deste->isNotEmpty())
                                            <details class="destaque-fontes">
                                                <summary>
                                                    <span class="destaque-logos" aria-hidden="true">
                                                        @foreach ($deste->pluck('fonte')->unique()->take(4) as $nomeFonte)
                                                            @if ($u = $logo($nomeFonte))<img src="{{ $u }}" alt="" width="18" height="18">@endif
                                                        @endforeach
                                                    </span>
                                                    {{ $quantas($deste->count()) }} · {{ $deste->pluck('fonte')->unique()->implode(', ') }}
                                                </summary>
                                                <ul class="destaque-links">
                                                    @foreach ($deste as $n)
                                                        <li><a href="{{ $n->link }}" target="_blank" rel="noopener noreferrer">{{ $n->tituloLegivel() }} ↗</a> <small>{{ $n->fonte }}</small></li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        @endif
                                    </div>
                                    <form method="POST" action="{{ route('requests.store') }}" class="destaque-post" data-a-enviar="A pedir…">
                                        @csrf
                                        <input type="hidden" name="topic" value="{{ $tema($prefixoPost.$d['titulo'].'. '.$d['resumo']) }}">
                                        <input type="hidden" name="formato" value="imagem">
                                        @if ($deste->isNotEmpty())
                                            {{-- a notícia do destaque: dá a imagem ao post --}}
                                            <input type="hidden" name="noticia" value="{{ ($deste->first(fn ($n) => ! \App\Services\FotoDeUrl::googleNoticias($n->link)) ?? $deste->first())->id }}">
                                        @endif
                                        <button type="submit" class="btn-post" title="Pedir à IA um post sobre este tema">{!! $maisIcone !!} Pedir um post</button>
                                    </form>
                                </li>
                            @endforeach
                        </ol>
                    </section>
                </div>

                <aside class="resumo-lado">
                    @include('painel.noticias-vertentes')
                    @if (! empty($c['para_a_nexus']))
                        <section class="lado-caixa lado-caixa--nexus">
                            <h3>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 18h6M10 22h4M12 2a7 7 0 0 0-4 12.7V17h8v-2.3A7 7 0 0 0 12 2z"/></svg>
                                Para a NEXUS
                            </h3>
                            <p>{{ $c['para_a_nexus'] }}</p>
                        </section>
                    @endif
                    @if (! empty($c['ideias_posts']))
                        <section class="lado-caixa">
                            <h3>Ideias de posts <span>{{ count($c['ideias_posts']) }}</span></h3>
                            <ul class="ideias-lista">
                                @foreach ($c['ideias_posts'] as $ideia)
                                    <li>
                                        <form method="POST" action="{{ route('requests.store') }}" data-a-enviar="A pedir…">
                                            @csrf
                                            <input type="hidden" name="topic" value="{{ $tema($ideia) }}">
                                            <input type="hidden" name="formato" value="imagem">
                                            <p>{{ $ideia }}</p>
                                            <button type="submit" class="btn-post" title="Pedir à IA este post">{!! $maisIcone !!} Pedir este post</button>
                                        </form>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                </aside>
            </div>
        @endif

    @elseif ($aba === 'lista')
        @include('painel.noticias-lista')

    @else
        {{-- Resumos anteriores: agrupados por mês, do mais recente para o mais antigo. Em cada um: as datas num bloco, o título,
             os primeiros destaques e quantos há de cada nível (os resumos antigos não têm nível) --}}
        <div class="resumo-grelha">
        <div class="resumo-principal">
        <p class="resumos-todos-topo"><b>Todos os resumos</b> <a href="{{ route('noticias', ['ver' => $abas['resumo']]) }}">‹ Voltar ao último resumo</a></p>
        @if ($resumos->isEmpty())
            <div class="vazio">
                <h2>Ainda não há resumos</h2>
                <p>Saem à segunda e à quinta-feira, depois de cada recolha.</p>
            </div>
        @else
            @php
                $mes = fn ($d) => $d->locale('pt_PT')->translatedFormat('M');
            @endphp
            @foreach ($resumos->groupBy(fn ($r) => $r->fim->format('Y-m')) as $ym => $doMes)
                <section class="noticias-dia">
                    <h3>{{ ucfirst(\Illuminate\Support\Carbon::parse($ym.'-01')->locale('pt_PT')->translatedFormat('F \d\e Y')) }} <span>{{ $doMes->count() }}</span></h3>
                    <ul class="anteriores">
                        @foreach ($doMes as $r)
                            @php
                                $destaquesDe = $r->conteudo['destaques'] ?? [];
                                $niveisDe = collect($destaquesDe)->pluck('nivel')->filter()->countBy()
                                    ->sortBy(fn ($n, $k) => array_search($k, \App\Models\ResumoIa::NIVEIS, true));
                                $recente = $r->id === $ultimos[$r->vertente]?->id;
                                $nomeNivelCurto = $nomeNivelDe($r->vertente);
                                $mesmoMes = $r->inicio->format('Y-m') === $r->fim->format('Y-m');
                            @endphp
                            <li>
                                <a href="{{ route('noticias', array_filter(['ver' => $abas['resumo'], 'resumo' => $recente ? null : $r->id])) }}"
                                   @if ($resumo && $resumo->id === $r->id && ! $recente) aria-current="true" @endif>
                                    <span class="anterior-data" aria-label="{{ $dia($r->inicio) }} a {{ $dia($r->fim) }}">
                                        <b>{{ $r->inicio->day }}–{{ $r->fim->day }}</b>
                                        <small>{{ $mesmoMes ? $mes($r->fim) : $mes($r->inicio).'–'.$mes($r->fim) }}</small>
                                    </span>
                                    <span class="anterior-corpo">
                                        <span class="anterior-titulo"><b>{{ $tituloResumo($r) }}</b>
                                            @if ($recente)<span class="resumos-lista-recente">Mais recente</span>@endif</span>
                                        @if ($destaquesDe)
                                            <span class="anterior-destaques">{{ collect($destaquesDe)->take(3)->pluck('titulo')->implode(' · ') }}{{ count($destaquesDe) > 3 ? ' …' : '' }}</span>
                                        @endif
                                        <small>{{ $quantas($r->n_noticias) }} · {{ count($destaquesDe) }} {{ count($destaquesDe) === 1 ? 'destaque' : 'destaques' }}</small>
                                    </span>
                                    <span class="anterior-niveis">
                                        @foreach ($niveisDe as $nivel => $n)<span class="nivel nivel--{{ $nivel }}">{{ $n }} {{ $nomeNivelCurto[$nivel] }}</span>@endforeach
                                    </span>
                                    <span class="resumos-lista-seta" aria-hidden="true">›</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        @endif
        </div>
        <aside @class(['resumo-lado', 'lista-lado' => $resumos->isNotEmpty()])>@include('painel.noticias-vertentes')</aside>
        </div>
    @endif
</div>

@if ($aTrabalhar)
<script>
// Enquanto o agente trabalha, a página volta a carregar sozinha (só 20 s depois, para dar tempo de ler).
setTimeout(function () { location.reload(); }, 20000);
</script>
@endif
<script>
// O menu dos resumos (na data do resumo) fecha ao carregar fora dele ou com Esc.
document.addEventListener('click', function (e) {
    document.querySelectorAll('details[data-fecha-fora][open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; });
});
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') document.querySelectorAll('details[data-fecha-fora][open]').forEach(function (d) { d.open = false; });
});
</script>
@endsection
