<?php

namespace App\Services;

use App\Models\LigacaoMeta;
use App\Models\Post;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Publica posts na página de Facebook e no Instagram da NEXUS pela API Graph da Meta.
 *
 * O Instagram só aceita imagens num endereço público, e o painel só está na rede interna.
 * Por isso a imagem é primeiro enviada para o Facebook como foto não publicada; o endereço
 * dessa foto (servidores da Meta) é o que se dá ao Instagram. No fim a foto temporária é apagada.
 */
class MetaPublisher
{
    public function configured(): bool
    {
        return filled($this->conta('page_id')) && filled($this->conta('page_token'));
    }

    public function instagramConfigured(): bool
    {
        return $this->configured() && filled($this->conta('instagram_user_id'));
    }

    /** O painel publica nesta rede? (na página "Ligar redes" pode desligar-se uma; os Stories e os Reels são Instagram) */
    public function ligada(string $rede): bool
    {
        $ligacao = LigacaoMeta::atual();
        if (! $ligacao->ligada()) {
            return $this->configured(); // ligação antiga, pelo .env: publica em todas
        }

        return $rede === 'Facebook' ? $ligacao->facebook : $ligacao->instagram;
    }

    /** A conta ligada na página "Ligar redes"; sem ela, a do .env. */
    private function conta(string $campo): ?string
    {
        $ligacao = LigacaoMeta::atual();
        if (! $ligacao->ligada()) {
            return config('services.meta.'.$campo);
        }

        return ['page_id' => $ligacao->pagina_id, 'page_token' => $ligacao->pagina_chave, 'instagram_user_id' => $ligacao->instagram_id][$campo];
    }

    /** Publica no Facebook (num carrossel, um post com as várias fotos, pela ordem). Devolve o ID do post. */
    public function publishFacebook(Post $post): string
    {
        if ($post->eMontagem()) {
            return $this->publishFacebookVideo($post);
        }
        $files = $this->files($post);
        if (count($files) === 1) {
            $res = $this->uploadPhoto($files[0], published: true, message: (string) $post->caption);

            return (string) ($res['post_id'] ?? $res['id']);
        }

        // Várias fotos: enviam-se sem publicar e depois junta-se tudo num só post.
        $media = array_map(
            fn ($file) => json_encode(['media_fbid' => $this->uploadPhoto($file, published: false)['id']]),
            $files
        );

        return (string) $this->check($this->api()->asForm()->post($this->conta('page_id').'/feed', [
            'message' => (string) $post->caption,
            'attached_media' => $media,
        ]))['id'];
    }

    /** Post em vídeo (28 dez): a montagem vai para a página como vídeo, com a legenda. Devolve o ID do vídeo. */
    private function publishFacebookVideo(Post $post): string
    {
        // Aberto e não lido para a memória: pode ter mais de 100 MB (o cliente HTTP fecha-o no fim).
        $video = fopen($this->ficheiroDoReel($post), 'rb');

        return (string) $this->check($this->api()->timeout(600)
            ->attach('source', $video, 'video.mp4', ['Content-Type' => 'video/mp4'])
            ->post($this->conta('page_id').'/videos', ['description' => (string) $post->caption]))['id'];
    }

    /** Publica no Instagram (num carrossel, com todas as imagens). Devolve o ID da publicação. */
    public function publishInstagram(Post $post): string
    {
        if (! $this->instagramConfigured()) {
            throw new RuntimeException('O Instagram ainda não está ligado (página “Ligar redes”).');
        }
        $ig = $this->conta('instagram_user_id');
        $temporarias = [];

        try {
            // 1. Fotos temporárias no Facebook, só para ter um endereço público de cada imagem.
            $urls = [];
            foreach ($this->files($post) as $file) {
                $photoId = $this->uploadPhoto($file, published: false)['id'];
                $temporarias[] = $photoId;
                $images = $this->check($this->api()->get($photoId, ['fields' => 'images']))['images'] ?? [];
                $urls[] = $images[0]['source'] ?? throw new RuntimeException('A Meta não devolveu o endereço da imagem.');
            }

            // 2. Contentor do Instagram: uma imagem, ou um carrossel feito de várias.
            if (count($urls) === 1) {
                $container = $this->check($this->api()->asForm()->post("{$ig}/media", [
                    'image_url' => $urls[0],
                    'caption' => (string) $post->caption,
                ]))['id'];
            } else {
                $children = [];
                foreach ($urls as $url) {
                    $children[] = $this->check($this->api()->asForm()->post("{$ig}/media", [
                        'image_url' => $url,
                        'is_carousel_item' => 'true',
                    ]))['id'];
                }
                foreach ($children as $child) {
                    $this->waitUntilReady($child);
                }
                $container = $this->check($this->api()->asForm()->post("{$ig}/media", [
                    'media_type' => 'CAROUSEL',
                    'children' => implode(',', $children),
                    'caption' => (string) $post->caption,
                ]))['id'];
            }

            // 3. Esperar que o Instagram processe as imagens.
            $this->waitUntilReady($container);

            // 4. Publicar.
            return (string) $this->check($this->api()->asForm()->post("{$ig}/media_publish", [
                'creation_id' => $container,
            ]))['id'];
        } finally {
            // As fotos temporárias já não são precisas (o Instagram guarda a sua própria cópia).
            foreach ($temporarias as $photoId) {
                rescue(fn () => $this->api()->delete($photoId), report: false);
            }
        }
    }

    /** Publica a versão 9:16 nos Stories do Instagram. Devolve o ID da Story. */
    public function publishStory(Post $post): string
    {
        if (! $this->instagramConfigured()) {
            throw new RuntimeException('O Instagram ainda não está ligado (página “Ligar redes”).');
        }
        $ig = $this->conta('instagram_user_id');
        $file = $post->imagemStory() ? public_path($post->imagemStory()) : null;
        if (! $file || ! is_file($file)) {
            throw new RuntimeException('Falta a imagem dos Stories. Gere a imagem outra vez no editor.');
        }

        // Como no feed: foto temporária no Facebook, só para ter um endereço público da imagem.
        $photoId = $this->uploadPhoto($file, published: false)['id'];
        try {
            $images = $this->check($this->api()->get($photoId, ['fields' => 'images']))['images'] ?? [];
            $url = $images[0]['source'] ?? throw new RuntimeException('A Meta não devolveu o endereço da imagem.');
            $container = $this->check($this->api()->asForm()->post("{$ig}/media", [
                'media_type' => 'STORIES',
                'image_url' => $url,
            ]))['id'];
            $this->waitUntilReady($container);

            return (string) $this->check($this->api()->asForm()->post("{$ig}/media_publish", [
                'creation_id' => $container,
            ]))['id'];
        } finally {
            rescue(fn () => $this->api()->delete($photoId), report: false);
        }
    }

    /**
     * Reels (16 dez): o vídeo do post (PostRenderer::reel) vai por envio direto ("resumable upload"), sem precisar de
     * um endereço público (o servidor é interno). Só no separador Reels (share_to_feed=false): a imagem do post já
     * vai para o feed e assim não aparece duas vezes na grelha. Uma montagem não tem imagem no feed: aí o vídeo aparece nos dois.
     */
    public function publishReel(Post $post): string
    {
        if (! $this->instagramConfigured()) {
            throw new RuntimeException('O Instagram ainda não está ligado (página “Ligar redes”).');
        }
        $ig = $this->conta('instagram_user_id');
        $file = $this->ficheiroDoReel($post);
        // Capa: o fim do vídeo, com o post completo, ou a abertura da montagem (sem isto o Instagram escolhe um quadro qualquer)
        $capa = $post->eMontagem() ? MontagemVideo::segundoDaCapa($post->montagem) : PostRenderer::opcoesReel($post)['segundos'] - 0.5;

        $res = $this->check($this->api()->asForm()->post("{$ig}/media", [
            'media_type' => 'REELS',
            'upload_type' => 'resumable',
            'caption' => (string) $post->caption,
            'share_to_feed' => $post->eMontagem() ? 'true' : 'false',
            'thumb_offset' => (string) ($capa * 1000),
        ]));
        $container = $res['id'] ?? throw new RuntimeException('A Meta não devolveu o contentor do Reel.');
        $uri = $res['uri'] ?? 'https://rupload.facebook.com/ig-api-upload/'.config('services.meta.graph_version').'/'.$container;

        $envio = Http::withHeaders([
            'Authorization' => 'OAuth '.$this->conta('page_token'),
            'offset' => '0',
            'file_size' => (string) filesize($file),
        ])->withBody(File::get($file), 'application/octet-stream')->timeout(300)->post($uri);
        if ($envio->failed()) {
            throw new RuntimeException("O Instagram não aceitou o vídeo do Reel ({$envio->status()}): ".mb_substr($envio->body(), 0, 300));
        }
        $this->waitUntilReady($container, 60, 'o vídeo'); // o vídeo demora mais a processar do que uma imagem

        return (string) $this->check($this->api()->asForm()->post("{$ig}/media_publish", [
            'creation_id' => $container,
        ]))['id'];
    }

    private function ficheiroDoReel(Post $post): string
    {
        $file = $post->video_reel ? public_path($post->video_reel) : null;
        if (! $file || ! is_file($file)) {
            throw new RuntimeException('Falta o vídeo do Reel. '.($post->eMontagem() ? 'Guarde a montagem outra vez no editor.' : 'Gere a imagem outra vez no editor.'));
        }

        return $file;
    }

    /** As imagens do post (num carrossel, todas, por ordem), que têm de existir no disco. */
    private function files(Post $post): array
    {
        $files = array_map(fn ($path) => public_path($path), $post->imagens());
        if (! $files) {
            throw new RuntimeException('O post não tem imagem.');
        }
        foreach ($files as $file) {
            if (! is_file($file)) {
                throw new RuntimeException('Falta a imagem '.basename($file).'. Gere a imagem outra vez no editor.');
            }
        }

        return $files;
    }

    private function uploadPhoto(string $file, bool $published, ?string $message = null): array
    {
        $data = ['published' => $published ? 'true' : 'false'];
        if ($published && $message !== null) {
            $data['message'] = $message;
        }

        return $this->check(
            $this->api()
                ->attach('source', file_get_contents($file), basename($file))
                ->post($this->conta('page_id').'/photos', $data)
        );
    }

    private function waitUntilReady(string $container, int $tentativas = 20, string $oque = 'a imagem'): void
    {
        for ($i = 0; $i < $tentativas; $i++) {
            $status = $this->check($this->api()->get($container, ['fields' => 'status_code']))['status_code'] ?? null;
            if ($status === 'FINISHED') {
                return;
            }
            if (in_array($status, ['ERROR', 'EXPIRED'], true)) {
                throw new RuntimeException("O Instagram não aceitou {$oque} (estado {$status}).");
            }
            Sleep::for(3)->seconds();
        }

        throw new RuntimeException("O Instagram demorou demasiado a processar {$oque}.");
    }

    private function api(): PendingRequest
    {
        return Http::baseUrl('https://graph.facebook.com/'.config('services.meta.graph_version'))
            ->withToken($this->conta('page_token'))
            ->acceptJson()
            ->timeout(90);
    }

    /** Devolve o JSON da resposta, ou lança um erro legível com a mensagem da Meta. */
    private function check(Response $res): array
    {
        if ($res->failed()) {
            $msg = $res->json('error.message') ?? $res->body();
            throw new RuntimeException("Meta respondeu {$res->status()}: {$msg}");
        }

        return $res->json() ?? [];
    }
}
