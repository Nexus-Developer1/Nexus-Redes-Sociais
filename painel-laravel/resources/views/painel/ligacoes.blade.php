@extends('layout')

@section('title', 'Ligar redes')

@section('body')
{{-- "Ligar redes" (30 dez): só administradores. Escolhem-se as redes, faz-se o login na Meta e o painel passa a publicar lá. --}}
@php
    $ligada = $ligacao->ligada();
    $redes = [
        'facebook' => ['Facebook', $ligacao->pagina_nome, 'M15 3h-3a4 4 0 0 0-4 4v3H5v4h3v7h4v-7h3l1-4h-4V7a1 1 0 0 1 1-1h3z'],
        'instagram' => ['Instagram', $ligacao->instagram_nome ? '@'.$ligacao->instagram_nome : null, 'M7 3h10a4 4 0 0 1 4 4v10a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V7a4 4 0 0 1 4-4zM12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM17.5 6.5h.01'],
    ];
@endphp
<div class="pagina pagina-ligacoes">
    <x-cabecalho titulo="Ligar redes" sub="As contas onde o painel publica sozinho os posts aprovados. Só os administradores veem esta página." />

    @if (session('ok'))<div class="aviso" role="status">{{ session('ok') }}</div>@endif
    @if (session('erro'))<div class="aviso erro" role="alert">{{ session('erro') }}</div>@endif
    @if ($errors->any())<div class="aviso erro" role="alert">@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</div>@endif

    @if ($paginas)
        <form method="POST" action="{{ route('ligacoes.pagina') }}" class="bloco lig-bloco">
            @csrf
            <h2>Qual é a página da NEXUS?</h2>
            <p class="lig-nota">A sua conta gere várias páginas. O painel publica só na que escolher.</p>
            @foreach ($paginas as $p)
                <label class="lig-escolha">
                    <input type="radio" name="pagina" value="{{ $p['id'] }}" required>
                    <span><b>{{ $p['nome'] }}</b> <small>{{ $p['instagram_nome'] ? 'Instagram: @'.$p['instagram_nome'] : 'sem Instagram associado' }}</small></span>
                </label>
            @endforeach
            <div><button type="submit" class="btn btn-principal">Usar esta página</button></div>
        </form>
    @endif

    <section class="bloco lig-bloco">
        <h2>Redes</h2>
        <ul class="lig-redes">
            @foreach ($redes as $chave => [$nome, $conta, $icone])
                <li>
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icone }}"/></svg>
                    <div><b>{{ $nome }}</b><small>{{ $conta ?? ($ligada ? 'Esta página não tem Instagram associado' : 'Por ligar') }}</small></div>
                    @if ($ligada && $conta)
                        <span @class(['lig-estado', 'lig-estado--sim' => $ligacao->$chave])>{{ $ligacao->$chave ? 'Ligado' : 'Desligado' }}</span>
                        <form method="POST" action="{{ route('ligacoes.rede', $chave) }}"
                              @if (! $ligacao->$chave && $aprovados) data-confirm="Os posts já aprovados ({{ $aprovados }}) passam a sair no {{ $nome }} à hora marcada. Ligar?" @endif>
                            @csrf
                            <input type="hidden" name="ligar" value="{{ $ligacao->$chave ? 0 : 1 }}">
                            <button type="submit" class="btn btn-contorno pequeno">{{ $ligacao->$chave ? 'Desligar' : 'Ligar' }}</button>
                        </form>
                    @else
                        <span class="lig-estado">Por ligar</span>
                    @endif
                </li>
            @endforeach
            <li>
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16v16H4zM8 11v5M8 8v.01M12 16v-5M16 16v-3a2 2 0 0 0-4 0"/></svg>
                <div><b>LinkedIn</b><small>Publica-se à mão por agora: a ligação ainda não está feita</small></div>
                <span class="lig-estado">À mão</span>
            </li>
        </ul>

        @if ($ligacao->temApp())
            <form method="POST" action="{{ route('ligacoes.ligar') }}" class="lig-ligar">
                @csrf
                <fieldset>
                    <legend>{{ $ligada ? 'Ligar de novo ou mudar de conta' : 'Escolha as redes a ligar' }}</legend>
                    @foreach ($redes as $chave => [$nome])
                        <label><input type="checkbox" name="redes[]" value="{{ $chave }}" @checked(! $ligada || $ligacao->$chave)> {{ $nome }}</label>
                    @endforeach
                </fieldset>
                <button type="submit" class="btn {{ $ligada ? 'btn-contorno' : 'btn-principal' }}">{{ $ligada ? 'Ligar de novo' : 'Ligar' }}</button>
            </form>
            <p class="lig-nota">Abre a página da Meta: entre com a conta que gere a página da NEXUS e aceite as permissões. A palavra-passe fica só na Meta.
                @if ($aprovados)<b>Atenção:</b> depois de ligar, {{ $aprovados === 1 ? 'o post já aprovado sai' : 'os '.$aprovados.' posts já aprovados saem' }} à hora marcada.@endif</p>
        @else
            <p class="lig-nota">Para ligar, falta primeiro a app da Meta (em baixo). Só se faz uma vez.</p>
        @endif

        @if ($ligada)
            <div class="lig-acoes">
                <small>Ligado {{ $ligacao->autor ? 'por '.$ligacao->autor->name : '' }} a {{ $ligacao->ligada_em?->locale('pt_PT')->translatedFormat('j \d\e F, H:i') }}</small>
                <form method="POST" action="{{ route('ligacoes.testar') }}">@csrf<button type="submit" class="btn pequeno">Testar ligação</button></form>
                <form method="POST" action="{{ route('ligacoes.desligar') }}" data-confirm="O painel deixa de publicar no Facebook e no Instagram. Desligar as contas?">@csrf<button type="submit" class="btn pequeno">Desligar contas</button></form>
            </div>
        @endif
    </section>

    <details class="bloco lig-bloco" @if (! $ligacao->temApp() || $errors->hasAny(['app_id', 'app_segredo', 'configuracao_id'])) open @endif>
        <summary><h2>App da Meta</h2> <small>{{ $ligacao->temApp() ? 'guardada · ID '.$ligacao->app_id : 'falta configurar, só uma vez' }}</small></summary>
        <ol class="lig-passos">
            <li>Em <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener noreferrer">developers.facebook.com/apps ↗</a>, crie uma app do tipo “Empresa” em nome da NEXUS, com o login do Facebook e a API do Instagram.</li>
            <li>Nas definições do login do Facebook, em “URIs de redirecionamento OAuth válidos”, cole este endereço: <code class="lig-volta">{{ $volta }}</code></li>
            <li>Quem fizer a ligação tem de ter uma função na app (administrador) e gerir a página da NEXUS. O Instagram tem de ser uma conta profissional associada a essa página.</li>
            <li>Copie para aqui o ID e o segredo da app (Definições → Básicas).</li>
            <li>Antes de publicar a sério, ponha a app em modo “Ativo”: em modo de desenvolvimento, os posts podem só ser vistos por quem tem função na app.</li>
        </ol>
        <form method="POST" action="{{ route('ligacoes.app') }}" class="lig-app" autocomplete="off">
            @csrf
            <label>ID da app <input name="app_id" inputmode="numeric" required maxlength="40" value="{{ old('app_id', $ligacao->app_id) }}"></label>
            <label>Segredo da app <small>{{ $ligacao->temApp() ? 'já guardado; preencha só para o mudar' : 'fica cifrado e não volta a aparecer' }}</small>
                <input type="password" name="app_segredo" maxlength="64" autocomplete="new-password" @required(! $ligacao->temApp())></label>
            <label>ID da configuração <small>opcional: só se a app usar “Login do Facebook para Empresas”</small>
                <input name="configuracao_id" inputmode="numeric" maxlength="40" value="{{ old('configuracao_id', $ligacao->configuracao_id) }}"></label>
            <div><button type="submit" class="btn btn-contorno">Guardar app</button></div>
        </form>
    </details>
</div>
@endsection
