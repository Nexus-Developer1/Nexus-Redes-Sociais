{{-- As notícias de uma vertente (IA, parceiros tecnológicos ou cibersegurança) ou, no Geral (?ver=todas), das três juntas, todas organizadas da mesma maneira, em duas
     colunas como o resumo: à esquerda as notícias agrupadas por dia, uma por linha, com "Post" à direita; à direita a procura,
     "Em destaque no último resumo" e as fontes numa lista (com o ícone ou o logótipo e o número de notícias).
     As notícias que entraram no último resumo mostram o nível do destaque (prioridade ou, na cibersegurança, perigo).
     Usa $ver, $vertente, $fontes[$ver], $fonte, $procura, $lista, $niveis, $soDestaques, $interesse e $interesses do controlador e $logo, $logoMarca,
     $soSimbolo, $tema, $vertentesGeral, $abasDe e $icone da página. No Geral, à direita escolhe-se a vertente em vez da fonte
     (os outros filtros ficam) e cada notícia diz de que vertente é. --}}
@php
    $deMarcas = $ver === 'parceiros'; // os parceiros têm o logótipo largo da marca; as outras, o ícone quadrado do site
    $todas = $ver === 'todas'; // Geral: as três vertentes
    $daVertente = $fontes[$ver];
    $total = $daVertente->sum();
    $filtrado = $fonte || $procura !== '' || $soDestaques || $interesse;
    // os links do filtro guardam os outros filtros
    $com = fn (array $mudar) => route('noticias', array_filter(array_merge(['ver' => $ver, 'fonte' => $fonte, 'q' => $procura, 'destaque' => $soDestaques ? 1 : null, 'interesse' => $interesse], $mudar)));
    $pedidoDe = fn ($n) => (match ($n->vertente) {
        'parceiros' => fn ($n) => 'Post sobre uma novidade do nosso parceiro '.$n->fonte.' (a NEXUS vende e instala as soluções desta marca): '
            .$n->titulo.'. '.$n->descricao,
        'ciber' => fn ($n) => 'Post de cibersegurança para empresas, a partir desta notícia ('.$n->fonte.'): '.$n->titulo.'. '.$n->descricao
            .' Explica o risco em linguagem simples e o que uma empresa deve fazer para se proteger (a NEXUS ajuda com cibersegurança, backup e redes). '
            .'Sem alarmismo, sem nomes de vítimas e sem dizer mal de marcas.',
        default => fn ($n) => 'Post sobre esta notícia de inteligência artificial ('.$n->fonte.'): '.$n->titulo.'. '.$n->descricao
            .' Explica o que muda para as empresas e como a NEXUS pode ajudar (servidores, workstations, GPUs NVIDIA). Sem política nem polémicas.',
    })($n);
    // ao mudar de vertente no Geral ficam a procura e o interesse (as fontes são de cada vertente)
    $naVertente = fn ($v) => route('noticias', array_filter(['ver' => $abasDe[$v]['lista'], 'q' => $procura, 'interesse' => $interesse]));
    $nota = match ($ver) {
        'todas' => 'As notícias das três vertentes: inteligência artificial, parceiros tecnológicos e cibersegurança.',
        'parceiros' => 'Notícias dos sites oficiais das marcas (Intel, Netgear, Ubiquiti e Micron chegam pelo Google Notícias). Entram as do último mês.',
        'ciber' => 'Notícias de sites de cibersegurança e, em Portugal, do CNCS e da imprensa (pelo Google Notícias). Entram as dos últimos 10 dias.',
        default => 'Notícias dos blogues oficiais (OpenAI, Anthropic, Google, NVIDIA, Microsoft…) e de sites de tecnologia. Entram as dos últimos 10 dias.',
    };
@endphp

<div class="resumo-grelha">
    <div class="resumo-principal">
        @if ($filtrado)
            <p class="lista-filtros" role="status">
                A mostrar
                @if ($soDestaques)<b>as do último resumo</b>@endif
                @if ($interesse)<b>{{ $interesse === 'sim' ? 'com interesse' : 'sem interesse' }}</b>@endif
                @if ($fonte)<b>{{ $fonte }}</b>@endif
                @if ($procura !== '')<b>“{{ $procura }}”</b>@endif
                <a href="{{ route('noticias', ['ver' => $ver]) }}">Limpar filtros</a>
            </p>
        @endif

        @if ($lista->isEmpty())
            <div class="vazio">
                <h2>{{ $filtrado ? 'Nenhuma notícia com estes filtros' : 'Ainda não há notícias recolhidas' }}</h2>
                <p>{{ $filtrado ? 'Experimente outra fonte ou outra palavra.' : 'Carregue em “Recolher agora”.' }}</p>
            </div>
        @else
            @foreach ($lista->groupBy(fn ($n) => $n->publicada_em?->format('Y-m-d') ?? '—') as $quando => $doDia)
                <section class="noticias-dia">
                    <h3>
                        {{ $quando === '—' ? 'Sem data' : ucfirst(\Illuminate\Support\Carbon::parse($quando)->locale('pt_PT')->translatedFormat('l, j \d\e F')) }}
                        <span>{{ $doDia->count() }}</span>
                    </h3>
                    <div class="noticias-cartoes">
                        @foreach ($doDia as $n)
                            @php
                                $marcaN = $n->vertente === \App\Models\NoticiaIa::PARCEIROS;
                            @endphp
                            @include('painel.noticia-post', ['imagem' => $marcaN ? $logoMarca($n->fonte) : $logo($n->fonte), 'icone' => ! $marcaN,
                                'pedido' => $pedidoDe($n), 'nivel' => $niveis[$n->id] ?? null,
                                'vertenteDe' => $todas ? ($vertentesGeral[$n->vertente][0] ?? null) : null])
                        @endforeach
                    </div>
                </section>
            @endforeach
            @if ($lista->previousPageUrl() || $lista->nextPageUrl())
                <nav class="paginas" aria-label="Páginas">
                    @if ($lista->previousPageUrl())<a class="btn" href="{{ $lista->previousPageUrl() }}">‹ Mais recentes</a>@endif
                    <span>Página {{ $lista->currentPage() }}</span>
                    @if ($lista->nextPageUrl())<a class="btn" href="{{ $lista->nextPageUrl() }}">Mais antigas ›</a>@endif
                </nav>
            @endif
        @endif
    </div>

    <aside class="resumo-lado lista-lado">
        <form method="GET" action="{{ route('noticias') }}" class="lado-caixa lista-procura" role="search">
            <input type="hidden" name="ver" value="{{ $ver }}">
            @if ($fonte)<input type="hidden" name="fonte" value="{{ $fonte }}">@endif
            @if ($soDestaques)<input type="hidden" name="destaque" value="1">@endif
            @if ($interesse)<input type="hidden" name="interesse" value="{{ $interesse }}">@endif
            <input type="search" name="q" aria-label="Procurar nas notícias" value="{{ $procura }}" placeholder="Procurar nas notícias" title="{{ ['parceiros' => 'Ex.: servidor, GPU, UPS', 'ciber' => 'Ex.: ransomware, phishing, Windows'][$ver] ?? 'Ex.: GPU, agentes, segurança' }}">
            <button type="submit" class="btn">Procurar</button>
        </form>

        {{-- "Vertentes" fica sempre (16 dez): no Geral e em cada vertente, com a escolhida marcada. Numa vertente, as fontes/marcas
             dela aparecem numa caixa igual por baixo. A procura e o interesse ficam ao mudar de vertente. --}}
        <nav class="lado-caixa" aria-label="Filtrar pela vertente">
            <h3>Vertentes</h3>
            <ul class="fontes-lista">
                <li>
                    <a href="{{ route('noticias', array_filter(['q' => $procura, 'interesse' => $interesse])) }}" @if ($todas && ! $soDestaques) aria-current="true" @endif>
                        <span class="fontes-lista-icone" aria-hidden="true">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                        </span>
                        Geral <span>{{ $fontes['todas']->sum() }}</span>
                    </a>
                </li>
                @foreach ($vertentesGeral as $v => [$nomeV])
                    <li>
                        <a href="{{ $naVertente($v) }}" @if ($vertente === $v) aria-current="true" @endif>
                            <span class="fontes-lista-icone fontes-lista-icone--vertente" aria-hidden="true">{!! $icone($v) !!}</span>
                            {{ $nomeV }} <span>{{ $fontes[$abasDe[$v]['lista']]->sum() }}</span>
                        </a>
                    </li>
                @endforeach
                @if ($todas && $niveis)
                    <li>
                        <a href="{{ $com(['destaque' => $soDestaques ? null : 1]) }}" @if ($soDestaques) aria-current="true" @endif>
                            <span class="fontes-lista-icone fontes-lista-icone--destaque" aria-hidden="true">★</span>
                            Em destaque nos resumos <span>{{ count($niveis) }}</span>
                        </a>
                    </li>
                @endif
            </ul>
        </nav>

        @unless ($todas)
        <nav class="lado-caixa" aria-label="Filtrar as notícias">
            <h3>{{ $deMarcas ? 'Marcas' : 'Fontes' }}</h3>
            <ul class="fontes-lista">
                @if ($niveis)
                    <li>
                        <a href="{{ $com(['destaque' => $soDestaques ? null : 1, 'fonte' => null]) }}" @if ($soDestaques) aria-current="true" @endif>
                            <span class="fontes-lista-icone fontes-lista-icone--destaque" aria-hidden="true">★</span>
                            Em destaque no resumo <span>{{ count($niveis) }}</span>
                        </a>
                    </li>
                @endif
                <li>
                    <a href="{{ $com(['fonte' => null, 'destaque' => null, 'interesse' => null]) }}" @if (! $fonte && ! $soDestaques && ! $interesse) aria-current="true" @endif>
                        <span class="fontes-lista-icone" aria-hidden="true">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                        </span>
                        Todas <span>{{ $total }}</span>
                    </a>
                </li>
                @foreach ($daVertente as $nome => $num)
                    <li>
                        <a href="{{ $com(['fonte' => $fonte === $nome ? null : $nome, 'destaque' => null]) }}" title="{{ $nome }}"
                           @class(['vazia' => $num === 0]) @if ($fonte === $nome) aria-current="true" @endif>
                            @if ($deMarcas && ($u = $logoMarca($nome)))
                                <img class="fontes-lista-marca" src="{{ $u }}" alt="" loading="lazy">
                            @elseif (! $deMarcas && ($u = $logo($nome)))
                                <img class="fontes-lista-icone" src="{{ $u }}" alt="" width="22" height="22" loading="lazy">
                            @else
                                <span class="fontes-lista-icone" aria-hidden="true">{{ mb_strtoupper(mb_substr($nome, 0, 1)) }}</span>
                            @endif
                            {{ $nome }} <span>{{ $num }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
        @endunless

        {{-- "Tenho interesse" / "Não tenho interesse": ver só as marcadas --}}
        <nav class="lado-caixa" aria-label="Filtrar pelo interesse">
            <h3>Interesse</h3>
            <ul class="fontes-lista">
                @foreach (['sim' => ['Tenho interesse', '✓'], 'nao' => ['Não tenho interesse', '✕']] as $valor => [$nome, $simbolo])
                    <li>
                        <a href="{{ $com(['interesse' => $interesse === $valor ? null : $valor]) }}" @class(['vazia' => ! ($interesses[$valor] ?? 0)])
                           @if ($interesse === $valor) aria-current="true" @endif>
                            <span class="fontes-lista-icone fontes-lista-icone--{{ $valor }}" aria-hidden="true">{{ $simbolo }}</span>
                            {{ $nome }} <span>{{ $interesses[$valor] ?? 0 }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        <p class="resumo-ia-nota">{{ $nota }} Recolhidas à segunda e à quinta-feira. Os títulos são traduzidos pela IA (o original aparece ao passar o rato).</p>
    </aside>
</div>
