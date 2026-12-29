@extends('layout')

@section('title', 'Músicas dos Reels')

@section('body')

{{-- Músicas dos Reels (17 dez): a equipa carrega músicas livres de direitos e o editor escolhe uma por Reel. --}}
<div class="pagina pagina-biblioteca">
    <x-cabecalho titulo="Músicas dos Reels" sub="Músicas livres de direitos para o fundo dos Reels. Escolhe-se uma em cada post, no passo “Publicação” do editor." />
    <div class="bib-barra">
        <nav class="filtros-bib" aria-label="Biblioteca">
            <a href="{{ route('biblioteca') }}">Imagens e vídeos</a>
            <a href="{{ route('musicas') }}" class="ativo" aria-current="page">Músicas <b>{{ $musicas->count() }}</b></a>
        </nav>
    </div>

    <div class="biblioteca">
        <div class="biblioteca-lado">
            @if (session('ok'))<div class="aviso" role="status">{{ session('ok') }}</div>@endif
            @if ($errors->any())
                <div class="aviso erro" role="alert">@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</div>
            @endif

            <form method="POST" action="{{ route('musicas.store') }}" enctype="multipart/form-data" class="bloco bib-adicionar" data-musica-form data-url="{{ route('musicas.bocados') }}" data-csrf="{{ csrf_token() }}"
                 data-bocado="{{ (int) min(\App\Services\VideosBiblioteca::BOCADO, \Illuminate\Http\UploadedFile::getMaxFilesize()) }}" data-max="{{ \App\Models\Musica::MAX_BYTES }}">
                @csrf
                <h2>Adicionar música</h2>
                <label class="bib-passo">
                    <span class="bib-rotulo">1. Ficheiro <small>MP3, M4A, AAC, WAV ou OGG, máx. {{ \App\Models\Musica::MAX_BYTES / 1024 / 1024 }} MB</small></span>
                    <input type="file" name="ficheiro" accept="audio/*" required>
                </label>
                <label class="bib-passo">
                    <span class="bib-rotulo">2. Nome <small>para a reconhecer no editor</small></span>
                    <input name="nome" required maxlength="120" value="{{ old('nome') }}" placeholder="Ex.: Tecnologia, ritmo calmo">
                </label>
                <label class="bib-passo">
                    <span class="bib-rotulo">3. De onde veio <small>e a licença</small></span>
                    <input name="origem" maxlength="200" value="{{ old('origem') }}" placeholder="Ex.: Pixabay Music, uso livre sem atribuição">
                </label>
                <button type="submit" class="btn btn-principal bib-guardar">Guardar música</button>
                <small role="status"></small>
                <p class="nota-musicas">Use só músicas livres de direitos para uso comercial (ex.: Pixabay Music ou a biblioteca de áudio do
                    YouTube). As músicas do próprio Instagram não se podem pôr nos Reels publicados pela API.</p>
            </form>
        </div>

        <div class="biblioteca-conteudo">
            @if ($musicas->isEmpty())
                <div class="bib-vazia">
                    <h2>Ainda não há músicas.</h2>
                    <p>Sem música, os Reels saem em silêncio. Adicione uma ou mais e escolha-as no editor.</p>
                </div>
            @else
                <ul class="lista-musicas">
                    @foreach ($musicas as $m)
                        <li class="bloco">
                            <div class="musica-texto">
                                <b>{{ $m->nome }}</b>
                                <small>{{ $m->origem ?: 'Origem não indicada' }} · {{ $m->user?->name ?? '—' }}, {{ $m->created_at->locale('pt_PT')->translatedFormat('j M Y') }}</small>
                            </div>
                            <audio controls preload="none" src="{{ $m->url() }}"></audio>
                            <form method="POST" action="{{ route('musicas.destroy', $m) }}"
                                  data-confirm="Remover a música “{{ $m->nome }}”? Os Reels já feitos ficam iguais.">
                                @csrf
                                <button type="submit" class="btn pequeno btn-contorno">Remover</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</div>
<script src="{{ asset('js/enviar-video.js') }}?v={{ filemtime(public_path('js/enviar-video.js')) }}" defer></script>
<script src="{{ asset('js/musica.js') }}?v={{ filemtime(public_path('js/musica.js')) }}" defer></script>
@endsection
