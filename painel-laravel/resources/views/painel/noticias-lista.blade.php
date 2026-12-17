{{-- As notícias de uma vertente (IA, parceiros tecnológicos ou cibersegurança) ou, no Geral (?ver=todas), das três juntas, todas organizadas da mesma maneira, em duas
     colunas como o resumo: à esquerda as notícias agrupadas por dia, uma por linha, com "Post" à direita; à direita a procura,
     "Em destaque no último resumo" e as fontes numa lista (com o ícone ou o logótipo e o número de notícias).
     As notícias que entraram no último resumo mostram o nível do destaque (prioridade ou, na cibersegurança, perigo).
     Na caixa das fontes, "Adicionar" abre a janela para acrescentar um site (#dlg-fonte); as acrescentadas ($fontesManuais) têm × para as tirar.
     Usa $ver, $vertente, $fontes[$ver], $fontesManuais, $fonte, $procura, $lista, $niveis, $soDestaques, $interesse e $interesses do controlador e $logo, $logoMarca,
     $tema, $vertentesGeral, $abasDe e $icone da página. No Geral, à direita escolhe-se a vertente em vez da fonte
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
                                'vertenteDe' => $todas && isset($vertentesGeral[$n->vertente])
                                    ? [$vertentesGeral[$n->vertente][0], route('noticias', ['ver' => $abasDe[$n->vertente]['lista']])] : null,
                                'resumoDe' => isset($abasDe[$n->vertente]) ? route('noticias', ['ver' => $abasDe[$n->vertente]['resumo']]) : null])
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
        @include('painel.noticias-vertentes')

        @unless ($todas)
        <nav class="lado-caixa" aria-label="Filtrar as notícias">
            <h3>
                {{ $deMarcas ? 'Marcas' : 'Fontes' }}
                <button type="button" class="fontes-adicionar" data-abrir-dialogo="dlg-fonte">+ Adicionar</button>
            </h3>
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
                    @php($manual = $fontesManuais[$nome] ?? null)
                    <li @class(['fonte-manual' => $manual])>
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
                        @if ($manual)
                            <form method="POST" action="{{ route('noticias.fontes.destroy', $manual) }}"
                                  data-confirm="Tirar a fonte “{{ $nome }}”? As notícias que vieram dela saem também.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="fonte-tirar" title="Tirar esta fonte" aria-label="Tirar a fonte {{ $nome }}">×</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </nav>

        {{-- "Adicionar fonte": o site (ou o feed) passa a ser lido pelo agente nesta vertente --}}
        @php($errosFonte = $errors->getBag('fonte'))
        <dialog class="dialogo" id="dlg-fonte" aria-labelledby="dlg-fonte-titulo" @if ($errosFonte->any()) data-abrir-ao-carregar @endif>
            <form method="POST" action="{{ route('noticias.fontes.store') }}" class="dialogo-form" data-a-enviar="A procurar as notícias do site…">
                @csrf
                <input type="hidden" name="ver" value="{{ $ver }}">
                <div class="dialogo-topo">
                    <h2 id="dlg-fonte-titulo">Adicionar {{ $deMarcas ? 'marca' : 'fonte' }}</h2>
                    <button type="button" class="dialogo-fechar" data-fechar-dialogo aria-label="Fechar">×</button>
                </div>
                <div class="dialogo-corpo">
                    <label for="f-nome">Nome</label>
                    <input id="f-nome" name="nome" required maxlength="60" value="{{ old('nome') }}" placeholder="{{ $deMarcas ? 'Ex.: Synology' : 'Ex.: Wired' }}" autofocus>
                    @if ($e = $errosFonte->first('nome'))<div class="erro">{{ $e }}</div>@endif

                    <label for="f-url">Endereço do site</label>
                    <input id="f-url" name="url" required maxlength="700" value="{{ old('url') }}" placeholder="Ex.: https://www.wired.com" inputmode="url">
                    @if ($e = $errosFonte->first('url'))<div class="erro">{{ $e }}</div>@endif
                    <p class="dialogo-nota">O painel procura as notícias do site (o feed RSS). Também pode colar o endereço do feed.
                        Só entram notícias em português ou inglês.</p>
                </div>
                <div class="dialogo-acoes">
                    <button type="button" class="btn" data-fechar-dialogo>Cancelar</button>
                    <button type="submit" class="btn btn-principal">Adicionar</button>
                </div>
            </form>
        </dialog>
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
    </aside>
</div>
