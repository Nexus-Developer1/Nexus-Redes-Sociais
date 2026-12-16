{{-- Caixa "Vertentes" (16 dez): está em todas as páginas das Notícias (Geral, e Resumo, Notícias e Resumos anteriores de cada
     vertente), com a aberta marcada. Mudar de vertente mantém o separador aberto (do Geral, que só tem notícias, vai-se para as
     Notícias da vertente); nas listas ficam também a procura e o interesse. No Geral, "Em destaque nos resumos" filtra a lista.
     Usa $vertente, $geral, $aba, $fontes, $procura, $interesse, $niveis e $soDestaques do controlador e $vertentesGeral, $abasDe
     e $icone da página. --}}
@php
    $naLista = $aba === 'lista';
    $filtros = $naLista ? array_filter(['q' => $procura, 'interesse' => $interesse]) : [];
    $irPara = fn ($v) => route('noticias', ['ver' => $abasDe[$v][$geral ? 'lista' : $aba]] + $filtros);
@endphp
<nav class="lado-caixa" aria-label="Vertentes das notícias">
    <h3>Vertentes</h3>
    <ul class="fontes-lista">
        <li>
            <a href="{{ route('noticias', $filtros) }}" @if ($geral && ! $soDestaques) aria-current="true" @endif title="Todas as notícias das três vertentes">
                <span class="fontes-lista-icone" aria-hidden="true">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                </span>
                Geral <span>{{ $fontes['todas']->sum() }}</span>
            </a>
        </li>
        @foreach ($vertentesGeral as $v => [$nomeV])
            <li>
                <a href="{{ $irPara($v) }}" @if ($vertente === $v) aria-current="true" @endif>
                    <span class="fontes-lista-icone fontes-lista-icone--vertente" aria-hidden="true">{!! $icone($v) !!}</span>
                    {{ $nomeV }} <span>{{ $fontes[$abasDe[$v]['lista']]->sum() }}</span>
                </a>
            </li>
        @endforeach
        @if ($geral && $naLista && $niveis)
            <li>
                <a href="{{ route('noticias', array_filter(['destaque' => $soDestaques ? null : 1] + $filtros)) }}" @if ($soDestaques) aria-current="true" @endif>
                    <span class="fontes-lista-icone fontes-lista-icone--destaque" aria-hidden="true">★</span>
                    Em destaque nos resumos <span>{{ count($niveis) }}</span>
                </a>
            </li>
        @endif
    </ul>
</nav>
