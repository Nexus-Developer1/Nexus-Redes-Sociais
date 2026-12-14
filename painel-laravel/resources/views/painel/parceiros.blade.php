@extends('layout')

@section('title', 'Parceiros')

@section('body')
{{-- Parceiros que recebem os posts por email. Organizada como os Utilizadores: "Juntar uma lista" e "Adicionar parceiro" abrem
     janelas; separadores Todos | A receber | Deixaram de receber, procura e uma linha por pessoa com as ações no "⋯". --}}
@php
    $sairam = $total - $ativos;
    $filtro = fn (array $mudar) => route('parceiros', array_filter(array_merge(['estado' => $estado === 'todos' ? null : $estado, 'q' => $procura], $mudar)));
    // Volta a abrir a janela certa se faltar algum dado: a da lista (erro ao juntar) ou a de adicionar
    $abrirLista = session('erro') || $errors->has('lista') || $errors->has('ficheiro');
    $abrirNovo = ! $abrirLista && $errors->any();
@endphp

<div class="pagina">
    <x-cabecalho titulo="Parceiros"
                 sub="{{ $ativos }} {{ $ativos === 1 ? 'recebe' : 'recebem' }} por email os posts aprovados, à hora da publicação">
        <button type="button" class="btn btn-contorno" data-abrir-dialogo="dlg-lista">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>
            Juntar uma lista
        </button>
        <button type="button" class="btn btn-principal" data-abrir-dialogo="dlg-parceiro">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            Adicionar parceiro
        </button>
    </x-cabecalho>

    @if (session('ok'))<div class="aviso" role="status">{{ session('ok') }}</div>@endif
    @if (session('erro'))<div class="aviso erro" role="alert">{{ session('erro') }}</div>@endif

    @if ($total === 0)
        <div class="vazio">
            <h2>Ainda não há parceiros na lista</h2>
            <p>Carregue em “Adicionar parceiro” ou cole uma lista do Excel em “Juntar uma lista”. Os posts aprovados passam a seguir também por email.</p>
        </div>
    @else
        <div class="parceiros-barra">
            <nav class="separadores" aria-label="Estado">
                <a href="{{ $filtro(['estado' => null]) }}" @if ($estado === 'todos') aria-current="page" @endif>Todos <span>{{ $total }}</span></a>
                <a href="{{ $filtro(['estado' => 'ativos']) }}" @if ($estado === 'ativos') aria-current="page" @endif>A receber <span>{{ $ativos }}</span></a>
                <a href="{{ $filtro(['estado' => 'fora']) }}" @if ($estado === 'fora') aria-current="page" @endif>Deixaram de receber <span>{{ $sairam }}</span></a>
            </nav>
            <form method="GET" action="{{ route('parceiros') }}" class="parceiros-procura" role="search">
                @if ($estado !== 'todos')<input type="hidden" name="estado" value="{{ $estado }}">@endif
                <input type="search" name="q" value="{{ $procura }}" placeholder="Procurar nome, empresa ou email" aria-label="Procurar parceiros">
                <button type="submit" class="btn">Procurar</button>
                @if ($procura !== '')<a class="btn btn-link" href="{{ $filtro(['q' => null]) }}">Limpar</a>@endif
            </form>
        </div>

        @if ($parceiros->isEmpty())
            <div class="vazio">
                <h2>Ninguém com estes filtros</h2>
                <p>Experimente outra palavra ou o separador “Todos”.</p>
            </div>
        @else
            <ul class="parceiros-lista">
                @foreach ($parceiros as $p)
                    <li @class(['parceiro-fora' => ! $p->ativo])>
                        <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($p->nome, 0, 1)) }}</span>
                        <span class="parceiro-nome">
                            <b>{{ $p->nome }}</b>
                            <small>{{ $p->empresa ?: 'Sem empresa' }}</small>
                        </span>
                        <a class="parceiro-email" href="mailto:{{ $p->email }}">{{ $p->email }}</a>
                        <span class="parceiro-estado">
                            @if ($p->ativo)
                                <span class="estado estado-approved">A receber</span>
                            @else
                                <span class="estado estado-rejected" title="Desde {{ $p->saiu_em?->locale('pt_PT')->translatedFormat('j \d\e F \d\e Y') }}">Deixou de receber</span>
                            @endif
                            <small>{{ $p->ativo ? 'na lista desde' : 'saiu a' }} {{ ($p->ativo ? $p->created_at : $p->saiu_em)?->locale('pt_PT')->translatedFormat('j M Y') }}</small>
                        </span>
                        <details class="mais-opcoes">
                            <summary title="Mais opções" aria-label="Mais opções para {{ $p->nome }}">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
                            </summary>
                            <div class="mais-painel">
                                <form method="POST" action="{{ route('parceiros.estado', $p) }}">
                                    @csrf<button type="submit" class="mais-item">{{ $p->ativo ? 'Parar de enviar (pediu para sair)' : 'Voltar a enviar' }}</button>
                                </form>
                                <form method="POST" action="{{ route('parceiros.destroy', $p) }}" class="mais-separado"
                                      data-confirm="Remover {{ $p->nome }} ({{ $p->email }}) da lista? Se pediu para sair, use antes “Parar de enviar”: assim não volta a entrar numa lista importada.">
                                    @csrf<button type="submit" class="mais-item mais-perigo">Remover da lista</button>
                                </form>
                            </div>
                        </details>
                    </li>
                @endforeach
            </ul>
        @endif
    @endif

    <p class="resumo-ia-nota">
        Cada email leva um link para pedir para sair, que responde para {{ config('mail.from.address') }}. Quando alguém pedir, use
        “Parar de enviar” no “⋯”: a pessoa fica na lista como “Deixou de receber” e não volta a entrar se o email aparecer numa lista importada.
    </p>
</div>

{{-- "Adicionar parceiro" --}}
<dialog class="dialogo" id="dlg-parceiro" aria-labelledby="dlg-parceiro-titulo" @if ($abrirNovo) data-abrir-ao-carregar @endif>
    <form method="POST" action="{{ route('parceiros.store') }}" class="dialogo-form">
        @csrf
        <div class="dialogo-topo">
            <h2 id="dlg-parceiro-titulo">Adicionar parceiro</h2>
            <button type="button" class="dialogo-fechar" data-fechar-dialogo aria-label="Fechar">×</button>
        </div>
        <div class="dialogo-corpo">
            <label for="p-nome">Nome</label>
            <input id="p-nome" name="nome" required maxlength="150" value="{{ old('nome') }}" placeholder="Ex.: Ana Costa" autofocus>
            @error('nome')<div class="erro">{{ $message }}</div>@enderror

            <label for="p-empresa">Empresa <small>(opcional)</small></label>
            <input id="p-empresa" name="empresa" maxlength="150" value="{{ old('empresa') }}" placeholder="Ex.: InfoPorto, Lda.">

            <label for="p-email">Email</label>
            <input id="p-email" type="email" name="email" required maxlength="190" value="{{ old('email') }}" placeholder="ana@empresa.pt">
            @error('email')<div class="erro">{{ $message }}</div>@enderror
        </div>
        <div class="dialogo-acoes">
            <button type="button" class="btn" data-fechar-dialogo>Cancelar</button>
            <button type="submit" class="btn btn-principal">Adicionar</button>
        </div>
    </form>
</dialog>

{{-- "Juntar uma lista": colar do Excel ou um ficheiro CSV --}}
<dialog class="dialogo" id="dlg-lista" aria-labelledby="dlg-lista-titulo" @if ($abrirLista) data-abrir-ao-carregar @endif>
    <form method="POST" action="{{ route('parceiros.importar') }}" class="dialogo-form" enctype="multipart/form-data">
        @csrf
        <div class="dialogo-topo">
            <h2 id="dlg-lista-titulo">Juntar uma lista</h2>
            <button type="button" class="dialogo-fechar" data-fechar-dialogo aria-label="Fechar">×</button>
        </div>
        <div class="dialogo-corpo">
            <label for="p-lista">Cole aqui do Excel <small>Uma pessoa por linha: nome, empresa e email (por esta ordem) ou só o email.</small></label>
            <textarea id="p-lista" name="lista" rows="6" placeholder="Ana Costa&#9;InfoPorto&#9;ana@infoporto.pt">{{ old('lista') }}</textarea>
            @error('lista')<div class="erro">{{ $message }}</div>@enderror

            <label for="p-ficheiro">ou escolha um ficheiro CSV</label>
            <input id="p-ficheiro" type="file" name="ficheiro" accept=".csv,.txt,text/csv">
            @error('ficheiro')<div class="erro">{{ $message }}</div>@enderror
            <p class="dialogo-nota">Os emails que já estão na lista ficam como estão: quem pediu para sair não volta a receber.</p>
        </div>
        <div class="dialogo-acoes">
            <button type="button" class="btn" data-fechar-dialogo>Cancelar</button>
            <button type="submit" class="btn btn-principal">Juntar à lista</button>
        </div>
    </form>
</dialog>
@endsection
