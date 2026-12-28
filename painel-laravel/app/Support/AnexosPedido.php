<?php

namespace App\Support;

use App\Models\Post;
use App\Services\ImagensSeguras;
use App\Services\PostRenderer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Imagens anexadas ao "Pedir alteração" (17 dez): prints colados (Ctrl+V) ou fotos. Guardam-se na pasta do post como
 * JPEG refeito (no máximo 1600 px; o ficheiro original não fica, por isso nada de estranho passa), com nome aleatório,
 * e a IA vê-as ao refazer o post (o modelo da Groq aceita imagens). Uma delas pode passar a ser a foto de fundo.
 */
final class AnexosPedido
{
    public const MAXIMO = 4;

    public const LADO = 1600;

    /**
     * @param  list<UploadedFile>  $ficheiros
     * @return list<string> os nomes dos ficheiros guardados
     *
     * @throws RuntimeException se uma imagem não se conseguir ler ou for demasiado grande
     */
    public static function guardar(Post $post, array $ficheiros): array
    {
        $pasta = PostRenderer::pasta($post);
        $ficheiros = array_slice($ficheiros, 0, self::MAXIMO);
        // antes de abrir: uma imagem pequena em KB mas enorme em píxeis esgotava a memória (18 dez)
        foreach ($ficheiros as $ficheiro) {
            ImagensSeguras::verificar((string) file_get_contents($ficheiro->getRealPath()), gif: true);
        }
        File::ensureDirectoryExists($pasta);
        $nomes = [];
        foreach ($ficheiros as $ficheiro) {
            $img = @imagecreatefromstring((string) file_get_contents($ficheiro->getRealPath()));
            if (! $img) {
                foreach ($nomes as $n) {
                    File::delete("{$pasta}/{$n}");
                }
                throw new RuntimeException('Não consegui ler a imagem “'.$ficheiro->getClientOriginalName().'”. Use PNG, JPG ou WebP.');
            }
            $nome = 'pedido-'.Str::lower(Str::random(24)).'.jpg';
            self::jpeg($img, "{$pasta}/{$nome}", self::LADO, 85);
            $nomes[] = $nome;
        }

        return $nomes;
    }

    /** Caminho de um anexo (só nomes "pedido-…jpg" desta pasta). */
    public static function caminho(Post $post, string $nome): ?string
    {
        if (! preg_match('/^pedido-[a-z0-9]{24}\.jpg$/', $nome)) {
            return null;
        }
        $caminho = PostRenderer::pasta($post).'/'.$nome;

        return is_file($caminho) ? $caminho : null;
    }

    public static function url(Post $post, string $nome): string
    {
        return asset("imagens-posts/design/{$post->id}/{$nome}");
    }

    /**
     * As imagens em "data:" para a IA, mais pequenas (768 px: chega para ler um print e gasta menos do limite da IA).
     *
     * @param  list<string>  $nomes
     * @return list<string>
     */
    public static function paraIa(Post $post, array $nomes): array
    {
        $urls = [];
        foreach ($nomes as $nome) {
            $caminho = self::caminho($post, (string) $nome);
            $img = $caminho ? @imagecreatefromstring((string) file_get_contents($caminho)) : false;
            if ($img) {
                $tmp = tempnam(sys_get_temp_dir(), 'anexo');
                self::jpeg($img, $tmp, 768, 80);
                $urls[] = 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($tmp));
                @unlink($tmp);
            }
        }

        return $urls;
    }

    /**
     * Várias imagens numa só, lado a lado e com o número por cima. A Groq conta ~2000 tokens por imagem, seja qual for
     * o tamanho, e só aceita 7000 por minuto: com duas imagens separadas o pedido já era recusado (28 dez).
     *
     * @param  list<string>  $urls  as imagens de paraIa()
     * @return list<string>
     */
    public static function juntas(array $urls): array
    {
        if (count($urls) < 2) {
            return $urls;
        }
        $imgs = array_map(fn ($u) => imagecreatefromstring((string) base64_decode(Str::after($u, 'base64,'))), $urls);
        $folha = imagecreatetruecolor(array_sum(array_map(imagesx(...), $imgs)) + 12 * (count($imgs) - 1), max(array_map(imagesy(...), $imgs)) + 20);
        $x = 0;
        foreach ($imgs as $i => $img) {
            imagestring($folha, 5, $x + 4, 2, 'imagem '.($i + 1), 0xFFFFFF);
            imagecopy($folha, $img, $x, 20, 0, 0, imagesx($img), imagesy($img));
            $x += imagesx($img) + 12;
        }
        ob_start();
        imagejpeg($folha, null, 85);

        return ['data:image/jpeg;base64,'.base64_encode((string) ob_get_clean())];
    }

    /** Grava como JPEG, com fundo branco (prints em PNG com transparência), no máximo $lado px. */
    private static function jpeg(\GdImage $img, string $destino, int $lado, int $qualidade): void
    {
        [$l, $a] = [imagesx($img), imagesy($img)];
        $escala = min(1, $lado / max($l, $a));
        [$nl, $na] = [max(1, (int) round($l * $escala)), max(1, (int) round($a * $escala))];
        $nova = imagecreatetruecolor($nl, $na);
        imagefill($nova, 0, 0, imagecolorallocate($nova, 255, 255, 255));
        imagecopyresampled($nova, $img, 0, 0, 0, 0, $nl, $na, $l, $a);
        imagejpeg($nova, $destino, $qualidade);
    }
}
