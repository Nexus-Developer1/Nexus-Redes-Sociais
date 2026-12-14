<?php

namespace App\Http\Controllers;

use App\Models\PostRequest;
use App\Services\Ia\ClienteIa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PostRequestController extends Controller
{
    public function store(Request $request, ClienteIa $ia): RedirectResponse
    {
        $data = $request->validate([
            'topic' => ['required', 'string', 'max:2000'],
            'publish_at' => ['nullable', 'date', 'after:now'],
            'formato' => ['required', 'in:imagem,carrossel'],
            'noticia' => ['nullable', 'integer', 'exists:noticias_ia,id'], // "Post" numa notícia da página Notícias
        ], [
            'topic.required' => 'Escreva o tema do post.',
            'publish_at.after' => 'A data de publicação tem de ser no futuro.',
        ]);

        if (! empty($data['noticia']) && PostRequest::ativos()->where('noticia_id', $data['noticia'])->exists()) {
            return back()->with('ok', 'Esta notícia já tem um post pedido.');
        }

        $pedido = PostRequest::create([
            'topic' => $data['topic'],
            'publish_at' => $data['publish_at'] ?? null,
            'carrossel' => $data['formato'] === 'carrossel', // escolha de quem pede; a IA não decide
            'user_id' => $request->user()->id,
            'noticia_id' => $data['noticia'] ?? null,
        ]);

        return back()->with('pedido_em_curso', $ia->configurado() ? $pedido->id : null)->with('ok', $ia->configurado()
            ? '⏳ Pedido registado. A IA está a preparar o post: quando estiver pronto, esta página abre-o em “Para aprovar” sozinha.'
            : 'Pedido registado. Fica no topo de “Ideias e em criação” até ser tratado (a IA automática ainda não está ligada).');
    }

    /** Volta a pôr na fila um pedido em que a IA falhou. */
    public function retry(PostRequest $pedido): RedirectResponse
    {
        abort_unless($pedido->status === 'failed', 409, 'Este pedido não falhou.');
        $pedido->update(['status' => 'new', 'error' => null]);

        return back()->with('ok', 'O pedido voltou à fila; a IA tenta outra vez dentro de um minuto.');
    }
}
