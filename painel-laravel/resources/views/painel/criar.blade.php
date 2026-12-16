@extends('layout')

@section('title', 'Criar post')

@section('body')

<div class="pagina-estreita pagina-criar">
    <h1>Criar post</h1>
    <p class="sub">Escolha o tipo de post. Começa com um exemplo, que depois muda à vontade. Qualquer tipo pode levar uma imagem de fundo à escolha.
        @if ($data)<br>Data de publicação: <b>{{ \Illuminate\Support\Carbon::parse($data)->locale('pt_PT')->translatedFormat('l, j \d\e F') }}, 10:00</b> (pode mudar a hora a seguir).@endif
    </p>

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
            ];
            $descricoes = [
                'dica' => 'Conselho útil, com ícone e pontos (ex.: regra 3-2-1 de backup).',
                'produto' => 'Produto ou serviço, com foto oficial, vantagens e botão.',
                'aviso' => 'Fecho, horário, mudança. Título grande e data.',
                'evento' => 'Workshop, feira, webinar. Dia em destaque, hora e local.',
                'numero' => 'Número gigante e título numa faixa verde (ex.: “5 sinais de que…”).',
                'frase' => 'Frase forte ao centro, foto em tom verde (ex.: “Não entregamos o que existe!”).',
                'montra' => 'Foto do produto em grande, fundo escuro e “Powered by” do parceiro.',
            ];
            // um tipo novo que ainda não esteja num grupo aparece no fim
            $semGrupo = array_values(array_diff($modelos, array_merge(...array_values($grupos))));
            if ($semGrupo) {
                $grupos['Outros'] = $semGrupo;
            }
            $escolhido = old('modelo', 'dica');
        @endphp
        <fieldset class="tipos-post">
            <legend>Tipo de post</legend>
            @foreach ($grupos as $grupo => $doGrupo)
                <p class="tipos-grupo">{{ $grupo }}</p>
                <div class="tipos-grelha">
                    @foreach (array_intersect($doGrupo, $modelos) as $m)
                        <label class="tipo-cartao">
                            <input type="radio" name="modelo" value="{{ $m }}" @checked($escolhido === $m)>
                            <span class="tipo-miniatura">
                                @if (is_file(public_path("img/tipos/{$m}.jpg")))
                                    <img src="{{ asset("img/tipos/{$m}.jpg") }}" alt="" width="320" height="400" loading="lazy">
                                @endif
                            </span>
                            <span class="tipo-texto">
                                <b>{{ \App\Services\PostRenderer::NOMES[$m] ?? ucfirst($m) }}</b>
                                <small>{{ $descricoes[$m] ?? '' }}</small>
                            </span>
                            <svg class="tipo-visto" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                        </label>
                    @endforeach
                </div>
            @endforeach
        </fieldset>

        <fieldset class="tipos-post">
            <legend>Formato</legend>
            <div class="tipos-grelha tipos-grelha--formato">
                <label class="tipo-cartao tipo-cartao--formato">
                    <input type="radio" name="formato" value="imagem" @checked(old('formato', 'imagem') === 'imagem')>
                    <span class="formato-desenho" aria-hidden="true"><i></i></span>
                    <span class="tipo-texto"><b>Imagem única</b><small>Uma imagem só, no tipo escolhido acima.</small></span>
                    <svg class="tipo-visto" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                </label>
                <label class="tipo-cartao tipo-cartao--formato" data-carrossel>
                    <input type="radio" name="formato" value="carrossel" @checked(old('formato') === 'carrossel')>
                    <span class="formato-desenho formato-desenho--carrossel" aria-hidden="true"><i></i><i></i><i></i></span>
                    <span class="tipo-texto"><b>Carrossel</b><small>A imagem acima é a capa; depois um slide por ponto e, no fim, os contactos. <span data-sem-carrossel>Não existe para avisos e eventos.</span></small></span>
                    <svg class="tipo-visto" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                </label>
            </div>
        </fieldset>
        @error('formato')<div class="erro">{{ $message }}</div>@enderror

        <label for="title">Nome do post <small>(só aparece no painel)</small></label>
        <input id="title" name="title" required maxlength="150" value="{{ old('title') }}"
               placeholder="Ex.: UPS Riello para servidores">
        @error('title')<div class="erro">{{ $message }}</div>@enderror

        <button type="submit" class="btn btn-principal">Criar e editar</button>
    </form>
</div>
<script>
// Avisos e eventos não têm carrossel: a opção fica desligada para esses tipos.
(function () {
    var opcao = document.querySelector('[data-carrossel] input');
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
