{{-- Barra lateral escura do ADN Nexus (igual à do portal e da Nexus Infra): marca, secções do painel e quem está ligado. --}}
@php
    $porEstado = \App\Models\Post::contagens(); // contado uma vez por página (o resumo da fila usa o mesmo)
    $contar = fn (array $estados) => collect($estados)->sum(fn ($s) => $porEstado[$s] ?? 0);
    $verAtual = request()->routeIs('painel') ? request()->query('ver', 'fila') : null;
    // pedidos à IA ainda sem post (a fazer ou que falharam): aparecem no topo de "Ideias e em criação"
    $pedidosAbertos = \App\Models\PostRequest::whereNull('post_id')->whereIn('status', ['new', 'in_progress', 'failed'])->count();
    $pessoa = auth()->user();
    // os posts que esta pessoa pediu à IA e ainda estão a ser feitos: "A IA está a fazer", por baixo de "Notícias"
    $aFazer = \App\Models\PostRequest::with('noticia')->where('user_id', $pessoa->id)
        ->whereIn('status', ['new', 'in_progress'])->latest('id')->limit(5)->get();
    $iniciais = collect(preg_split('/\s+/', trim($pessoa->name)))->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->take(2)->implode('');
    $icones = [
        'fila' => '<path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="9"/>',
        'agendados' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'historico' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
        'ideias' => '<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-3.5 10.9c.6.4 1 1.1 1 1.8V16h5v-.3c0-.7.4-1.4 1-1.8A6 6 0 0 0 12 3z"/>',
    ];
@endphp
<aside class="lateral" id="menu-lateral" data-lateral>
    <div class="lateral__topo">
        {{-- Como nas outras aplicações da suite, o logótipo volta ao portal --}}
        <a class="lateral__marca" href="{{ config('portal.ligado') ? config('portal.url') : route('painel') }}"
           @if (config('portal.ligado')) title="Voltar ao portal" @endif>
            <img src="{{ asset('modelos/logo-nexus.png') }}" alt="Nexus" width="150" height="28">
            <span>Redes sociais</span>
        </a>
        <button class="lateral__fechar" type="button" data-fechar-lateral aria-label="Fechar menu">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
    </div>

    <nav class="lateral__nav" aria-label="Navegação principal">
        <p class="lateral__grupo">Posts</p>
        @foreach (\App\Http\Controllers\PainelController::SECTIONS as $chave => [$titulo, $estados])
            {{-- o Histórico só cresce: sem número (o número do menu é o que pede atenção) --}}
            @php($num = $chave === 'historico' ? 0 : $contar($estados) + ($chave === 'ideias' ? $pedidosAbertos : 0))
            <a class="nav-item {{ $verAtual === $chave ? 'nav-item--activo' : '' }}" href="{{ route('painel', $chave === 'fila' ? [] : ['ver' => $chave]) }}"
               @if ($verAtual === $chave) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icones[$chave] !!}</svg>
                <span>{{ $titulo }}</span>
                @if ($num > 0)<span class="nav-num {{ $chave === 'fila' ? 'nav-num--forte' : '' }}">{{ $num }}</span>@endif
            </a>
        @endforeach

        <p class="lateral__grupo">Planear</p>
        <a class="nav-item {{ request()->routeIs('calendario') ? 'nav-item--activo' : '' }}" href="{{ route('calendario') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>
            <span>Calendário</span>
        </a>
        {{-- Biblioteca e Parceiros saíram do menu a 24 nov (a pedido): as páginas continuam em /biblioteca e /parceiros
             e abrem-se pelo editor ("Da biblioteca…" e a ligação "lista" no passo 4). --}}

        <p class="lateral__grupo">Acompanhar</p>
        <a class="nav-item {{ request()->routeIs('noticias*') ? 'nav-item--activo' : '' }}" href="{{ route('noticias') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h13a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2z"/><path d="M19 9h1a1 1 0 0 1 1 1v8a3 3 0 0 1-3 3"/><path d="M8 9h7M8 13h7M8 17h4"/></svg>
            <span>Notícias</span>
        </a>

        {{-- Posts pedidos à IA ainda a ser feitos (rodinha e barra a carregar). O layout pergunta ao servidor como estão e,
             quando acabam, mostra um aviso no canto (e uma notificação do sistema, se a pessoa deixou). --}}
        <div class="lateral__tarefas" data-pedidos-a-fazer="{{ $aFazer->pluck('id')->join(',') }}" @if ($aFazer->isEmpty()) hidden @endif>
            <p class="lateral__grupo">A IA está a fazer</p>
            @foreach ($aFazer as $r)
                <div class="tarefa" data-tarefa="{{ $r->id }}" title="{{ $r->nomeCurto() }}">
                    <span class="tarefa__rodinha" aria-hidden="true"></span>
                    <span class="tarefa__texto">{{ $r->nomeCurto() }}</span>
                    <span class="tarefa__barra" aria-hidden="true"></span>
                </div>
            @endforeach
        </div>

        @if ($pessoa->is_admin)
            <p class="lateral__grupo">Gestão</p>
            <a class="nav-item {{ request()->routeIs('users.*') ? 'nav-item--activo' : '' }}" href="{{ config('portal.ligado') ? config('portal.url').'/gestao/utilizadores' : route('users.index') }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M21.5 20a6.5 6.5 0 0 0-4-6"/></svg>
                <span>Utilizadores</span>
            </a>
        @endif

        <a class="btn btn-principal lateral__criar" href="{{ route('posts.create') }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            Criar post
        </a>
    </nav>

    <div class="lateral__pessoa">
        {{-- Com o portal ligado, a conta é a do portal: o nome e as iniciais só mostram quem é, sem ligação (16 dez) --}}
        @if (config('portal.ligado'))
            <span class="lateral__avatar">{{ $iniciais }}</span>
            <span class="lateral__quem">
                <span class="lateral__nome">{{ $pessoa->name }}</span>
                <span class="lateral__papel">{{ $pessoa->email }}</span>
            </span>
        @else
            <a class="lateral__avatar" href="{{ route('conta') }}" title="A minha conta">{{ $iniciais }}</a>
            <a class="lateral__quem" href="{{ route('conta') }}" title="A minha conta">
                <span class="lateral__nome">{{ $pessoa->name }}</span>
                <span class="lateral__papel">{{ $pessoa->email }}</span>
            </a>
        @endif
        {{-- Com o portal ligado, sair é sair da suite (a sessão é a mesma) --}}
        <form method="POST" action="{{ config('portal.ligado') ? config('portal.url').'/sair' : route('logout') }}">
            @csrf
            <button type="submit" class="lateral__sair" title="Terminar sessão" aria-label="Terminar sessão">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
            </button>
        </form>
    </div>
</aside>
