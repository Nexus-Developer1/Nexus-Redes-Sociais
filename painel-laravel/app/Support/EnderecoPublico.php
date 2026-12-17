<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pedidos a endereços escritos pela equipa (as fontes de notícias acrescentadas no painel): só http/https, portas 80 e 443,
 * e só para endereços da internet. O servidor está na rede interna da NEXUS: um endereço como http://192.168.1.10/ ou um
 * nome que aponte para lá nunca é pedido. O IP verificado é o que se usa no pedido (CURLOPT_RESOLVE), e cada
 * redirecionamento é verificado de novo.
 */
final class EnderecoPublico
{
    public const AGENTE = 'Mozilla/5.0 (compatible; NEXUS-noticias)';

    /** Nos testes: fn (string $host) => list<string> de IPs, para não ir ao DNS. */
    public static ?Closure $resolver = null;

    /**
     * @return array{0: string, 1: int, 2: string} host, porta e o IP (da internet) a usar
     *
     * @throws RuntimeException se o endereço não servir
     */
    public static function verificar(string $url): array
    {
        $p = parse_url(trim($url));
        $esquema = strtolower($p['scheme'] ?? '');
        $host = strtolower($p['host'] ?? '');
        if (! in_array($esquema, ['http', 'https'], true) || $host === '' || isset($p['user']) || isset($p['pass'])) {
            throw new RuntimeException('O endereço tem de começar por http:// ou https://.');
        }
        $porta = (int) ($p['port'] ?? ($esquema === 'https' ? 443 : 80));
        if (! in_array($porta, [80, 443], true)) {
            throw new RuntimeException('Só se aceitam sites nas portas normais (80 e 443).');
        }
        if (str_starts_with($host, '[')) {
            throw new RuntimeException('Use o nome do site em vez do endereço IP.');
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host]
            : (self::$resolver ? (self::$resolver)($host) : (gethostbynamel($host) ?: []));
        if (! $ips) {
            throw new RuntimeException('Não encontrei este site. Confirme o endereço.');
        }
        foreach ($ips as $ip) {
            if (! self::daInternet($ip)) {
                throw new RuntimeException('Este endereço é da rede interna: só se aceitam sites da internet.');
            }
        }

        return [$host, $porta, $ips[0]];
    }

    /** IPv4 público (sem redes privadas, locais, reservadas nem a 100.64.0.0/10). */
    public static function daInternet(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        $n = ip2long($ip);

        return ! ($n >= ip2long('100.64.0.0') && $n <= ip2long('100.127.255.255'));
    }

    /**
     * GET seguro, a seguir até 4 redirecionamentos (cada um verificado).
     *
     * @throws RuntimeException
     */
    public static function buscar(string $url, int $segundos = 20): Response
    {
        for ($i = 0; $i <= 4; $i++) {
            [$host, $porta, $ip] = self::verificar($url);
            $resposta = Http::timeout($segundos)->withHeaders(['User-Agent' => self::AGENTE])->withoutRedirecting()
                ->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:{$porta}:{$ip}"]]])->get($url);
            if (! $resposta->redirect() || ! $resposta->header('Location')) {
                return $resposta;
            }
            $url = self::absoluto($resposta->header('Location'), $url);
        }

        throw new RuntimeException('O site redireciona demasiadas vezes.');
    }

    /** Endereço completo a partir de um link relativo ("/feed", "//site/feed", "feed.xml") de uma página. */
    public static function absoluto(string $href, string $base): string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5));
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        $b = parse_url($base);
        $raiz = ($b['scheme'] ?? 'https').'://'.($b['host'] ?? '').(isset($b['port']) ? ':'.$b['port'] : '');
        if (str_starts_with($href, '//')) {
            return ($b['scheme'] ?? 'https').':'.$href;
        }
        if (str_starts_with($href, '/')) {
            return $raiz.$href;
        }
        $pasta = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/') ?: '/';

        return $raiz.$pasta.$href;
    }
}
