{{--
    Editor de um post em vídeo (28 dez): a montagem com os vídeos e fotos da biblioteca. À esquerda as cenas, a abertura,
    o fecho e a música, a legenda e a publicação; à direita vê-se logo como vai ficar (montagem.js) e, quando o servidor
    acaba (post:montagens), o vídeo final.
--}}
@extends('layout')

@section('title', 'Editar vídeo: '.$post->title)
@section('body_class', $post->isEditable() ? 'ecra-editor' : '')

@section('body')
@php
    $aFazer = $post->montagem_estado === \App\Models\Post::MONTAGEM_A_FAZER;
    $falhou = $post->montagem_estado === \App\Models\Post::MONTAGEM_FALHOU;
    $video = $post->video_reel ? asset($post->video_reel) : null;
@endphp
<div class="pagina-editor">
    <div class="editor-barra">
        <h1 title="{{ $post->title }}">{{ $post->title }}</h1>
        <span class="estado estado-{{ $post->status }}">{{ $post->statusLabel() }}</span>
        <div class="barra-acoes">
            @if ($post->isEditable())
                <button type="submit" form="form-post" class="btn btn-principal" id="btn-guardar">Guardar e fazer o vídeo</button>
                @if ($post->status !== \App\Models\Post::PENDING)
                    <form method="POST" action="{{ route('posts.submit', $post) }}">
                        @csrf
                        <button type="submit" class="btn btn-contorno" id="btn-enviar" @disabled(! $video || ! $post->videoPronto())
                                title="{{ $video && $post->videoPronto() ? 'Põe o post na fila para aprovar' : 'Primeiro o vídeo tem de estar pronto' }}">Enviar para aprovação</button>
                    </form>
                @endif
            @endif
            <details class="mais-opcoes">
                <summary title="Mais opções" aria-label="Mais opções">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
                </summary>
                <div class="mais-painel">
                    @if ($video)
                        <a class="mais-item" href="{{ $video }}" download="{{ \Illuminate\Support\Str::slug($post->title) ?: 'video' }}.mp4">Descarregar o vídeo</a>
                    @endif
                    @include('painel.eliminar')
                </div>
            </details>
        </div>
    </div>

    @if (! $post->isEditable())
        <div class="editor-bloqueado">
            @if (session('erro'))<div class="aviso erro" role="alert">{{ session('erro') }}</div>@endif
            <div class="aviso">Este post já foi {{ $post->status === \App\Models\Post::PUBLISHED ? 'publicado' : 'aprovado' }}.
                Para o alterar, use “Desfazer” no painel primeiro.</div>
            @if ($video)<video class="mt-final" src="{{ $video }}" poster="{{ asset($post->image_path) }}" controls playsinline preload="metadata"></video>@endif
        </div>
    @else
    <div class="editor">
        <form id="form-post" data-avisar-saida method="POST" action="{{ route('posts.montagem', $post) }}" class="editor-campos" autocomplete="off">
            @csrf
            <input type="hidden" name="montagem" id="montagem-json" value="{{ json_encode($montagem) }}">

            @if (session('ok'))<div class="aviso" role="status">{{ session('ok') }}</div>@endif
            @if (session('erro'))<div class="aviso erro" role="alert">{{ session('erro') }}</div>@endif
            @if ($errors->any())
                <div class="aviso erro" role="alert">@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</div>
            @endif
            @if ($falhou)
                <div class="aviso erro" role="alert">O vídeo não foi feito: {{ $post->montagem_erro }} Para tentar outra vez, carregue em “Guardar e fazer o vídeo”.</div>
            @endif
            @if ($post->status === \App\Models\Post::REVISING && $post->change_request)
                <div class="pedido-alteracao"><strong>Alteração pedida:</strong> {{ $post->change_request }}</div>
            @endif
            @if ($post->status === \App\Models\Post::PENDING)
                <div class="aviso">Este post está na fila para aprovar. Se mudar o vídeo, só pode ser aprovado quando o novo estiver pronto.</div>
            @endif

            <section class="bloco">
                <h2><span class="passo">1</span> Vídeos e fotos <span class="mt-total" id="mt-total" aria-live="polite"></span></h2>
                <p class="origem" id="mt-comprido" hidden>Com mais de {{ \App\Services\MontagemVideo::SEGUNDOS_REELS }} segundos, o Instagram pode não mostrar o vídeo no separador Reels (aparece no feed e no perfil).
                    O servidor também demora mais: um vídeo de 3 minutos leva cerca de 20 a 30 minutos a fazer.</p>
                <p class="origem" id="mt-vazio">Escolha os vídeos e as fotos, da biblioteca ou do computador, pela ordem em que devem aparecer.</p>
                <ol class="mt-cenas" id="mt-cenas"></ol>
                <button type="button" class="btn btn-contorno" id="mt-adicionar">+ Adicionar vídeos ou fotos</button>
                @if ($ia)
                    {{-- Fase 2 (28 dez): a IA propõe ordem, cortes, frases e abertura; preenche o editor e pode desfazer-se --}}
                    <div class="mt-ia" id="mt-ia" hidden>
                        <b>✨ A IA monta por si</b>
                        <small>Propõe a ordem, a parte de cada vídeo, as frases e o título. Pode mudar tudo ou desfazer.</small>
                        <div class="mt-ia-linha">
                            <input type="text" id="mt-ia-pedido" maxlength="500" aria-label="O que quer do vídeo" placeholder="Ex.: recap de 2026, alegre, a acabar na equipa">
                            <select id="mt-ia-segundos" aria-label="Duração do vídeo">
                                @foreach (\App\Services\Ia\MontagemIa::DURACOES as $seg)<option value="{{ $seg }}" @selected($seg === 30)>{{ $seg }} s</option>@endforeach
                            </select>
                            <button type="button" class="btn btn-contorno" id="mt-ia-montar">Montar</button>
                        </div>
                        <div class="mt-ia-fim"><span id="mt-ia-estado" role="status"></span>
                            <button type="button" class="chip desfazer" id="mt-ia-desfazer" hidden>↶ Desfazer</button></div>
                        <small>A IA (Groq) recebe alguns quadros destes vídeos e fotos. A música é escolhida por si.</small>
                    </div>
                @endif
            </section>

            <section class="bloco">
                <h2><span class="passo">2</span> Estilo, abertura e música</h2>
                {{-- Os estilos estão em App\Support\LinhaMontagem e no motor (modelos/montagem-motor.js); a miniatura mexe-se ao passar o rato --}}
                <div class="reel-estilos mt-estilos" role="radiogroup" aria-label="Estilo do vídeo">
                    @foreach (\App\Support\LinhaMontagem::ESTILOS as $chave => $e)
                        <label class="reel-estilo"><input type="radio" name="mt-estilo" value="{{ $chave }}" @checked($montagem['estilo'] === $chave)>
                            <i class="mt-amostra" style="background-image:url('{{ asset("img/estilos/{$chave}.jpg") }}?v={{ filemtime(public_path("img/estilos/{$chave}.jpg")) }}')"></i>
                            <span><b>{{ $e['nome'] }}</b><small>{{ $e['descricao'] }}</small></span></label>
                    @endforeach
                </div>
                <div class="mt-baralhar"><button type="button" class="chip" id="mt-baralhar">🎲 Baralhar efeitos</button>
                    <small>O mesmo estilo com outra ordem de composições e movimentos.</small></div>
                <label>Título da abertura <small>aparece sozinho no início; vazio = começa logo no primeiro vídeo</small>
                    <input id="mt-abertura" maxlength="{{ \App\Services\MontagemVideo::MAX_TEXTO }}" placeholder="Ex.: O nosso 2026" value="{{ $montagem['abertura'] }}">
                </label>
                <label class="check"><input type="checkbox" id="mt-fecho" @checked($montagem['fecho'])> Acabar com o logótipo e o site da NEXUS</label>
                <label>Música
                    <select id="mt-musica">
                        <option value="">Sem música</option>
                        @foreach ($musicas as $m)
                            <option value="{{ $m->id }}" data-url="{{ $m->url() }}" data-ritmo="{{ json_encode($m->batida()) }}" @selected($montagem['musica'] === $m->id)>{{ $m->nome }}</option>
                        @endforeach
                    </select>
                </label>
                <x-carregar-musica para="#mt-musica" />
                <label class="check"><input type="checkbox" id="mt-ritmo" @checked($montagem['ritmo'])> Cortar ao ritmo da música <small>(e começar na parte mais forte)</small></label>
                <label class="check"><input type="checkbox" id="mt-som" @checked($montagem['som'])> Manter o som dos vídeos <small>(a música fica mais baixa)</small></label>
            </section>

            <section class="bloco">
                <div class="legenda-cabeca">
                    <h2 id="h-legenda"><span class="passo">3</span> Legenda</h2>
                    <small id="conta-legenda" class="conta"></small>
                </div>
                @if ($ia)
                    <div class="ia-legenda" role="group" aria-label="IA na legenda">
                        <button type="button" class="chip" data-acao="escrever">✨ Escrever com IA</button>
                        <button type="button" class="chip" data-acao="corrigir">Corrigir o português</button>
                        <button type="button" class="chip desfazer" id="ia-desfazer" hidden>↶ Desfazer</button>
                        <span class="ia-estado" id="ia-estado" aria-live="polite"></span>
                    </div>
                @endif
                <textarea name="caption" id="legenda" rows="8" maxlength="2200" aria-labelledby="h-legenda"
                          placeholder="Texto que acompanha o vídeo, com as hashtags no fim.">{{ old('caption', $post->caption) }}</textarea>
            </section>

            <section class="bloco">
                <h2><span class="passo">4</span> Publicação</h2>
                <div class="dupla">
                    <label>Dia e hora
                        <input type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at', $post->scheduled_at?->format('Y-m-d\TH:i')) }}">
                    </label>
                    <label>Nome do post <small>só aparece no painel</small>
                        <input name="title" required maxlength="150" value="{{ old('title', $post->title) }}">
                    </label>
                </div>
                <div class="redes">
                    <span class="rotulo">Redes</span>
                    @foreach (\App\Models\Post::REDES_VIDEO as $net)
                        <label class="check"><input type="checkbox" name="networks[]" value="{{ $net }}" @checked(in_array($net, old('networks', $post->networks ?? []), true))>
                            {{ $net === 'Reels' ? 'Instagram' : $net }}@if ($net === 'Reels') <small>(Reels e feed)</small>@elseif ($net === 'LinkedIn') <small>(publica-se à mão)</small>@endif</label>
                    @endforeach
                </div>
            </section>
        </form>

        <aside class="editor-lado mt-lado">
            <div class="vista-previa" role="group" aria-label="O que se vê aqui" @if (! $video && ! $aFazer) hidden @endif>
                <button type="button" data-mt-vista="ensaio" class="ativo">Ensaio</button>
                <button type="button" data-mt-vista="final">Vídeo final</button>
            </div>
            <div class="mt-vista" data-vista="ensaio">
                <div class="mt-palco" id="mt-palco">
                    {{-- Desenhado pelo motor do vídeo final (modelos/montagem-motor.js), em 1080×1920, encolhido para caber aqui --}}
                    <div class="mt-tela"></div>
                    <p class="mt-palco-vazio">Aqui vê a montagem à medida que a faz.</p>
                </div>
                <button type="button" class="btn" id="mt-tocar" disabled>▶ Ver tudo seguido</button>
                <small class="mt-nota">Igual ao vídeo final, que é feito pelo servidor.</small>
            </div>
            <div class="mt-vista" data-vista="final" hidden>
                @if ($aFazer)
                    <div class="mt-espera" role="status"><span class="bib-roda" aria-hidden="true"></span><b>A fazer o vídeo…</b>
                        <small>Costuma demorar uns minutos (mais nos vídeos compridos). Esta página atualiza-se sozinha e pode sair daqui à vontade.</small></div>
                @endif
                @if ($video)
                    @if ($aFazer || $falhou)<small class="mt-nota">Este é o vídeo anterior.</small>@endif
                    <video class="mt-final" src="{{ $video }}" poster="{{ asset($post->image_path) }}" controls playsinline preload="metadata"></video>
                @endif
            </div>
        </aside>
    </div>
    @endif
</div>

@if ($post->isEditable())
<link rel="stylesheet" href="{{ asset('modelos/montagem.css') }}?v={{ filemtime(public_path('modelos/montagem.css')) }}">
<dialog id="mt-dialogo" class="mt-dialogo" aria-labelledby="mt-dialogo-titulo">
    <div class="dlg-cabeca">
        <h2 id="mt-dialogo-titulo">Vídeos e fotos</h2>
        <button type="button" class="btn pequeno" data-mt-fechar>Fechar</button>
    </div>
    <div class="mt-dialogo-barra">
        <div class="filtros-bib" role="group" aria-label="Mostrar">
            <button type="button" class="chip ativo" data-mt-tipo="video">Vídeos</button>
            <button type="button" class="chip" data-mt-tipo="foto">Fotos</button>
        </div>
        {{-- Abre logo o explorador de ficheiros (28 dez, a pedido); os ficheiros ficam também na biblioteca --}}
        <button type="button" class="btn btn-contorno pequeno" id="mt-carregar">Carregar do computador</button>
        <input type="file" id="mt-ficheiros" multiple hidden accept="image/png,image/jpeg,image/webp,video/mp4,video/quicktime,video/webm,video/3gpp,.mp4,.mov,.m4v,.webm,.3gp">
    </div>
    <div class="mt-envio" id="mt-envio" hidden><progress max="100" value="0"></progress><span role="status"></span></div>
    <p class="mt-envio-erro" id="mt-envio-erro" role="alert" hidden></p>
    <div class="mt-escolher" id="mt-escolher"></div>
    <div class="mt-dialogo-fim">
        <span id="mt-quantos" aria-live="polite"></span>
        <button type="button" class="btn btn-principal" id="mt-juntar" disabled>Adicionar</button>
    </div>
</dialog>
{{-- Autocolantes animados (29 dez): um por cena, escolhido pela pessoa; lista em App\Support\Autocolantes --}}
<dialog id="mt-autocolantes" class="mt-dialogo" aria-labelledby="mt-autocolantes-titulo">
    <div class="dlg-cabeca">
        <h2 id="mt-autocolantes-titulo">Autocolantes animados</h2>
        <button type="button" class="btn pequeno" data-mt-fechar>Fechar</button>
    </div>
    <div class="mt-autocolantes">
        <button type="button" data-autocolante=""><i class="mt-sem" aria-hidden="true">×</i><span>Nenhum</span></button>
        @foreach (\App\Support\Autocolantes::LISTA as $chave => $a)
            <button type="button" data-autocolante="{{ $chave }}"><i class="mt-autocolante" style="--n:{{ $loop->index }}" aria-hidden="true"></i><span>{{ $a['nome'] }}</span></button>
        @endforeach
    </div>
</dialog>
<script>
window.EDITOR = { design: null, legendaIa: {{ Js::from($ia ? route('posts.captionAi', $post) : null) }}, csrf: {{ Js::from(csrf_token()) }} };
window.MONTAGEM = {{ Js::from([
    'dados' => $montagem,
    'itens' => $itens,
    'biblioteca' => route('montagens.biblioteca'),
    'enviarFoto' => route('biblioteca.store'),
    'enviarVideo' => route('biblioteca.videos.store'),
    'bocado' => (int) min(\App\Services\VideosBiblioteca::BOCADO, \Illuminate\Http\UploadedFile::getMaxFilesize()),
    'maxBytesVideo' => \App\Services\VideosBiblioteca::MAX_BYTES,
    'ia' => $ia ? route('posts.montagem.ia', $post) : null,
    'estado' => $aFazer ? route('posts.montagem.estado', $post) : null,
    'final' => $aFazer || ($video && ! $falhou),
    'enquadramentos' => \App\Services\MontagemVideo::ENQUADRAMENTOS,
    'maxCenas' => \App\Services\MontagemVideo::MAX_CENAS,
    'maxSegundos' => \App\Services\MontagemVideo::MAX_SEGUNDOS,
    'segundosReels' => \App\Services\MontagemVideo::SEGUNDOS_REELS,
    'maxFoto' => \App\Services\MontagemVideo::MAX_FOTO,
    'maxTexto' => \App\Services\MontagemVideo::MAX_TEXTO,
    'estilos' => \App\Support\LinhaMontagem::ESTILOS,
    'logo' => asset('modelos/logo-nexus.png'),
    'autocolantes' => \App\Support\Autocolantes::paraMotor(asset('modelos').'/'),
    'cantos' => \App\Support\Autocolantes::CANTOS,
    'folga' => \App\Services\MontagemVideo::FOLGA,
    'ler' => \App\Support\LinhaMontagem::LER,
    'variacoes' => \App\Services\MontagemVideo::VARIACOES,
    'minCena' => \App\Services\MontagemVideo::MIN_CENA,
    'abertura' => \App\Services\MontagemVideo::SEGUNDOS_ABERTURA,
    'fecho' => \App\Services\MontagemVideo::SEGUNDOS_FECHO,
]) }};
</script>
<script src="{{ asset('js/enviar-video.js') }}?v={{ filemtime(public_path('js/enviar-video.js')) }}"></script>
<script src="{{ asset('modelos/montagem-motor.js') }}?v={{ filemtime(public_path('modelos/montagem-motor.js')) }}"></script>
<script src="{{ asset('js/montagem-ensaio.js') }}?v={{ filemtime(public_path('js/montagem-ensaio.js')) }}"></script>
<script src="{{ asset('js/montagem.js') }}?v={{ filemtime(public_path('js/montagem.js')) }}"></script>
<script src="{{ asset('js/editor.js') }}?v={{ filemtime(public_path('js/editor.js')) }}"></script>
@endif
@endsection
