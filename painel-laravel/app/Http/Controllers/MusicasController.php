<?php

namespace App\Http\Controllers;

use App\Models\Musica;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;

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

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'nome' => ['required', 'string', 'max:120'],
            'origem' => ['nullable', 'string', 'max:200'],
            'ficheiro' => ['required', 'file', 'max:20480', 'mimetypes:'.implode(',', array_keys(self::TIPOS))],
        ], [
            'nome.required' => 'Dê um nome à música.',
            'ficheiro.required' => 'Escolha o ficheiro da música.',
            'ficheiro.mimetypes' => 'Use um ficheiro de som MP3, M4A, AAC, WAV ou OGG.',
            'ficheiro.max' => 'A música pode ter no máximo 20 MB.',
        ]);

        $ficheiro = $request->file('ficheiro');
        $nome = Str::random(24).'.'.self::TIPOS[$ficheiro->getMimeType()];
        File::ensureDirectoryExists(Musica::pasta());
        $ficheiro->move(Musica::pasta(), $nome);
        $musica = Musica::create(['nome' => $data['nome'], 'origem' => $data['origem'] ?? null, 'ficheiro' => $nome, 'user_id' => $request->user()->id]);
        $ritmo = $musica->batida();
        if ($request->expectsJson()) {
            return response()->json(['id' => $musica->id, 'nome' => $musica->nome, 'url' => $musica->url(), 'ritmo' => $ritmo], 201); // carregada num editor
        }

        return back()->with('ok', 'Música “'.$data['nome'].'” adicionada. Já pode escolhê-la nos Reels.');
    }

    public function destroy(Musica $musica): RedirectResponse
    {
        $musica->delete();

        return back()->with('ok', 'Música removida. Os Reels já feitos ficam iguais; os que a tinham escolhida passam a sair sem música.');
    }
}
