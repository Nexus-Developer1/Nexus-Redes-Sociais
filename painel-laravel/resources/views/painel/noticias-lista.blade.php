{{-- As notícias de uma vertente (IA, parceiros tecnológicos ou cibersegurança), todas organizadas da mesma maneira:
     procura, uma etiqueta por fonte (com o ícone ou o logótipo) e as notícias agrupadas por dia, uma por linha, com "Post" à direita.
     Usa $ver, $fontes[$ver], $fonte, $procura e $lista do controlador e $logo, $logoMarca, $soSimbolo e $tema da página. --}}
@php
    $deMarcas = $ver === 'parceiros'; // os parceiros têm o logótipo largo da marca; as outras, o ícone quadrado do site
    $daVertente = $fontes[$ver];
    $total = $daVertente->sum();
    $filtrado = $fonte || $procura !== '';
    $pedidoDe = match ($ver) {
        'parceiros' => fn ($n) => 'Post sobre uma novidade do nosso parceiro '.$n->fonte.' (a NEXUS vende e instala as soluções desta marca): '
            .$n->titulo.'. '.$n->descricao,
        'ciber' => fn ($n) => 'Post de cibersegurança para empresas, a partir desta notícia ('.$n->fonte.'): '.$n->titulo.'. '.$n->descricao
            .' Explica o risco em linguagem simples e o que uma empresa deve fazer para se proteger (a NEXUS ajuda com cibersegurança, backup e redes). '
            .'Sem alarmismo, sem nomes de vítimas e sem dizer mal de marcas.',
        default => fn ($n) => 'Post sobre esta notícia de inteligência artificial ('.$n->fonte.'): '.$n->titulo.'. '.$n->descricao
            .' Explica o que muda para as empresas e como a NEXUS pode ajudar (servidores, workstations, GPUs NVIDIA). Sem política nem polémicas.',
    };
    $nota = match ($ver) {
        'parceiros' => 'Notícias dos sites oficiais das marcas (Intel, Netgear, Ubiquiti e Micron chegam pelo Google Notícias). Entram as do último mês.',
        'ciber' => 'Notícias de sites de cibersegurança e, em Portugal, do CNCS e da imprensa (pelo Google Notícias). Entram as dos últimos 10 dias.',
        default => 'Notícias dos blogues oficiais (OpenAI, Google, NVIDIA, Microsoft…) e de sites de tecnologia. Entram as dos últimos 10 dias.',
    };
@endphp

<nav class="marcas-filtro" aria-label="Fontes">
    <a href="{{ route('noticias', array_filter(['ver' => $ver, 'q' => $procura])) }}" @if (! $fonte) aria-current="true" @endif>Todas <span>{{ $total }}</span></a>
    @foreach ($daVertente as $nome => $num)
        <a href="{{ route('noticias', array_filter(['ver' => $ver, 'fonte' => $nome, 'q' => $procura])) }}" title="{{ $nome }}"
           @class(['vazia' => $num === 0]) @if ($fonte === $nome) aria-current="true" @endif>
            @if ($deMarcas)
                @if ($u = $logoMarca($nome))<img class="marca-logo" src="{{ $u }}" alt="{{ $nome }}">@endif
                @if (! $u || in_array($nome, $soSimbolo, true)){{ $nome }}@endif
            @else
                @if ($u = $logo($nome))<img class="fonte-mini" src="{{ $u }}" alt="" width="20" height="20">@endif
                {{ $nome }}
            @endif
            <span>{{ $num }}</span>
        </a>
    @endforeach
</nav>

<form method="GET" action="{{ route('noticias') }}" class="noticias-barra noticias-barra--linha">
    <input type="hidden" name="ver" value="{{ $ver }}">
    @if ($fonte)<input type="hidden" name="fonte" value="{{ $fonte }}">@endif
    <label class="noticias-procura">
        <input type="search" name="q" aria-label="Procurar nas notícias" value="{{ $procura }}" placeholder="{{ ['parceiros' => 'Procurar (ex.: servidor, GPU, UPS)', 'ciber' => 'Procurar (ex.: ransomware, phishing, Windows)'][$ver] ?? 'Procurar (ex.: GPU, agentes, segurança)' }}">
    </label>
    <button type="submit" class="btn">Procurar</button>
    @if ($filtrado)
        <a class="btn btn-link" href="{{ route('noticias', ['ver' => $ver]) }}">Limpar</a>
    @endif
</form>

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
                    @include('painel.noticia-post', ['imagem' => $deMarcas ? $logoMarca($n->fonte) : $logo($n->fonte), 'icone' => ! $deMarcas, 'pedido' => $pedidoDe($n)])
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
<p class="resumo-ia-nota">{{ $nota }} Recolhidas à segunda e à quinta-feira.</p>
