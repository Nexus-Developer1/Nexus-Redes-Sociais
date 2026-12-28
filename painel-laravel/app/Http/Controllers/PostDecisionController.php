<?php

namespace App\Http\Controllers;

use App\Console\Commands\PublicarPosts;
use App\Models\Post;
use App\Models\PostRequest;
use App\Services\Ia\ClienteIa;
use App\Services\PostRenderer;
use App\Support\AnexosPedido;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Decisões de uma pessoa sobre um post: aprovar, rejeitar, pedir alteração, desfazer.
 * Cada decisão só é gravada se o post ainda estiver no estado em que a pessoa o viu (ver Post::decide):
 * a IA trabalha ao mesmo tempo e nunca pode passar por cima de uma decisão, nem o contrário.
 */
class PostDecisionController extends Controller
{
    public function approve(Request $request, Post $post): RedirectResponse
    {
        $this->mustBe($post, [Post::PENDING]);
        // Só se aprova a versão que a pessoa viu: se o post mudou entretanto, mostra-se a nova.
        if ($request->filled('versao') && $request->input('versao') !== (string) $post->updated_at?->timestamp) {
            return back()->with('erro', "“{$post->title}” foi alterado entretanto. Reveja a versão nova antes de aprovar.");
        }
        if (! $post->videoPronto()) {
            return back()->with('erro', "O vídeo de “{$post->title}” ainda não está pronto. Espere que acabe antes de aprovar.");
        }
        if (! $post->image_path) {
            return back()->with('erro', "“{$post->title}” ainda não tem imagem. Gere a imagem em “Editar” antes de aprovar.");
        }
        if (! $post->scheduled_at) {
            return back()->with('erro', "“{$post->title}” não tem data de publicação. Escolha a data antes de aprovar.");
        }
        if ($post->scheduled_at->lt(now()->subHours(PublicarPosts::MAX_ATRASO_HORAS))) {
            return back()->with('erro', "A data de “{$post->title}” já passou ({$post->whenLabel()}). Mude a data antes de aprovar.");
        }
        $this->decidir($post, [Post::PENDING], 'approved', Post::APPROVED, $request);

        return back()->with('ok', $post->scheduled_at->isPast()
            ? "“{$post->title}” foi aprovado. A data já passou: sai na próxima publicação automática."
            : "“{$post->title}” foi aprovado e agendado para {$post->whenLabel()}.");
    }

    public function reject(Request $request, Post $post): RedirectResponse
    {
        $this->decidir($post, [Post::PENDING], 'rejected', Post::REJECTED, $request);

        return back()->with('ok', "“{$post->title}” foi rejeitado.");
    }

    public function requestChange(Request $request, Post $post): RedirectResponse
    {
        $this->mustBe($post, [Post::PENDING]);
        $data = $request->validate([
            'comment' => ['required', 'string', 'max:2000'],
            // prints colados ou fotos (17 dez): a IA vê-os ao refazer o post
            'imagens' => ['nullable', 'array', 'max:'.AnexosPedido::MAXIMO],
            'imagens.*' => ['file', 'mimetypes:image/png,image/jpeg,image/webp,image/gif', 'max:10240'],
        ], [
            'comment.required' => 'Escreva o que quer mudar.',
            'imagens.max' => 'No máximo '.AnexosPedido::MAXIMO.' imagens.',
            'imagens.*.mimetypes' => 'Só imagens (PNG, JPG ou WebP).',
            'imagens.*.max' => 'Cada imagem pode ter até 10 MB.',
        ]);

        try {
            $imagens = AnexosPedido::guardar($post, $request->file('imagens', []));
        } catch (RuntimeException $e) {
            return back()->withInput()->with('erro', $e->getMessage());
        }
        if (! $post->decide('change_requested', Post::REVISING, $request->user(), $data['comment'], [Post::PENDING], $imagens)) {
            foreach ($imagens as $nome) {
                File::delete(PostRenderer::pasta($post).'/'.$nome);
            }
            abort(409, 'Este post mudou entretanto (a IA ou outra pessoa mexeu nele). Atualize a página.');
        }

        return back()->with('ok', app(ClienteIa::class)->configurado() && $post->design
            ? 'Pedido de alteração enviado: a IA refaz o post dentro de 1 a 2 minutos.'
            : 'Pedido de alteração registado. Este '.($post->eMontagem() ? 'vídeo' : 'post').' não é refeito pela IA: faça a alteração em “Editar”.');
    }

    public function undo(Request $request, Post $post): RedirectResponse
    {
        // Um post publicado (mesmo que só numa rede) não volta atrás: a rede já tem essa versão.
        if ($post->publicadoAlgures()) {
            return back()->with('erro', "“{$post->title}” já saiu numa rede social: já não pode ser desfeito.");
        }
        $this->decidir($post, [Post::APPROVED, Post::REJECTED, Post::REVISING], 'undone', Post::PENDING, $request);
        // Uma nova aprovação começa as tentativas de publicação do zero.
        $post->forceFill(['publish_attempts' => 0, 'publish_error' => null])->save();

        return back()->with('ok', "“{$post->title}” voltou à fila para aprovar.");
    }

    /** Depois de a publicação falhar 3 vezes, a pessoa pode mandar tentar de novo (ex.: depois de corrigir a ligação). */
    public function retryPublish(Request $request, Post $post): RedirectResponse
    {
        $this->mustBe($post, [Post::APPROVED]);
        $post->forceFill(['publish_attempts' => 0, 'publish_error' => null])->save();
        $post->reviews()->create(['user_id' => $request->user()->id, 'action' => 'publish_retry']);

        return back()->with('ok', "Vai tentar publicar “{$post->title}” outra vez nos próximos 5 minutos.");
    }

    /** O aprovador pede outro tema para esta data. A IA troca a ideia (post:tratar-pedidos). */
    public function swapIdea(Request $request, Post $post): RedirectResponse
    {
        $this->mustBeIdea($post);
        $this->semMontagem($post);
        $data = $request->validate([
            'comment' => ['required', 'string', 'max:2000'],
        ], [
            'comment.required' => 'Escreva que tema prefere (ou porque quer trocar).',
        ]);

        $this->decidir($post, [Post::IDEA, Post::CREATING], 'idea_swap', Post::IDEA, $request, $data['comment']);

        return back()->with('ok', app(ClienteIa::class)->configurado()
            ? 'A IA vai propor outro tema para esta data dentro de 1 a 2 minutos.'
            : 'Pedido de troca registado. A IA não está ligada: descarte a ideia ou faça o post em “Editar”.');
    }

    public function discard(Request $request, Post $post): RedirectResponse
    {
        $this->mustBeIdea($post);
        $this->decidir($post, [Post::IDEA, Post::CREATING], 'discarded', Post::REJECTED, $request);

        return back()->with('ok', "A ideia “{$post->title}” foi descartada.");
    }

    /** "A IA faz este post": a ideia vira um pedido para a IA, que faz o post nesse mesmo cartão (mantém a data). */
    public function aiMake(Request $request, Post $post): RedirectResponse
    {
        $this->mustBeIdea($post);
        $this->semMontagem($post);
        if (PostRequest::where('post_id', $post->id)->whereIn('status', ['new', 'in_progress'])->exists()) {
            return back()->with('ok', 'A IA já está a fazer este post.');
        }

        PostRequest::paraIdeia($post, $request->user()->id);
        $post->decide('ai_requested', Post::CREATING, $request->user());

        return back()->with('ok', "A IA está a fazer “{$post->title}”: aparece em “Para aprovar” dentro de 1 a 2 minutos.");
    }

    /** Muda o estado só se o post ainda estiver num destes estados; senão a pessoa vê que mudou entretanto. */
    private function decidir(Post $post, array $de, string $acao, string $para, Request $request, ?string $comentario = null): void
    {
        $this->mustBe($post, $de);
        abort_unless($post->decide($acao, $para, $request->user(), $comentario, $de), 409,
            'Este post mudou entretanto (a IA ou outra pessoa mexeu nele). Atualize a página.');
    }

    /** Ideias (ou ideias que a IA está a fazer). Um post que a IA está a refazer não é uma ideia. */
    private function mustBeIdea(Post $post): void
    {
        $this->mustBe($post, [Post::IDEA, Post::CREATING]);
        abort_if($post->aRefazer(), 409, 'A IA está a refazer este post. Atualize a página daqui a um minuto.');
    }

    /** Um post em vídeo é feito à mão, com os vídeos da biblioteca: a IA não o faz nem lhe troca o tema. */
    private function semMontagem(Post $post): void
    {
        abort_if($post->eMontagem(), 409, 'Este post é um vídeo: faça-o em “Editar”.');
    }

    private function mustBe(Post $post, array $statuses): void
    {
        abort_unless(in_array($post->status, $statuses, true), 409,
            'Este post já mudou de estado. Atualize a página.');
    }
}
