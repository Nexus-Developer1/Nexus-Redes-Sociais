<?php

namespace App\Http\Controllers;

use App\Models\FonteNoticia;
use App\Models\NoticiaIa;
use App\Services\NoticiasIa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * "Adicionar fonte" na caixa das fontes das Notícias (17 dez): a equipa escreve o nome e o endereço de um site (ou do feed);
 * o painel encontra o feed RSS/Atom, confirma que tem notícias em português ou inglês e o agente passa a lê-lo na recolha.
 * Só sites da internet (App\Support\EnderecoPublico). As fontes de config/ia.php não se tiram daqui.
 */
class FontesNoticiasController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validateWithBag('fonte', [
            'ver' => ['required', 'in:'.implode(',', array_keys(NoticiasIaController::VERTENTES))],
            'nome' => ['required', 'string', 'max:60'],
            'url' => ['required', 'string', 'max:700'],
        ], [], ['nome' => 'nome', 'url' => 'endereço']);
        $vertente = NoticiasIaController::VERTENTES[$dados['ver']][0];
        $nome = trim(preg_replace('/\s+/u', ' ', $dados['nome']));
        $url = trim($dados['url']);
        if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'https://'.$url; // "exemplo.com" basta (outros esquemas, como ftp://, são recusados a seguir)
        }
        $erro = fn (string $campo, string $msg) => ValidationException::withMessages([$campo => $msg])->errorBag('fonte');

        $existentes = array_map('mb_strtolower', array_keys(NoticiasIa::fontes($vertente)));
        if (in_array(mb_strtolower($nome), $existentes, true)) {
            throw $erro('nome', 'Já há uma fonte com este nome.');
        }
        try {
            $feed = NoticiasIa::descobrirFeed($url);
        } catch (RuntimeException $e) {
            throw $erro('url', $e->getMessage());
        }
        if (FonteNoticia::where('vertente', $vertente)->where('url', $feed['url'])->exists()
            || in_array($feed['url'], array_column(NoticiasIa::fontes($vertente), 0), true)) {
            throw $erro('url', 'Este site já está nas fontes.');
        }

        FonteNoticia::create(['vertente' => $vertente, 'nome' => $nome, 'url' => $feed['url'], 'site' => mb_substr($url, 0, 700),
            'user_id' => $request->user()->id]);
        Log::info('Fonte de notícias acrescentada', ['nome' => $nome, 'feed' => $feed['url'], 'por' => $request->user()->id]);

        return redirect()->route('noticias', ['ver' => $dados['ver']])->with('ok', 'A fonte “'.$nome.'” foi acrescentada'
            .($feed['noticias'] ? ' ('.$feed['noticias'].' notícias no feed)' : '')
            .'. As notícias dela entram na próxima recolha ou carregando em “Recolher agora”.');
    }

    /** Tira uma fonte acrescentada no painel. As notícias que vieram dela saem também. */
    public function destroy(Request $request, FonteNoticia $fonte): RedirectResponse
    {
        $ver = array_search($fonte->vertente, array_map(fn ($v) => $v[0], NoticiasIaController::VERTENTES), true) ?: 'noticias';
        // só as notícias dela: uma fonte da configuração com o mesmo nome (não deixamos criar, mas por cautela) fica
        if (! array_key_exists($fonte->nome, (array) config(NoticiasIa::CONFIG[$fonte->vertente] ?? ''))) {
            NoticiaIa::where('vertente', $fonte->vertente)->where('fonte', $fonte->nome)->delete();
        }
        $fonte->delete();
        Log::info('Fonte de notícias retirada', ['nome' => $fonte->nome, 'por' => $request->user()->id]);

        return redirect()->route('noticias', ['ver' => $ver])->with('ok', 'A fonte “'.$fonte->nome.'” foi retirada.');
    }
}
