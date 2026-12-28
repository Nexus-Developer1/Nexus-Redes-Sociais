@extends('layout')

@section('title', 'Biblioteca')

@php
    // Ícones (SVG fixos) e textos de cada tipo de imagem
    $iconeTipo = [
        'foto' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg>',
        'produto' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/></svg>',
        'logo' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12.5V4h8.5l9 9-8.5 8.5z"/><circle cx="7.5" cy="8" r="1.5"/></svg>',
        'video' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="12" height="12" rx="2"/><path d="M15 10.5l6-3.5v10l-6-3.5z"/></svg>',
    ];
    $tiposInfo = [
        'foto' => ['Foto', 'Equipa, instalações, escritório, eventos', 'A IA usa-as como fundo dos posts, antes de ir ao banco de fotos grátis.',
            'Ex.: Equipa técnica a montar um servidor no datacenter'],
        'produto' => ['Produto', 'Foto oficial, de preferência PNG sem fundo', 'Para o “Produto em destaque”: produto grande e logótipo do parceiro.',
            'Ex.: Workstation NEXUS Pro G3, torre preta'],
        'logo' => ['Logótipo', 'Parceiros: NVIDIA, Supermicro, Riello…', 'Aparece nos posts de produtos dessa marca (“Powered by”).',
            'Ex.: Logótipo NVIDIA, verde sobre branco'],
        'video' => ['Vídeo', 'Pequenos vídeos da equipa, obras e eventos', 'Ficam guardados e prontos a usar em montagens. A IA ainda não os usa nos posts.',
            'Ex.: Montagem do bastidor no datacenter, março de 2026'],
    ];
    $maxMb = intdiv(\App\Services\VideosBiblioteca::MAX_BYTES, 1024 * 1024);
    $maxMin = intdiv(\App\Services\VideosBiblioteca::MAX_SEGUNDOS, 60);
    // cada bocado do envio: nunca maior do que o PHP aceita
    $bocado = (int) min(\App\Services\VideosBiblioteca::BOCADO, \Illuminate\Http\UploadedFile::getMaxFilesize());
    $tipoEscolhido = old('tipo', $tipo ?: 'foto');
@endphp

@section('body')

<div class="pagina pagina-biblioteca">
    <x-cabecalho titulo="Biblioteca" sub="Fotos, produtos e logótipos oficiais que a IA e o editor usam nos posts, e os vídeos da equipa." />
    <div class="bib-barra">
        <nav class="filtros-bib" aria-label="O que mostrar">
            <a href="{{ route('biblioteca') }}" @class(['ativo' => ! $tipo])>Tudo <b>{{ $contagem->sum() }}</b></a>
            @foreach (\App\Models\ImagemBiblioteca::SECCOES as $t => $nome)
                <a href="{{ route('biblioteca', ['tipo' => $t]) }}" @class(['ativo' => $tipo === $t])>{{ $nome }} <b>{{ $contagem[$t] ?? 0 }}</b></a>
            @endforeach
            <a href="{{ route('musicas') }}">Músicas dos Reels</a>
        </nav>
    </div>

    <div class="biblioteca">
        <div class="biblioteca-lado">
            @if (session('ok'))<div class="aviso" role="status">{{ session('ok') }}</div>@endif
            @if ($errors->any())
                <div class="aviso erro" role="alert">@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</div>
            @endif

            <form method="POST" action="{{ route('biblioteca.store') }}" enctype="multipart/form-data" class="bloco bib-adicionar" id="bib-adicionar">
                @csrf
                <h2>Adicionar imagens ou vídeos</h2>

                <fieldset class="bib-tipos">
                    <legend>1. O que vai adicionar?</legend>
                    @foreach ($tiposInfo as $t => [$nome, $sub])
                        <label class="bib-tipo">
                            <input type="radio" name="tipo" value="{{ $t }}" @checked($tipoEscolhido === $t) data-exemplo="{{ $tiposInfo[$t][3] }}">
                            <span class="bib-tipo-icone">{!! $iconeTipo[$t] !!}</span>
                            <span class="bib-tipo-texto"><b>{{ $nome }}</b><small>{{ $sub }}</small></span>
                        </label>
                    @endforeach
                </fieldset>

                <div class="bib-passo">
                    <span class="bib-rotulo">2. Escolha os ficheiros <small id="bib-limites">até 20 imagens, máx. 20 MB cada</small></span>
                    <label class="bib-largar" id="bib-largar">
                        <input type="file" name="ficheiros[]" accept="image/png,image/jpeg,image/webp" multiple required id="bib-ficheiros">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg>
                        <b id="bib-largar-titulo">Arraste as imagens para aqui</b>
                        <span id="bib-largar-tipos">ou clique para escolher · PNG, JPG ou WEBP</span>
                    </label>
                    <div class="bib-escolhidas" id="bib-escolhidas" hidden></div>
                </div>

                <label class="bib-passo">
                    <span class="bib-rotulo">3. Descreva <small id="bib-descreva">a IA lê isto para escolher a imagem certa: seja concreto</small></span>
                    <input name="descricao" required maxlength="300" value="{{ old('descricao') }}" id="bib-descricao"
                           placeholder="{{ $tiposInfo[$tipoEscolhido][3] ?? '' }}">
                </label>

                <div class="bib-progresso" id="bib-progresso" hidden>
                    <span id="bib-progresso-texto" role="status"></span>
                    <progress max="100" value="0" aria-label="Envio do vídeo"></progress>
                </div>
                <div class="aviso erro" id="bib-erro" role="alert" hidden></div>
                <button type="submit" class="btn btn-principal bib-guardar">Guardar na biblioteca</button>
            </form>
        </div>

        <div class="biblioteca-conteudo">
            @if ($imagens->isEmpty())
                <div class="bib-vazia">
                    <h2>{{ $tipo ? 'Ainda não há '.mb_strtolower(\App\Models\ImagemBiblioteca::SECCOES[$tipo]).'.' : 'A biblioteca ainda está vazia.' }}</h2>
                    @if ($tipo === 'video')
                        <p>Junte aqui os vídeos curtos da equipa, das obras e dos eventos. Podem vir diretamente do telemóvel.</p>
                    @else
                        <p>Com imagens vossas, os posts ficam mais autênticos: a IA usa-as primeiro, e o editor tem o botão “Da biblioteca…”.</p>
                    @endif
                    <div class="bib-vazia-tipos">
                        @foreach ($tiposInfo as $t => [$nome, $sub, $uso])
                            @continue($tipo && $tipo !== $t)
                            <div class="bib-vazia-tipo">
                                <span class="bib-tipo-icone">{!! $iconeTipo[$t] !!}</span>
                                <b>{{ $nome }}</b>
                                <small>{{ $sub }}</small>
                                <p>{{ $uso }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="biblioteca-grelha">
                    @foreach ($imagens as $img)
                        <div class="bib-item">
                            @if ($img->eVideo() && $img->estado === \App\Models\ImagemBiblioteca::PRONTO)
                                <button type="button" class="bib-imagem tipo-video" data-video="{{ $img->url() }}" data-titulo="{{ $img->descricao }}" aria-label="Ver o vídeo: {{ $img->descricao }}">
                                    <img src="{{ $img->miniaturaUrl() }}" alt="" loading="lazy" decoding="async">
                                    <span class="bib-etiqueta">{!! $iconeTipo['video'] !!} Vídeo</span>
                                    <span class="bib-play" aria-hidden="true"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg></span>
                                    <span class="bib-duracao">{{ $img->duracaoTexto() }}</span>
                                </button>
                            @elseif ($img->eVideo())
                                <div @class(['bib-imagem', 'tipo-video', 'bib-espera', 'bib-falhou' => $img->estado === \App\Models\ImagemBiblioteca::FALHOU])>
                                    @if ($img->estado === \App\Models\ImagemBiblioteca::FALHOU)
                                        <b>Não foi possível preparar</b>
                                        <small>{{ $img->erro }}</small>
                                    @else
                                        <span class="bib-roda" aria-hidden="true"></span>
                                        <b>A preparar o vídeo…</b>
                                        <small>Pode demorar uns minutos. Pode sair da página.</small>
                                    @endif
                                </div>
                            @else
                                <a href="{{ $img->url() }}" class="bib-imagem tipo-{{ $img->tipo }}" title="Ver em grande">
                                    <img src="{{ $img->miniaturaUrl() }}" alt="{{ $img->descricao }}" loading="lazy" decoding="async">
                                    <span class="bib-etiqueta">{!! $iconeTipo[$img->tipo] ?? '' !!} {{ $tiposInfo[$img->tipo][0] ?? $img->tipo }}</span>
                                </a>
                            @endif
                            <div class="bib-corpo">
                                <p class="bib-descricao">{{ $img->descricao }}</p>
                                <details class="bib-editar">
                                    <summary>Editar</summary>
                                    <form method="POST" action="{{ route('biblioteca.update', $img) }}" class="bib-form">
                                        @csrf
                                        @unless ($img->eVideo())
                                            <select name="tipo" aria-label="Tipo">
                                                @foreach (\App\Models\ImagemBiblioteca::TIPOS as $t => $nome)
                                                    <option value="{{ $t }}" @selected($img->tipo === $t)>{{ $nome }}</option>
                                                @endforeach
                                            </select>
                                        @endunless
                                        <textarea name="descricao" rows="3" maxlength="300" required aria-label="Descrição">{{ $img->descricao }}</textarea>
                                        <div class="bib-acoes">
                                            <button type="submit" class="btn pequeno btn-principal">Guardar</button>
                                            <button type="submit" form="remover-{{ $img->id }}" class="btn pequeno btn-perigo">Remover</button>
                                        </div>
                                    </form>
                                </details>
                            </div>
                            <form method="POST" action="{{ route('biblioteca.destroy', $img) }}" id="remover-{{ $img->id }}"
                                  data-confirm="{{ $img->eVideo() ? 'Remover este vídeo da biblioteca? Não se pode recuperar.' : 'Remover esta imagem da biblioteca? Os posts que já a usam ficam iguais.' }}">@csrf</form>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>

<dialog class="bib-video" id="bib-video" aria-label="Vídeo da biblioteca">
    <div class="bib-video-topo"><b></b><button type="button" aria-label="Fechar">×</button></div>
    <video controls playsinline preload="metadata"></video>
</dialog>

<script>
window.BIB = {{ Js::from([
    'csrf' => csrf_token(), 'enviar' => route('biblioteca.videos.store'), 'estado' => route('biblioteca.videos.estado'),
    'pagina' => route('biblioteca', ['tipo' => 'video']), 'bocado' => $bocado, 'maxBytes' => \App\Services\VideosBiblioteca::MAX_BYTES,
    'maxMb' => $maxMb, 'maxMin' => $maxMin, 'aPreparar' => $aPreparar,
]) }};
</script>
<script src="{{ asset('js/enviar-video.js') }}?v={{ @filemtime(public_path('js/enviar-video.js')) }}"></script>
<script src="{{ asset('js/biblioteca.js') }}?v={{ @filemtime(public_path('js/biblioteca.js')) }}"></script>
@endsection
