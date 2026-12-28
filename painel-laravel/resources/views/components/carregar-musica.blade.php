@props(['para'])
{{-- Carregar uma música do computador sem sair do editor (28 dez): fica guardada e já escolhida na lista $para. --}}
<div class="musica-carregar" data-musica-para="{{ $para }}" data-url="{{ route('musicas.store') }}" data-csrf="{{ csrf_token() }}">
    <div>
        <button type="button" class="btn btn-contorno pequeno">Carregar do computador</button>
        <a href="{{ route('musicas') }}" target="_blank" rel="noopener">ouvir ou remover músicas</a>
    </div>
    <input type="file" accept="audio/*,.mp3,.m4a,.aac,.wav,.ogg" hidden>
    <small role="status">Só músicas livres de direitos (ex.: Pixabay Music). MP3, M4A, AAC, WAV ou OGG, até 20 MB.</small>
</div>
<script src="{{ asset('js/musica.js') }}?v={{ filemtime(public_path('js/musica.js')) }}" defer></script>
