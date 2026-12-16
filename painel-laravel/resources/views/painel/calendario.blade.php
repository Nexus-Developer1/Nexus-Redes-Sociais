@extends('layout')

@section('title', 'Calendário')

@section('body')

<div class="pagina pagina-calendario">
    <x-cabecalho titulo="Calendário" sub="Os posts e as ideias de cada dia. Carregue num post para o abrir, ou no + de um dia para criar um.">
        @if ($podeProporIdeias)
            <form method="post" action="{{ route('calendario.propor') }}">
                @csrf
                <button class="btn" title="A IA propõe os temas da próxima semana (feriados, dias especiais e produtos). Também o faz sozinha à segunda-feira.">✨ Propor ideias</button>
            </form>
        @endif
        <a class="btn btn-principal" href="{{ route('posts.create') }}">+ Criar post</a>
    </x-cabecalho>

    {{-- Uma só barra (16 dez, "organiza esta página"): o mês à esquerda; a legenda e o total à direita --}}
    <div class="cal-barra">
        <div class="mes-nav">
            <a class="btn pequeno" href="{{ route('calendario', ['mes' => $anterior]) }}" title="Mês anterior" aria-label="Mês anterior">‹</a>
            <h2>{{ ucfirst($mes->translatedFormat('F Y')) }}</h2>
            <a class="btn pequeno" href="{{ route('calendario', ['mes' => $seguinte]) }}" title="Mês seguinte" aria-label="Mês seguinte">›</a>
            @unless ($mes->isSameMonth(now()))
                <a class="btn pequeno" href="{{ route('calendario') }}">Hoje</a>
            @endunless
        </div>
        <div class="cal-barra-dir">
            <div class="legenda-estados" aria-label="Legenda">
                @foreach ([\App\Models\Post::IDEA, \App\Models\Post::CREATING, \App\Models\Post::PENDING, \App\Models\Post::APPROVED, \App\Models\Post::PUBLISHED, \App\Models\Post::REJECTED] as $e)
                    <span class="legenda-item"><i class="legenda-cor estado-{{ $e }}"></i>{{ \App\Models\Post::LABELS[$e] }}</span>
                @endforeach
                <span class="legenda-item"><i class="legenda-cor legenda-cor--feriado"></i>Feriado</span>
            </div>
            <span class="cal-total">
                <b>{{ $totalMes }}</b> {{ $totalMes === 1 ? 'post' : 'posts' }} este mês
                @if ($semData) · <a href="{{ route('painel', ['ver' => 'ideias']) }}">{{ $semData }} sem data</a>@endif
            </span>
        </div>
    </div>
    @if (session('ok'))<div class="aviso" role="status" @if (session('a_propor')) data-espera="propor" @endif>{{ session('ok') }}</div>@endif

    {{-- A grelha ocupa a altura do ecrã (sem scroll da página) e todos os dias têm o mesmo tamanho (16 dez). Em cada dia ficam
         à vista os posts que cabem (o script por baixo esconde os outros); "+N outros" abre uma janela com todos os do dia.
         Sem script: 3 à vista. --}}
    <div class="calendario" style="--semanas: {{ intdiv(count($dias), 7) }}" data-calendario>
        @foreach (['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'] as $nome)
            <div @class(['cal-cabeca', 'cal-cabeca--fim' => in_array($nome, ['Sáb', 'Dom'])])>{{ $nome }}</div>
        @endforeach

        @foreach ($dias as $dia)
            @php
                $d = $dia['data']->locale('pt_PT');
                $resto = max(0, $dia['posts']->count() - 3);
            @endphp
            <div @class([
                'cal-dia',
                'fora' => ! $dia['doMes'],
                'hoje' => $dia['hoje'],
                'passado' => $dia['passado'],
                'fim-semana' => $d->isWeekend(),
                'tem-feriado' => $dia['feriado'],
                'vazio' => $dia['posts']->isEmpty(),
            ])>
                <div class="cal-topo">
                    <span class="num">{{ $d->format('j') }}<span class="dia-semana"> {{ rtrim($d->translatedFormat('D'), '.') }}</span></span>
                    @if ($dia['feriado'])
                        <span class="feriado" title="Feriado: {{ $dia['feriado'] }}">{{ $dia['feriado'] }}</span>
                    @endif
                    @if (! $dia['passado'])
                        <a class="mais" href="{{ route('posts.create', ['data' => $dia['chave']]) }}"
                           title="Criar post para {{ $d->translatedFormat('j \d\e F') }}" aria-label="Criar post para {{ $d->translatedFormat('j \d\e F') }}">+</a>
                    @endif
                </div>
                @foreach ($dia['posts'] as $p)
                    @include('painel.calendario-post', ['p' => $p, 'escondido' => $loop->index >= 3])
                @endforeach
                @if ($dia['posts']->isNotEmpty())
                    {{-- "+N outros" abre uma janela com todos os posts do dia (o dia não cresce) --}}
                    <button type="button" class="cal-mais-posts" data-abrir-dialogo="dia-{{ $dia['chave'] }}" @if (! $resto) hidden @endif>+{{ $resto }} {{ $resto === 1 ? 'outro' : 'outros' }}</button>
                    <dialog class="dialogo dialogo-dia" id="dia-{{ $dia['chave'] }}" aria-labelledby="dia-{{ $dia['chave'] }}-titulo">
                        <div class="dialogo-topo">
                            <h2 id="dia-{{ $dia['chave'] }}-titulo">{{ ucfirst($d->translatedFormat('l, j \d\e F')) }} <span>{{ $dia['posts']->count() }} posts</span></h2>
                            <button type="button" class="dialogo-fechar" data-fechar-dialogo aria-label="Fechar">×</button>
                        </div>
                        <div class="dialogo-corpo">
                            @foreach ($dia['posts'] as $p)
                                <a class="dia-post" href="{{ route('posts.edit', $p) }}">
                                    <span class="dia-post-hora">{{ $p->scheduled_at->format('H:i') }}</span>
                                    <span class="dia-post-titulo">{{ $p->title }}</span>
                                    <span class="estado estado-{{ $p->status }}">{{ $p->statusLabel() }}</span>
                                </a>
                            @endforeach
                            @unless ($dia['passado'])
                                <a class="btn btn-principal dia-criar" href="{{ route('posts.create', ['data' => $dia['chave']]) }}">+ Criar post neste dia</a>
                            @endunless
                        </div>
                    </dialog>
                @endif
            </div>
        @endforeach
    </div>
</div>

<script>
// Cada dia mostra os posts que cabem no quadrado; os outros escondem-se e o "+N outros" diz quantos são (abre a janela do dia).
(function () {
    var grelha = document.querySelector('[data-calendario]');
    if (!grelha) return;
    function ajustar() {
        grelha.querySelectorAll('.cal-dia').forEach(function (dia) {
            var posts = Array.prototype.slice.call(dia.querySelectorAll(':scope > .cal-post'));
            var mais = dia.querySelector(':scope > .cal-mais-posts');
            if (!posts.length || !mais) return;
            posts.forEach(function (p) { p.hidden = false; });
            mais.hidden = true;
            if (dia.scrollHeight <= dia.clientHeight) return;
            mais.hidden = false;
            var escondidos = 0;
            for (var i = posts.length - 1; i >= 1 && dia.scrollHeight > dia.clientHeight; i--) { // fica sempre pelo menos um
                posts[i].hidden = true; escondidos++;
                mais.textContent = '+' + escondidos + (escondidos === 1 ? ' outro' : ' outros');
            }
        });
    }
    ajustar();
    var espera;
    window.addEventListener('resize', function () { clearTimeout(espera); espera = setTimeout(ajustar, 100); });
    if (document.fonts) document.fonts.ready.then(ajustar);
})();
</script>
@endsection
