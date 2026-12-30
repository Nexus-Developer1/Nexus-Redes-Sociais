<?php

namespace App\Services;

use App\Models\Post;
use App\Support\AnexosPedido;
use App\Support\EnderecoPublico;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Imagem de fundo a partir de um endereço (30 dez): o link de uma imagem, ou de uma página (uma notícia), e então a
 * imagem que a própria página indica para as redes sociais (og:image). O endereço é escrito por uma pessoa ou vem de um
 * feed: passa sempre por EnderecoPublico (nunca à rede interna) e a imagem guarda-se refeita em JPEG.
 */
class FotoDeUrl
{
    /** Largura mínima para a imagem de uma notícia entrar sozinha num post (abaixo disto são logótipos e miniaturas). */
    public const LARGURA_MINIMA = 600;

    /** Lado máximo com que se guarda (o post tem 1080×1350; nos Stories 1080×1920). */
    public const LADO = 2400;

    /** Medidas que os sites põem no endereço para servirem uma versão mais pequena ou cortada. */
    private const MEDIDAS = ['w', 'h', 'width', 'height', 'resize', 'fit', 'crop'];

    /**
     * @return array{nome: string, site: string, largura: int, altura: int}
     *
     * @throws RuntimeException com a explicação para a pessoa
     */
    public function guardar(string $url, Post $post, int $larguraMinima = 1): array
    {
        $url = trim($url);
        if (self::googleNoticias($url)) {
            throw new RuntimeException('O Google Notícias não mostra a imagem da notícia. Abra a notícia e use o endereço do próprio site.');
        }
        $bytes = $this->bytes($url);
        if (! self::eImagem($bytes)) {
            $imagem = self::imagemDaPagina($bytes, $url)
                ?? throw new RuntimeException('Esta página não indica nenhuma imagem. Abra a imagem num separador novo e cole o endereço dela.');
            $bytes = $this->melhorVersao($imagem);
        }
        ImagensSeguras::verificar($bytes);
        [$largura, $altura] = getimagesizefromstring($bytes);
        if ($largura < $larguraMinima) {
            throw new RuntimeException("A imagem é demasiado pequena ({$largura}×{$altura} píxeis).");
        }
        $img = @imagecreatefromstring($bytes)
            ?: throw new RuntimeException('Não consegui ler a imagem deste endereço.');

        $nome = 'url-'.Str::lower(Str::random(16)).'.jpg';
        File::ensureDirectoryExists(PostRenderer::pasta($post));
        AnexosPedido::jpeg($img, PostRenderer::pasta($post).'/'.$nome, self::LADO, 90);

        return ['nome' => $nome, 'site' => self::site($url), 'largura' => $largura, 'altura' => $altura];
    }

    /** O primeiro endereço escrito num texto (ex.: "faz um post sobre este link https://…"). */
    public static function primeiroEndereco(string $texto): ?string
    {
        if (! preg_match('#https?://[^\s<>"“”«»]+#iu', $texto, $m)) {
            return null;
        }

        return rtrim($m[0], '.,;:!?)]\'');
    }

    /** O nome do site, para dizer de onde veio a imagem: "newsweek.com". */
    public static function site(string $url): string
    {
        return (string) preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
    }

    /** Os links do Google Notícias não levam à notícia sem um browser: a página só tem o logótipo do Google. */
    public static function googleNoticias(string $url): bool
    {
        return self::site($url) === 'news.google.com';
    }

    /** A imagem que a página indica para as redes sociais (og:image; senão twitter:image). */
    public static function imagemDaPagina(string $html, string $url): ?string
    {
        preg_match_all('/<meta\b(?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+>/i', $html, $tags);
        $encontradas = [];
        foreach ($tags[0] ?? [] as $tag) {
            preg_match_all('/([a-z:_-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $tag, $pares, PREG_SET_ORDER);
            $atributos = [];
            foreach ($pares as $par) {
                $atributos[strtolower($par[1])] = $par[4] ?? $par[3] ?? $par[2];
            }
            $chave = strtolower($atributos['property'] ?? $atributos['name'] ?? '');
            $valor = trim($atributos['content'] ?? '');
            if ($valor !== '') {
                $encontradas[$chave] ??= $valor;
            }
        }
        foreach (['og:image:secure_url', 'og:image', 'og:image:url', 'twitter:image', 'twitter:image:src'] as $chave) {
            if (isset($encontradas[$chave])) {
                return EnderecoPublico::absoluto($encontradas[$chave], $url);
            }
        }

        return null;
    }

    /** Muitos sites dão a imagem já reduzida e cortada (…?w=1200&crop=1): fica o original, se for maior. */
    private function melhorVersao(string $url): string
    {
        $pequena = null;
        $original = self::semMedidas($url);
        if ($original !== $url) {
            $grande = rescue(fn () => $this->bytes($original), null, false);
            $medidaGrande = $grande ? @getimagesizefromstring($grande) : false;
            if ($medidaGrande && rescue(fn () => ImagensSeguras::verificar($grande) ?? true, false, false)) {
                $pequena = rescue(fn () => $this->bytes($url), null, false);
                $medidaPequena = $pequena ? @getimagesizefromstring($pequena) : false;
                if (! $medidaPequena || $medidaGrande[0] >= $medidaPequena[0]) {
                    return $grande;
                }
            }
        }

        return $pequena ?? $this->bytes($url);
    }

    private static function semMedidas(string $url): string
    {
        [$base, $consulta] = array_pad(explode('?', $url, 2), 2, '');
        $ficam = array_filter(explode('&', $consulta),
            fn ($p) => $p !== '' && ! in_array(strtolower(explode('=', $p)[0]), self::MEDIDAS, true));

        return $base.($ficam ? '?'.implode('&', $ficam) : '');
    }

    private function bytes(string $url): string
    {
        $resposta = EnderecoPublico::buscar($url, 20, ImagensSeguras::MAX_BYTES_DESCARGA);
        if ($resposta->failed()) {
            throw new RuntimeException(in_array($resposta->status(), [401, 403, 429], true)
                ? 'Este site não deixa o painel ir buscar a imagem. Guarde-a no computador e use “Carregar…”.'
                : 'O site respondeu com o erro '.$resposta->status().'. Confirme o endereço.');
        }

        return $resposta->body();
    }

    private static function eImagem(string $bytes): bool
    {
        return @getimagesizefromstring($bytes) !== false;
    }
}
