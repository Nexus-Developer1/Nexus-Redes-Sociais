<?php

namespace App\Http\Controllers;

use App\Models\Musica;
use App\Services\VideosBiblioteca;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

/** Músicas dos Reels (17 dez): ouvir, carregar e remover. Escolhe-se uma por Reel no editor. */
class MusicasController extends Controller
{
    /** Formatos aceites: o tipo verdadeiro do ficheiro → a extensão com que fica guardado. */
    private const TIPOS = [
        'audio/mpeg' => 'mp3', 'audio/mp3' => 'mp3', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'video/mp4' => 'm4a',
        'audio/aac' => 'aac', 'audio/x-hx-aac-adts' => 'aac', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav', 'audio/vnd.wave' => 'wav',
        'audio/ogg' => 'ogg', 'application/ogg' => 'ogg',
    ];

    public function index(): View
    {
        return view('painel.musicas', ['musicas' => Musica::with('user')->latest()->get()]);
    }

    /** Um ficheiro inteiro, para quando o envio aos bocados (musica.js) não corre. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'origem' => ['nullable', 'string', 'max:200'],
            'ficheiro' => ['required', 'file', 'max:20480', 'mimetypes:'.implode(',', array_keys(self::TIPOS))],
        ], [
            'nome.required' => 'Dê um nome à música.',
            'ficheiro.required' => 'Escolha o ficheiro da música.',
            'ficheiro.mimetypes' => 'Use um ficheiro de som MP3, M4A, AAC, WAV ou OGG.',
            'ficheiro.max' => 'Por aqui a música pode ter no máximo 20 MB.',
        ]);

        $ficheiro = $request->file('ficheiro');
        $nome = Str::random(24).'.'.self::TIPOS[$ficheiro->getMimeType()];
        File::ensureDirectoryExists(Musica::pasta());
        $ficheiro->move(Musica::pasta(), $nome);
        $musica = Musica::create(['nome' => $data['nome'], 'origem' => $data['origem'] ?? null, 'ficheiro' => $nome, 'user_id' => $request->user()->id]);
        $musica->batida(); // mede já o ritmo

        return back()->with('ok', 'Música “'.$data['nome'].'” adicionada. Já pode escolhê-la nos Reels.');
    }

    /** Um bocado da música (enviar-video.js). Com o último, fica guardada e já se pode escolher. */
    public function bocado(Request $request, VideosBiblioteca $envios): JsonResponse
    {
        $data = $request->validate([
            'envio' => ['required', 'uuid'],
            'inicio' => ['required', 'integer', 'min:0'],
            'tamanho' => ['required', 'integer', 'min:1', 'max:'.Musica::MAX_BYTES],
            'nome' => ['required', 'string', 'max:120'],
            'origem' => ['nullable', 'string', 'max:200'],
            'bocado' => ['required', 'file', 'max:'.(VideosBiblioteca::BOCADO / 1024)],
        ], [
            'nome.required' => 'Dê um nome à música.',
            'tamanho.min' => 'O ficheiro está vazio.',
            'tamanho.max' => 'A música pode ter no máximo '.(Musica::MAX_BYTES / 1024 / 1024).' MB.',
        ]);
        $envio = 'musica-'.$request->user()->id.'-'.strtolower($data['envio']);
        $inicio = (int) $data['inicio'];
        $tamanho = (int) $data['tamanho'];
        $bocado = $request->file('bocado');
        $formatos = 'Use um ficheiro de som MP3, M4A, AAC, WAV ou OGG.';

        if ($inicio === 0) {
            abort_unless(isset(self::TIPOS[(string) $bocado->getMimeType()]), 422, $formatos);
            abort_unless($envios->haEspaco($tamanho), 507, 'O servidor está quase sem espaço para mais músicas.');
        }
        abort_if($inicio + $bocado->getSize() > $tamanho, 422, 'O envio não bate certo com o tamanho da música. Tente outra vez.');

        try {
            $recebido = $envios->juntar($envio, $inicio, (string) $bocado->get());
        } catch (RuntimeException) {
            return response()->json(['message' => 'Não consegui guardar a música no servidor.'], 422);
        }
        if ($recebido < $tamanho) {
            return response()->json(['recebido' => $recebido]);
        }

        $ficheiro = VideosBiblioteca::pasta()."/{$envio}.envio";
        $extensao = self::TIPOS[(string) File::mimeType($ficheiro)] ?? null;
        if (! $extensao) {
            $envios->apagarEnvio($envio);
            abort(422, $formatos);
        }
        $nome = Str::random(24).'.'.$extensao;
        File::ensureDirectoryExists(Musica::pasta());
        File::move($ficheiro, Musica::pasta().'/'.$nome);
        $musica = Musica::create(['nome' => $data['nome'], 'origem' => $data['origem'] ?? null, 'ficheiro' => $nome, 'user_id' => $request->user()->id]);
        if ($request->boolean('avisar')) {
            session()->flash('ok', 'Música “'.$data['nome'].'” adicionada. Já pode escolhê-la nos Reels.'); // a página das músicas recarrega
        }

        return response()->json(['recebido' => $recebido, 'id' => $musica->id, 'nome' => $musica->nome, 'url' => $musica->url(), 'ritmo' => $musica->batida()], 201);
    }

    public function destroy(Musica $musica): RedirectResponse
    {
        $musica->delete();

        return back()->with('ok', 'Música removida. Os Reels já feitos ficam iguais; os que a tinham escolhida passam a sair sem música.');
    }
}
