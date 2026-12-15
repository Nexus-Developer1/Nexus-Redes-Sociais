@extends('layout')

@section('title', 'A minha conta')

@section('body')

<div class="pagina-estreita">
    <h1>A minha conta</h1>

    @if (session('ok'))<div class="aviso" role="status">{{ session('ok') }}</div>@endif
    @if ($errors->any())
        <div class="aviso erro" role="alert">@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</div>
    @endif

    @if (config('portal.ligado'))
        {{-- Com o portal ligado, o nome, o email e a palavra-passe são os do portal --}}
        <div class="bloco">
            <h2>{{ auth()->user()->name }}</h2>
            <p class="origem">{{ auth()->user()->email }}</p>
            <p>Entra pelo portal da NEXUS: o nome, o email e a palavra-passe mudam-se lá (na entrada do portal, “Esqueci-me da palavra-passe”).
                Os acessos às aplicações são dados pelos administradores em Gestão.</p>
            <a class="btn" href="{{ config('portal.url') }}">Ir ao portal</a>
        </div>
    @else
    <form method="POST" action="{{ route('conta.update') }}" class="bloco formulario">
        @csrf
        <h2>Dados</h2>
        <label>Nome <input name="name" required maxlength="100" value="{{ old('name', auth()->user()->name) }}"></label>
        <label>Email <small>(é o que usa para entrar)</small>
            <input type="email" name="email" required maxlength="150" value="{{ old('email', auth()->user()->email) }}">
        </label>
        <button type="submit" class="btn btn-principal">Guardar</button>
    </form>

    <form method="POST" action="{{ route('conta.password') }}" class="bloco formulario">
        @csrf
        <h2>Mudar a palavra-passe</h2>
        <label>Palavra-passe atual <input type="password" name="current_password" required autocomplete="current-password"></label>
        <label>Palavra-passe nova <small>(pelo menos 10 caracteres)</small>
            <input type="password" name="password" required minlength="10" autocomplete="new-password">
        </label>
        <label>Repita a palavra-passe nova <input type="password" name="password_confirmation" required minlength="10" autocomplete="new-password"></label>
        <button type="submit" class="btn btn-principal">Mudar palavra-passe</button>
    </form>
    @endif

    @if (auth()->user()->is_admin && ! config('portal.ligado'))
        <p class="origem">É administrador: pode gerir as contas dos colegas em <a href="{{ route('users.index') }}">Utilizadores</a>.</p>
    @endif
</div>
@endsection
