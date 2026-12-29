@extends('layout')

@section('title', 'Criar post')

@section('body')

<div class="pagina-estreita pagina-criar">
    {{-- "Voltar" no canto superior direito (17 dez, a pedido): volta à página de onde se veio (ex.: o calendário);
         se não se sabe (link direto ou depois de um erro no formulário), vai para os posts --}}
    @php
        $anterior = url()->previous();
        $voltar = str_starts_with($anterior, url('/')) && ! str_starts_with($anterior, route('posts.create')) ? $anterior : route('painel');
    @endphp
    <div class="criar-topo">
        <h1>Criar post</h1>
        <a class="btn" href="{{ $voltar }}">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
            Voltar
        </a>
    </div>
    {{-- A frase de explicação saiu a pedido (16 dez); fica só a data, quando se vem do "+" do calendário --}}
    @if ($data)
        <p class="sub">Data de publicação: <b>{{ \Illuminate\Support\Carbon::parse($data)->locale('pt_PT')->translatedFormat('l, j \d\e F') }}, 10:00</b> (pode mudar a hora a seguir).</p>
    @endif

    <form method="POST" action="{{ route('posts.store') }}" class="bloco criar">
        @csrf
        @if ($data)<input type="hidden" name="data" value="{{ $data }}">@endif
        {{-- 16 dez ("melhora as alternativas"): cada tipo com a miniatura do exemplo (public/img/tipos/, feitas com os
             modelos atuais pelo PostRenderer), arrumados em grupos; o formato com um desenho --}}
        @php
            $grupos = [
                'Conteúdo' => ['dica', 'numero', 'frase'],
                'Produtos' => ['produto', 'montra'],
                'Avisos e eventos' => ['aviso', 'evento'],
                'Pessoas e clientes' => ['caso', 'testemunho', 'equipa'],
            ];
            $descricoes = [
                'dica' => 'Conselho útil, com ícone e pontos (ex.: regra 3-2-1 de backup).',
                'produto' => 'Produto ou serviço, com foto oficial, vantagens e botão.',
                'aviso' => 'Fecho, horário, mudança. Título grande e data.',
                'evento' => 'Workshop, feira, webinar. Dia em destaque, hora e local.',
                'numero' => 'Número gigante e título numa faixa verde (ex.: “5 sinais de que…”).',
                'frase' => 'Frase forte ao centro, foto em tom verde (ex.: “Não entregamos o que existe!”).',
                'montra' => 'Foto do produto em grande, fundo escuro e “Powered by” do parceiro.',
                'caso' => 'Projeto num cliente: o que se fez e os resultados em números.',
                'testemunho' => 'A citação de um cliente, com o nome e o cargo.',
                'equipa' => 'Foto da equipa ou dos bastidores, com quem aparece.',
            ];
            // um tipo novo que ainda não esteja num grupo aparece no fim
            $semGrupo = array_values(array_diff($modelos, array_merge(...array_values($grupos))));
            if ($semGrupo) {
                $grupos['Outros'] = $semGrupo;
            }
            $escolhido = old('modelo', 'dica');
        @endphp
        <fieldset class="tipos-post criar-tipos">
            <legend>Tipo de post</legend>
            {{-- largura toda (16 dez): em ecrãs largos os grupos ficam lado a lado e cada tipo é um cartão com a miniatura em cima --}}
            <div class="tipos-grupos" style="--total: {{ count($modelos) }}; --meio: {{ (int) ceil(count($modelos) / 2) }}">
            @foreach ($grupos as $grupo => $doGrupo)
                <div class="tipos-grupo-caixa" style="--colunas: {{ count(array_intersect($doGrupo, $modelos)) }}">
                <p class="tipos-grupo">{{ $grupo }}</p>
                <div class="tipos-grelha">
                    @foreach (array_intersect($doGrupo, $modelos) as $m)
                        <label class="tipo-cartao">
                            <input type="radio" name="modelo" value="{{ $m }}" @checked($escolhido === $m)>
                            <span class="tipo-miniatura">
                                @if (is_file(public_path("img/tipos/{$m}.jpg")))
                                    <img src="{{ asset("img/tipos/{$m}.jpg") }}" alt="" width="320" height="400" loading="lazy">
                                @endif
                                <svg class="tipo-visto" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                            </span>
                            <span class="tipo-texto">
                                <b>{{ \App\Services\PostRenderer::NOMES[$m] ?? ucfirst($m) }}</b>
                                <small>{{ $descricoes[$m] ?? '' }}</small>
                            </span>
                        </label>
                    @endforeach
                </div>
                </div>
            @endforeach
            </div>
        </fieldset>

        {{-- Vídeo (28 dez, a pedido): não tem tipo de post; no lugar dos tipos fica como se faz (painel.css mostra um ou outro) --}}
        <div class="criar-video">
            <h2>Um vídeo com as vossas imagens</h2>
            <ol>
                <li><span class="passo">1</span><div><b>Escolha</b><small>Os vídeos e as fotos da biblioteca, pela ordem que quiser.</small></div></li>
                <li><span class="passo">2</span><div><b>Corte e escreva</b><small>A parte de cada vídeo que interessa e uma frase por cima, se fizer falta.</small></div></li>
                <li><span class="passo">3</span><div><b>Junte a música</b><small>Mais um título na abertura e o logótipo no fim.</small></div></li>
                <li><span class="passo">4</span><div><b>O servidor faz o vídeo</b><small>Ao alto, até {{ \App\Services\MontagemVideo::MAX_SEGUNDOS / 60 }} minutos, para o Instagram e o Facebook.</small></div></li>
            </ol>
            <p>A biblioteca tem {{ $videos }} {{ $videos === 1 ? 'vídeo' : 'vídeos' }} e {{ $fotos }} {{ $fotos === 1 ? 'foto' : 'fotos' }}.
                <a href="{{ route('biblioteca', ['tipo' => 'video']) }}" target="_blank" rel="noopener">Carregar mais ↗</a></p>
        </div>

        {{-- o formato à esquerda; o nome e o botão à direita --}}
        <div class="criar-baixo">

        <fieldset class="tipos-post">
            <legend>Formato</legend>
            <div class="tipos-grelha tipos-grelha--formato">
                <label class="tipo-cartao tipo-cartao--formato">
                    <input type="radio" name="formato" value="imagem" @checked(old('formato', 'imagem') === 'imagem')>
                    <span class="formato-desenho" aria-hidden="true"><i></i></span>
                    <span class="tipo-texto"><b>Imagem única</b><small>Uma só imagem, no tipo escolhido.</small></span>
                    <svg class="tipo-visto" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                </label>
                <label class="tipo-cartao tipo-cartao--formato" data-formato-carrossel>
                    <input type="radio" name="formato" value="carrossel" @checked(old('formato') === 'carrossel')>
                    <span class="formato-desenho formato-desenho--carrossel" aria-hidden="true"><i></i><i></i><i></i></span>
                    <span class="tipo-texto"><b>Carrossel</b><small>Capa, um slide por ponto e os contactos. Não há para avisos e eventos.</small></span>
                    <svg class="tipo-visto" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                </label>
                {{-- Vídeo (28 dez, a pedido): montagem com os vídeos e fotos da biblioteca, sem tipo de post --}}
                <label class="tipo-cartao tipo-cartao--formato">
                    <input type="radio" name="formato" value="video" @checked(old('formato') === 'video')>
                    <span class="formato-desenho formato-desenho--video" aria-hidden="true"><i><svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg></i></span>
                    <span class="tipo-texto"><b>Vídeo</b><small>Uma montagem com os vossos vídeos e fotos, com música.</small></span>
                    <svg class="tipo-visto" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                </label>
            </div>
        </fieldset>

        {{-- o nome e o botão na mesma linha (16 dez: a página cabe no ecrã sem scroll) --}}
        <div class="criar-fim">
            <div class="criar-nome">
                <label for="title">Nome do post <small>(só aparece no painel)</small></label>
                <input id="title" name="title" required maxlength="150" value="{{ old('title') }}"
                       placeholder="Ex.: UPS Riello para servidores">
            </div>
            <button type="submit" class="btn btn-principal">Criar e editar</button>
        </div>
        </div>
        @error('formato')<div class="erro">{{ $message }}</div>@enderror
        @error('title')<div class="erro">{{ $message }}</div>@enderror
    </form>
</div>
<script>
// Avisos e eventos não têm carrossel: a opção fica desligada para esses tipos.
(function () {
    var opcao = document.querySelector('[data-formato-carrossel] input');
    function atualiza() {
        var tipo = (document.querySelector('input[name=modelo]:checked') || {}).value;
        var semCarrossel = tipo === 'aviso' || tipo === 'evento';
        opcao.disabled = semCarrossel;
        opcao.closest('label').classList.toggle('desligado', semCarrossel);
        opcao.closest('label').title = semCarrossel ? 'Avisos e eventos não têm carrossel' : '';
        if (semCarrossel && opcao.checked) document.querySelector('input[name=formato][value=imagem]').checked = true;
    }
    document.querySelectorAll('input[name=modelo]').forEach(function (r) { r.addEventListener('change', atualiza); });
    atualiza();
})();
</script>
@endsection
