<?php

namespace App\Services;

use App\Models\LigacaoMeta;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * O login da Meta para ligar as contas (30 dez): manda a pessoa à página da Meta e troca o código com que ela volta pelas
 * páginas de Facebook que gere, cada uma com a sua chave e a conta de Instagram associada.
 * As chaves nunca vão para mensagens de erro nem para o registo.
 */
class MetaLogin
{
    /** Ver as páginas, publicar nelas e publicar no Instagram ligado à página. */
    public const PERMISSOES = ['pages_show_list', 'pages_read_engagement', 'pages_manage_posts', 'instagram_basic', 'instagram_content_publish'];

    /** O endereço de volta: tem de ser igual ao que está escrito na app da Meta. */
    public static function enderecoDeVolta(): string
    {
        return rtrim((string) config('app.url'), '/').route('ligacoes.volta', absolute: false);
    }

    public function endereco(LigacaoMeta $ligacao, string $estado): string
    {
        return 'https://www.facebook.com/'.config('services.meta.graph_version').'/dialog/oauth?'.http_build_query([
            'client_id' => $ligacao->app_id,
            'redirect_uri' => self::enderecoDeVolta(),
            'state' => $estado,
            'response_type' => 'code',
            // "Facebook Login for Business": as permissões estão numa configuração da app, em vez de irem aqui
            ...($ligacao->configuracao_id ? ['config_id' => $ligacao->configuracao_id] : ['scope' => implode(',', self::PERMISSOES)]),
        ]);
    }

    /**
     * @return list<array{id: string, nome: string, chave: string, instagram_id: ?string, instagram_nome: ?string}>
     *
     * @throws RuntimeException com a explicação para a pessoa
     */
    public function paginas(LigacaoMeta $ligacao, string $codigo): array
    {
        $app = ['client_id' => $ligacao->app_id, 'client_secret' => $ligacao->app_segredo];
        $curta = $this->pedir('oauth/access_token', $app + ['redirect_uri' => self::enderecoDeVolta(), 'code' => $codigo])['access_token'] ?? '';
        // A chave longa da pessoa dá chaves de página sem data de fim
        $longa = $this->pedir('oauth/access_token', $app + ['grant_type' => 'fb_exchange_token', 'fb_exchange_token' => $curta])['access_token'] ?? '';
        $contas = $this->pedir('me/accounts', ['fields' => 'id,name,access_token,instagram_business_account{id,username}', 'limit' => 100], $longa)['data'] ?? [];

        $paginas = [];
        foreach ($contas as $conta) {
            if (! empty($conta['id']) && ! empty($conta['access_token'])) {
                $paginas[] = [
                    'id' => (string) $conta['id'],
                    'nome' => mb_substr((string) ($conta['name'] ?? 'Página'), 0, 200),
                    'chave' => (string) $conta['access_token'],
                    'instagram_id' => isset($conta['instagram_business_account']['id']) ? (string) $conta['instagram_business_account']['id'] : null,
                    'instagram_nome' => isset($conta['instagram_business_account']['username'])
                        ? mb_substr((string) $conta['instagram_business_account']['username'], 0, 200) : null,
                ];
            }
        }

        return $paginas;
    }

    /**
     * Confirma que a chave guardada ainda serve. Devolve o nome da página.
     *
     * @throws RuntimeException se a Meta a recusar
     */
    public function testar(LigacaoMeta $ligacao): string
    {
        return (string) ($this->pedir((string) $ligacao->pagina_id, ['fields' => 'name'], (string) $ligacao->pagina_chave)['name'] ?? '');
    }

    private function pedir(string $caminho, array $dados, ?string $chave = null): array
    {
        try {
            $pedido = Http::baseUrl('https://graph.facebook.com/'.config('services.meta.graph_version'))->acceptJson()->timeout(30);
            $resposta = ($chave === null ? $pedido : $pedido->withToken($chave))->get($caminho, $dados);
        } catch (ConnectionException) {
            // a mensagem original traz o endereço completo, com o segredo da app: não se guarda nem se mostra
            throw new RuntimeException('A Meta não respondeu. Tente outra vez daqui a pouco.');
        }
        if ($resposta->failed()) {
            throw new RuntimeException('A Meta respondeu: '.mb_substr((string) ($resposta->json('error.message') ?? 'erro '.$resposta->status()), 0, 300));
        }

        return (array) $resposta->json();
    }
}
