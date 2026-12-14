{{-- Uma notícia com "Post" (vertentes "Parceiros tecnológicos" e "Cibersegurança" das Notícias): ligação para a fonte e
     "Pedir um post" (um pedido normal à IA: fica em "Para aprovar", nada sai sem aprovação). O texto vem de fora: só como texto.
     Recebe $n (a notícia), $imagem (logótipo ou null), $pedido (o tema do post para a IA) e $icone (opcional: a imagem é o
     ícone quadrado do site, como nas notícias de IA, e não o logótipo largo de uma marca). --}}
<article class="noticia-cartao noticia-parceiro">
    @if ($imagem && ! empty($icone))
        <img class="noticia-logo" src="{{ $imagem }}" alt="" width="40" height="40" loading="lazy">
    @elseif ($imagem)
        <img class="noticia-marca" src="{{ $imagem }}" alt="{{ $n->fonte }}" loading="lazy">
    @else
        <span class="noticia-logo noticia-iniciais" aria-hidden="true">{{ mb_strtoupper(mb_substr($n->fonte, 0, 3)) }}</span>
    @endif
    <span class="noticia-texto">
        <a href="{{ $n->link }}" target="_blank" rel="noopener noreferrer"><b>{{ $n->titulo }}</b></a>
        @if ($n->descricao)<span class="noticia-desc">{{ $n->descricao }}</span>@endif
        <small>{{ $n->fonte }}{{ $n->publicada_em ? ' · '.$dia($n->publicada_em) : '' }}</small>
    </span>
    <form method="POST" action="{{ route('requests.store') }}" data-a-enviar="A pedir…">
        @csrf
        <input type="hidden" name="topic" value="{{ $tema($pedido) }}">
        <input type="hidden" name="formato" value="imagem">
        <button type="submit" class="btn-post" title="Pedir à IA um post sobre esta notícia">{!! $maisIcone !!} Post</button>
    </form>
</article>
