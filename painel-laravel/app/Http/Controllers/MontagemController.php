<?php

namespace App\Http\Controllers;

use App\Models\ImagemBiblioteca;
use App\Models\Post;
use App\Services\Ia\MontagemIa;
use App\Services\MontagemVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Editor dos posts em vídeo (montagem com os vídeos e fotos da biblioteca). O vídeo é feito depois, por post:montagens. */
class MontagemController extends Controller
{
    public function update(Request $request, Post $post): RedirectResponse
    {
        $this->so($post);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'caption' => ['nullable', 'string', 'max:2200'],
            'networks' => ['required', 'array', 'min:1'],
            'networks.*' => [Rule::in(Post::REDES_VIDEO)],
            'scheduled_at' => ['nullable', 'date'],
            'montagem' => ['required', 'json', 'max:20000'],
        ], [
            'title.required' => 'O post precisa de um nome.',
            'networks.required' => 'Escolha pelo menos uma rede.',
            'caption.max' => 'A legenda tem um máximo de 2200 caracteres (limite do Instagram).',
        ]);
        $montagem = MontagemVideo::limpar((array) json_decode($data['montagem'], true));
        if (($segundos = MontagemVideo::segundos($montagem)) > MontagemVideo::MAX_SEGUNDOS) {
            throw ValidationException::withMessages(['montagem' => 'O vídeo tem '.gmdate('i:s', (int) ceil($segundos))
                .' e o máximo são '.(MontagemVideo::MAX_SEGUNDOS / 60).' minutos. Encurte ou tire algumas cenas.']);
        }

        $post->fill([
            'title' => $data['title'],
            'caption' => $data['caption'] ?? null,
            'networks' => array_values(array_intersect(Post::NETWORKS, $data['networks'])),
            'scheduled_at' => $data['scheduled_at'] ?? null,
        ]);
        // Mudar só a legenda ou a data não obriga a fazer o vídeo outra vez.
        $refazer = $montagem['cenas'] && ($montagem != $post->montagem || $post->montagem_estado === Post::MONTAGEM_FALHOU || ! $post->montagem_estado);
        $post->montagem = $montagem;
        if ($refazer) {
            $post->forceFill(['montagem_estado' => Post::MONTAGEM_A_FAZER, 'montagem_pedido' => (string) Str::uuid(),
                'montagem_erro' => null, 'montagem_tentativas' => 0]);
        } elseif (! $montagem['cenas']) {
            $post->forceFill(['montagem_estado' => null, 'montagem_pedido' => null, 'montagem_erro' => null]);
        }
        $post->save();

        if (in_array($post->status, [Post::PENDING, Post::REVISING], true)) {
            $post->reviews()->create(['user_id' => $request->user()->id, 'action' => 'edited']);
        }

        return redirect()->route('posts.edit', $post)->with('ok', $refazer
            ? 'Alterações guardadas. O servidor está a fazer o vídeo.'
            : 'Alterações guardadas.'.($montagem['cenas'] ? '' : ' Escolha vídeos ou fotos para o servidor fazer o vídeo.'));
    }

    /** "A IA monta": devolve uma proposta para o editor (ordem, cortes, frases e abertura). Não grava nada. */
    public function ia(Request $request, Post $post, MontagemIa $ia): JsonResponse
    {
        $this->so($post);
        $data = $request->validate([
            'montagem' => ['required', 'array'],
            'pedido' => ['nullable', 'string', 'max:500'],
            'segundos' => ['required', Rule::in(MontagemIa::DURACOES)],
            'nome' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            return response()->json($ia->propor(MontagemVideo::limpar($data['montagem']), trim($data['pedido'] ?? ''),
                (int) $data['segundos'], trim($data['nome'] ?? '') ?: $post->title));
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['message' => $e->getMessage()], 502);
        }
    }

    /** O editor pergunta de vez em quando se o vídeo já está pronto. */
    public function estado(Post $post): JsonResponse
    {
        abort_unless($post->eMontagem(), 404);

        return response()->json(['estado' => $post->montagem_estado]);
    }

    /** Vídeos e fotos da biblioteca que se podem pôr na montagem (e os vídeos que ainda estão a ser preparados). */
    public function biblioteca(): JsonResponse
    {
        return response()->json(['itens' => ImagemBiblioteca::whereIn('tipo', [ImagemBiblioteca::VIDEO, 'foto'])
            ->whereIn('estado', [ImagemBiblioteca::PRONTO, ImagemBiblioteca::A_PREPARAR])->latest('id')->get()
            ->map(self::paraEditor(...))]);
    }

    /** @return array{id: int, video: bool, pronto: bool, descricao: string, url: string, miniatura: string, duracao: float, razao: float} */
    public static function paraEditor(ImagemBiblioteca $i): array
    {
        $pronto = $i->estado === ImagemBiblioteca::PRONTO;

        return ['id' => $i->id, 'video' => $i->eVideo(), 'pronto' => $pronto, 'descricao' => (string) $i->descricao,
            'url' => $pronto ? $i->url() : '', 'miniatura' => $pronto ? $i->miniaturaUrl() : '', 'capa' => $pronto ? $i->capaUrl() : '', 'duracao' => (float) $i->duracao,
            'razao' => $pronto ? round($i->razao(), 3) : 1.0];
    }

    private function so(Post $post): void
    {
        abort_unless($post->eMontagem(), 404);
        abort_unless($post->isEditable(), 409, 'Este post já foi aprovado ou publicado.');
    }
}
