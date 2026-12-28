<?php

namespace App\Http\Controllers;

use App\Models\ImagemBiblioteca;
use App\Services\VideosBiblioteca;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Envio de vídeos para a biblioteca, aos bocados (ver App\Services\VideosBiblioteca). */
class VideosBibliotecaController extends Controller
{
    /** Um bocado do vídeo. Com o último, o vídeo entra na biblioteca e fica "a preparar". */
    public function store(Request $request, VideosBiblioteca $videos): JsonResponse
    {
        $data = $request->validate([
            'envio' => ['required', 'uuid'],
            'inicio' => ['required', 'integer', 'min:0'],
            'tamanho' => ['required', 'integer', 'min:1', 'max:'.VideosBiblioteca::MAX_BYTES],
            'descricao' => ['required', 'string', 'max:300'],
            'bocado' => ['required', 'file', 'max:'.(VideosBiblioteca::BOCADO / 1024)],
        ], [
            'descricao.required' => 'Escreva uma descrição para encontrar o vídeo mais tarde.',
            'tamanho.max' => 'Cada vídeo pode ter no máximo '.(VideosBiblioteca::MAX_BYTES / 1024 / 1024).' MB.',
        ]);
        // O nome leva a pessoa: ninguém acrescenta nada ao envio de outra.
        $envio = $request->user()->id.'-'.strtolower($data['envio']);
        $bytes = (string) $request->file('bocado')->get();
        $inicio = (int) $data['inicio'];
        $tamanho = (int) $data['tamanho'];

        if ($inicio === 0) {
            abort_unless(VideosBiblioteca::formato(substr($bytes, 0, 16)) !== null, 422, 'Este ficheiro não é um vídeo MP4, MOV ou WEBM.');
            abort_unless($videos->haEspaco($tamanho), 507, 'O servidor está quase sem espaço para mais vídeos.');
        }
        abort_if($inicio + strlen($bytes) > $tamanho, 422, 'O envio não bate certo com o tamanho do vídeo. Tente outra vez.');

        try {
            $recebido = $videos->juntar($envio, $inicio, $bytes);
            if ($recebido < $tamanho) {
                return response()->json(['recebido' => $recebido]);
            }
            $video = $videos->concluir($envio, trim($data['descricao']), $request->user()->id);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['recebido' => $recebido, 'id' => $video->id], 201);
    }

    /** Quantos vídeos ainda estão a ser preparados (a página atualiza-se quando este número desce). */
    public function estado(): JsonResponse
    {
        return response()->json(['a_preparar' => ImagemBiblioteca::where('estado', ImagemBiblioteca::A_PREPARAR)->count()]);
    }
}
