{{-- Uma notícia com "Post" (nas três vertentes das Notícias, agrupadas por dia): ligação para a fonte e
     "Pedir um post" (um pedido normal à IA: fica em "Para aprovar", nada sai sem aprovação). O texto vem de fora: só como texto.
     Recebe $n (a notícia), $imagem (logótipo ou null), $pedido (o tema do post para a IA), $nivel (opcional: o nível do destaque
     do último resumo onde a notícia entrou) e $icone (opcional: a imagem é o
     ícone quadrado do site, como nas notícias de IA, e não o logótipo largo de uma marca). O título aparece em
     português quando a IA já o traduziu (o original fica ao passar o rato). Se já houver um post pedido desta notícia
     ($pedidos, do controlador), em vez de "Post" aparece "Post pedido" ou "Ver o post": não se pede duas vezes.
     "Tenho interesse" / "Não tenho interesse" (15 dez): uma marca da equipa (a última escolha vale; carregar outra vez tira-a).
     As marcadas sem interesse ficam esbatidas. No Geral, $vertenteDe (opcional: [nome, ligação]) mostra de onde é e leva às notícias dessa vertente; o nível
     leva ao resumo da vertente ($resumoDe). --}}
@php
    $jaPedido = $pedidos[$n->id] ?? null;
    $marca = $n->interesse === null ? null : ($n->interesse ? 'sim' : 'nao');
    $quem = $n->interessePor ? ' por '.$n->interessePor->name.($n->interesse_em ? ' a '.$n->interesse_em->format('d/m \à\s H:i') : '') : '';
@endphp
<article @class(['noticia-cartao', 'noticia-parceiro', 'noticia-cartao--sem-interesse' => $marca === 'nao']) id="noticia-{{ $n->id }}">
    @if ($imagem && ! empty($icone))
        <img class="noticia-logo" src="{{ $imagem }}" alt="" width="40" height="40" loading="lazy">
    @elseif ($imagem)
        <img class="noticia-marca" src="{{ $imagem }}" alt="{{ $n->fonte }}" loading="lazy">
    @else
        <span class="noticia-logo noticia-iniciais" aria-hidden="true">{{ mb_strtoupper(mb_substr($n->fonte, 0, 3)) }}</span>
    @endif
    <span class="noticia-texto">
        <a href="{{ $n->link }}" target="_blank" rel="noopener noreferrer" @if ($n->titulo_pt) title="Original: {{ $n->titulo }}" @endif><b>{{ $n->tituloLegivel() }}</b></a>
        <span class="noticia-meta">
            @if (! empty($vertenteDe))<a class="geral-etiqueta" href="{{ $vertenteDe[1] }}" title="Ver as notícias de {{ $vertenteDe[0] }}">{{ $vertenteDe[0] }}</a>@endif
            @isset($nivel)
                @if (! empty($resumoDe))
                    <a class="nivel nivel--{{ $nivel ?: 'resumo' }}" href="{{ $resumoDe }}" title="Ver no resumo">{{ \App\Models\ResumoIa::etiquetaNivel($nivel, $n->vertente) ?? 'No resumo' }}</a>
                @else
                    <span class="nivel nivel--{{ $nivel ?: 'resumo' }}">{{ \App\Models\ResumoIa::etiquetaNivel($nivel, $n->vertente) ?? 'No resumo' }}</span>
                @endif
            @endisset
            <small>{{ $n->fonte }}{{ $n->publicada_em ? ' · '.$n->publicada_em->format('H:i') : '' }}</small>
        </span>
        @if ($n->descricao)<span class="noticia-desc">{{ $n->descricao }}</span>@endif
    </span>
    <div class="noticia-acoes">
    @if ($jaPedido?->post)
        <a class="btn-post btn-post--feito" href="{{ \App\Http\Controllers\PainelController::linkDoPost($jaPedido->post) }}" title="Já há um post feito a partir desta notícia">✓ Ver o post</a>
    @elseif ($jaPedido)
        <span class="btn-post btn-post--feito" title="A IA está a fazer o post desta notícia">✓ Post pedido</span>
    @else
        <form method="POST" action="{{ route('requests.store') }}" data-a-enviar="A pedir…">
            @csrf
            <input type="hidden" name="topic" value="{{ $tema($pedido) }}">
            <input type="hidden" name="formato" value="imagem">
            <input type="hidden" name="noticia" value="{{ $n->id }}">
            <button type="submit" class="btn-post" title="Pedir à IA um post sobre esta notícia">{!! $maisIcone !!} Post</button>
        </form>
    @endif
    <form method="POST" action="{{ route('noticias.interesse', $n) }}" class="interesse">
        @csrf
        <button type="submit" name="interesse" value="sim" class="btn-interesse btn-interesse--sim" aria-pressed="{{ $marca === 'sim' ? 'true' : 'false' }}"
                title="{{ $marca === 'sim' ? 'Marcada com interesse'.$quem.'. Carregue outra vez para tirar.' : 'Marcar como interessante' }}">Tenho interesse</button>
        <button type="submit" name="interesse" value="nao" class="btn-interesse btn-interesse--nao" aria-pressed="{{ $marca === 'nao' ? 'true' : 'false' }}"
                title="{{ $marca === 'nao' ? 'Marcada sem interesse'.$quem.'. Carregue outra vez para tirar.' : 'Marcar como sem interesse' }}">Não tenho interesse</button>
    </form>
    </div>
</article>
