<?php

namespace App\Http\Controllers;

use App\Models\LigacaoMeta;
use App\Models\Post;
use App\Services\MetaLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/** "Ligar redes" (30 dez): um administrador liga o painel ao Facebook e ao Instagram da NEXUS com o login da Meta. */
class LigacoesController extends Controller
{
    public const REDES = ['facebook' => 'Facebook', 'instagram' => 'Instagram'];

    /** Minutos para acabar o login na Meta e escolher a página. */
    private const MINUTOS = 15;

    public function index(Request $request): View
    {
        return view('painel.ligacoes', [
            'ligacao' => LigacaoMeta::atual(),
            'paginas' => $this->paginasPorEscolher($request)['paginas'] ?? [],
            'volta' => MetaLogin::enderecoDeVolta(),
            'aprovados' => Post::where('status', Post::APPROVED)->where('scheduled_at', '>', now())->count(),
        ]);
    }

    /** O número e o segredo da app da NEXUS na Meta (o segredo nunca volta a aparecer). */
    public function app(Request $request): RedirectResponse
    {
        $ligacao = LigacaoMeta::atual();
        $dados = $request->validate([
            'app_id' => ['required', 'digits_between:5,40'],
            'app_segredo' => [Rule::requiredIf(! $ligacao->temApp() || $request->input('app_id') !== $ligacao->app_id), 'nullable', 'string', 'regex:/^[a-f0-9]{20,64}$/i'],
            'configuracao_id' => ['nullable', 'digits_between:5,40'],
        ], [
            'app_id.*' => 'O “ID da app” é só números. Copie-o da página da app na Meta.',
            'app_segredo.*' => 'O “segredo da app” não parece certo. Copie-o de Definições → Básicas, na página da app na Meta.',
            'configuracao_id.*' => 'O “ID da configuração” é só números.',
        ]);
        if (blank($dados['app_segredo'] ?? null)) {
            unset($dados['app_segredo']); // fica o que já lá estava
        }
        $ligacao->fill($dados)->save();
        Log::info('Ligação à Meta: app guardada', ['app' => $dados['app_id'], 'por' => $request->user()->id]);

        return redirect()->route('ligacoes')->with('ok', 'App guardada. Agora escolha as redes e carregue em “Ligar”.');
    }

    /** Escolhidas as redes, vai-se à Meta fazer o login. */
    public function ligar(Request $request): RedirectResponse
    {
        $ligacao = LigacaoMeta::atual();
        abort_unless($ligacao->temApp(), 409, 'Falta guardar a app da Meta.');
        $dados = $request->validate(['redes' => ['required', 'array'], 'redes.*' => [Rule::in(array_keys(self::REDES))]],
            ['redes.required' => 'Escolha pelo menos uma rede.']);

        $estado = Str::random(40);
        $request->session()->put('ligacao_meta', ['estado' => $estado, 'redes' => array_values($dados['redes']), 'ate' => now()->addMinutes(self::MINUTOS)->timestamp]);
        $request->session()->forget('ligacao_meta_paginas');

        return redirect()->away(app(MetaLogin::class)->endereco($ligacao, $estado));
    }

    /** A volta da Meta. O "estado" prova que foi esta pessoa, neste browser, que começou a ligação. */
    public function volta(Request $request, MetaLogin $meta): RedirectResponse
    {
        $inicio = $request->session()->pull('ligacao_meta');
        $estado = $request->query('state');
        if (! is_array($inicio) || ! is_string($estado) || ! hash_equals($inicio['estado'], $estado) || $inicio['ate'] < now()->timestamp) {
            return redirect()->route('ligacoes')->with('erro', 'A ligação não foi começada aqui ou demorou demasiado. Carregue outra vez em “Ligar”.');
        }
        $codigo = $request->query('code');
        if (! is_string($codigo) || $codigo === '') {
            return redirect()->route('ligacoes')->with('erro', 'A ligação foi cancelada na Meta. Nada mudou.');
        }

        try {
            $paginas = $meta->paginas(LigacaoMeta::atual(), $codigo);
        } catch (RuntimeException $e) {
            return redirect()->route('ligacoes')->with('erro', 'Não foi possível ligar. '.$e->getMessage());
        }
        if (! $paginas) {
            return redirect()->route('ligacoes')->with('erro', 'A Meta não devolveu nenhuma página. Entre com uma conta que gere a página da NEXUS e, na janela da Meta, deixe-a escolhida.');
        }
        if (count($paginas) === 1) {
            return $this->guardar($request, $paginas[0], $inicio['redes']);
        }
        // Várias páginas: a pessoa escolhe. As chaves esperam cifradas na sessão, só estes minutos.
        $request->session()->put('ligacao_meta_paginas', Crypt::encryptString((string) json_encode(
            ['paginas' => $paginas, 'redes' => $inicio['redes'], 'ate' => now()->addMinutes(self::MINUTOS)->timestamp])));

        return redirect()->route('ligacoes');
    }

    public function pagina(Request $request): RedirectResponse
    {
        $espera = $this->paginasPorEscolher($request);
        $pagina = collect($espera['paginas'] ?? [])->firstWhere('id', $request->input('pagina'));
        if (! $pagina) {
            return redirect()->route('ligacoes')->with('erro', 'A escolha expirou. Carregue outra vez em “Ligar”.');
        }

        return $this->guardar($request, $pagina, $espera['redes']);
    }

    /** Ligar ou desligar uma rede, sem fazer o login outra vez. */
    public function rede(Request $request, string $rede): RedirectResponse
    {
        $ligacao = LigacaoMeta::atual();
        $ligar = $request->boolean('ligar');
        abort_unless($ligacao->ligada() && (! $ligar || $rede !== 'instagram' || $ligacao->instagram_id), 409, 'Esta rede ainda não está ligada à Meta.');
        $ligacao->update([$rede => $ligar]);
        Log::info('Ligação à Meta: '.self::REDES[$rede].($ligar ? ' ligado' : ' desligado'), ['por' => $request->user()->id]);

        return redirect()->route('ligacoes')->with('ok', self::REDES[$rede].($ligar ? ' ligado: os posts aprovados saem à hora marcada.' : ' desligado: o painel deixa de publicar lá.'));
    }

    /** Apaga a chave da página: o painel deixa de poder publicar. A app fica guardada. */
    public function desligar(Request $request): RedirectResponse
    {
        LigacaoMeta::atual()->fill(['pagina_id' => null, 'pagina_nome' => null, 'pagina_chave' => null, 'instagram_id' => null,
            'instagram_nome' => null, 'facebook' => false, 'instagram' => false, 'user_id' => $request->user()->id, 'ligada_em' => null])->save();
        Log::info('Ligação à Meta: desligada', ['por' => $request->user()->id]);

        return redirect()->route('ligacoes')->with('ok', 'Contas desligadas. O painel já não publica no Facebook nem no Instagram.');
    }

    public function testar(MetaLogin $meta): RedirectResponse
    {
        abort_unless(LigacaoMeta::atual()->ligada(), 409, 'Ainda não há contas ligadas.');
        try {
            return redirect()->route('ligacoes')->with('ok', 'A ligação está a funcionar: página “'.$meta->testar(LigacaoMeta::atual()).'”.');
        } catch (RuntimeException $e) {
            return redirect()->route('ligacoes')->with('erro', 'A ligação já não funciona. Carregue em “Ligar de novo”. '.$e->getMessage());
        }
    }

    /**
     * @param  array{id: string, nome: string, chave: string, instagram_id: ?string, instagram_nome: ?string}  $pagina
     * @param  list<string>  $redes
     */
    private function guardar(Request $request, array $pagina, array $redes): RedirectResponse
    {
        $request->session()->forget('ligacao_meta_paginas');
        $querInstagram = in_array('instagram', $redes, true);
        LigacaoMeta::atual()->fill([
            'pagina_id' => $pagina['id'], 'pagina_nome' => $pagina['nome'], 'pagina_chave' => $pagina['chave'],
            'instagram_id' => $pagina['instagram_id'], 'instagram_nome' => $pagina['instagram_nome'],
            'facebook' => in_array('facebook', $redes, true),
            'instagram' => $querInstagram && $pagina['instagram_id'],
            'user_id' => $request->user()->id, 'ligada_em' => now(),
        ])->save();
        Log::info('Ligação à Meta: contas ligadas', ['pagina' => $pagina['id'], 'instagram' => $pagina['instagram_id'], 'redes' => $redes, 'por' => $request->user()->id]);

        $volta = redirect()->route('ligacoes');
        if ($querInstagram && ! $pagina['instagram_id']) {
            return $volta->with('erro', 'A página “'.$pagina['nome'].'” não tem uma conta de Instagram associada, por isso o Instagram ficou por ligar. '
                .'O Instagram tem de ser uma conta profissional ligada a essa página; depois carregue em “Ligar de novo”.');
        }

        return $volta->with('ok', 'Ligado à página “'.$pagina['nome'].'”'.($pagina['instagram_nome'] ? ' e ao Instagram @'.$pagina['instagram_nome'] : '').'.');
    }

    /** @return array{paginas?: list<array>, redes?: list<string>} */
    private function paginasPorEscolher(Request $request): array
    {
        $guardado = $request->session()->get('ligacao_meta_paginas');
        $dados = $guardado ? rescue(fn () => json_decode(Crypt::decryptString($guardado), true), null, false) : null;

        return is_array($dados) && ($dados['ate'] ?? 0) >= now()->timestamp ? $dados : [];
    }
}
