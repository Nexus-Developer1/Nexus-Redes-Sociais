@props(['para'])
{{-- Carregar uma música do computador sem sair do editor (28 dez): fica guardada e já escolhida na lista $para. --}}
<div class="musica-carregar" data-musica-para="{{ $para }}" data-url="{{ route('musicas.bocados') }}" data-csrf="{{ csrf_token() }}"
     data-bocado="{{ (int) min(\App\Services\VideosBiblioteca::BOCADO, \Illuminate\Http\UploadedFile::getMaxFilesize()) }}" data-max="{{ \App\Models\Musica::MAX_BYTES }}">
    <div>
        <button type="button" class="btn btn-contorno pequeno">Carregar do computador</button>
        <a href="{{ route('musicas') }}" target="_blank" rel="noopener">ouvir ou remover músicas</a>
    </div>
    <input type="file" accept="audio/*,.mp3,.m4a,.aac,.wav,.ogg" hidden>
    <small role="status">Só músicas livres de direitos (ex.: Pixabay Music). MP3, M4A, AAC, WAV ou OGG, até {{ \App\Models\Musica::MAX_BYTES / 1024 / 1024 }} MB.</small>
</div>
<script src="{{ asset('js/enviar-video.js') }}?v={{ filemtime(public_path('js/enviar-video.js')) }}" defer></script>
<script src="{{ asset('js/musica.js') }}?v={{ filemtime(public_path('js/musica.js')) }}" defer></script>
