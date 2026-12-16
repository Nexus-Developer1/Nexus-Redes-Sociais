@extends('layout')

@section('title', 'Utilizadores')

@section('body')
@php
    $admins = $users->where('is_admin', true)->count();
@endphp

<div class="pagina">
    <x-cabecalho titulo="Utilizadores"
                 sub="{{ $users->count() }} {{ $users->count() === 1 ? 'pessoa pode' : 'pessoas podem' }} entrar no painel · {{ $admins }} {{ $admins === 1 ? 'administrador' : 'administradores' }}">
        <button type="button" class="btn btn-principal" data-abrir-dialogo="dlg-utilizador">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            Adicionar pessoa
        </button>
    </x-cabecalho>

    @if (session('ok'))<div class="aviso" role="status">{{ session('ok') }}</div>@endif
    @if (session('erro'))<div class="aviso erro" role="alert">{{ session('erro') }}</div>@endif

    {{-- A palavra-passe só aparece uma vez: a pessoa muda-a depois em "A minha conta" --}}
    @if (session('password'))
        @php([$emailNovo, $passNova] = session('password'))
        <div class="bloco password-nova" role="status">
            <div><strong>Envie estes dados à pessoa</strong> (só aparecem agora):</div>
            <div class="credenciais">
                <span>Endereço: <code>{{ url('/') }}</code></span>
                <span>Email: <code>{{ $emailNovo }}</code></span>
                <span>Palavra-passe: <code>{{ $passNova }}</code></span>
            </div>
            <small>Depois de entrar, a pessoa pode mudá-la em “A minha conta”.</small>
        </div>
    @endif

    <div class="bloco lista-users">
        @foreach ($users as $u)
            <div class="user-linha">
                <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                <div class="user-info">
                    <b>{{ $u->name }}</b> @if ($u->is(auth()->user()))<small>(você)</small>@endif
                    <div class="origem">{{ $u->email }}</div>
                </div>
                <span @class(['estado', 'estado-approved' => $u->is_admin, 'user-papel'])>{{ $u->nomePapel() }}</span>
                <div class="user-acoes">
                    <form method="POST" action="{{ route('users.reset', $u) }}"
                          data-confirm="Criar uma palavra-passe nova para {{ $u->name }}? A atual deixa de funcionar.">
                        @csrf<button type="submit" class="btn pequeno">Nova palavra-passe</button>
                    </form>
                    <details class="mais-opcoes">
                        <summary title="Mais opções" aria-label="Mais opções para {{ $u->name }}">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
                        </summary>
                        <div class="mais-painel">
                            {{-- Papéis (16 dez): Administrador / Aprovador (decide sobre os posts) / Editor (cria e edita, não decide) --}}
                            @foreach (\App\Models\User::PAPEIS as $chavePapel => $nomePapel)
                                @continue($u->nomePapel() === $nomePapel)
                                <form method="POST" action="{{ route('users.papel', $u) }}">
                                    @csrf<input type="hidden" name="papel" value="{{ $chavePapel }}">
                                    <button type="submit" class="mais-item">Passar a {{ mb_strtolower($nomePapel) }}</button>
                                </form>
                            @endforeach
                            @unless ($u->is(auth()->user()))
                                <form method="POST" action="{{ route('users.destroy', $u) }}" class="mais-separado"
                                      data-confirm="Remover a conta de {{ $u->name }}? O histórico dos posts mantém-se.">
                                    @csrf<button type="submit" class="mais-item mais-perigo">Remover a conta</button>
                                </form>
                            @endunless
                        </div>
                    </details>
                </div>
            </div>
        @endforeach
    </div>

    <p class="resumo-ia-nota">Todos podem pedir, criar, editar e aprovar posts. Os administradores também gerem esta página.</p>
</div>

{{-- "Adicionar pessoa": abre por cima da página (volta a abrir sozinho se faltar algum dado) --}}
<dialog class="dialogo" id="dlg-utilizador" aria-labelledby="dlg-utilizador-titulo" @if ($errors->any()) data-abrir-ao-carregar @endif>
    <form method="POST" action="{{ route('users.store') }}" class="dialogo-form">
        @csrf
        <div class="dialogo-topo">
            <h2 id="dlg-utilizador-titulo">Adicionar pessoa</h2>
            <button type="button" class="dialogo-fechar" data-fechar-dialogo aria-label="Fechar">×</button>
        </div>
        <div class="dialogo-corpo">
            <label for="u-nome">Nome</label>
            <input id="u-nome" name="name" required maxlength="100" value="{{ old('name') }}" placeholder="Ex.: Ana Costa" autofocus>
            @error('name')<div class="erro">{{ $message }}</div>@enderror

            <label for="u-email">Email <small>É o que a pessoa usa para entrar.</small></label>
            <input id="u-email" type="email" name="email" required maxlength="150" value="{{ old('email') }}" placeholder="ana@nexus-solutions.pt">
            @error('email')<div class="erro">{{ $message }}</div>@enderror

            <label for="papel">Papel <small>Aprovador: decide sobre os posts · Editor: cria e edita, não aprova · Administrador: tudo e esta página</small></label>
            <select id="papel" name="papel">
                @foreach (\App\Models\User::PAPEIS as $chavePapel => $nomePapel)
                    <option value="{{ $chavePapel }}" @selected(old('papel', 'aprovador') === $chavePapel)>{{ $nomePapel }}</option>
                @endforeach
            </select>
            <p class="dialogo-nota">É criada uma palavra-passe temporária, que aparece nesta página para enviar à pessoa.</p>
        </div>
        <div class="dialogo-acoes">
            <button type="button" class="btn" data-fechar-dialogo>Cancelar</button>
            <button type="submit" class="btn btn-principal">Adicionar</button>
        </div>
    </form>
</dialog>
@endsection
