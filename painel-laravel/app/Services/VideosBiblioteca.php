<?php

namespace App\Services;

use App\Models\ImagemBiblioteca;
use App\Support\Ffmpeg;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Vídeos da biblioteca (28 dez): pequenos vídeos da equipa, para depois se juntarem em montagens.
 *
 * O envio chega aos bocados (o servidor só aceita 20 MB por pedido) e junta-se em storage/, fora da pasta pública.
 * Depois o biblioteca:videos converte cada um para MP4 (H.264, até 1080p, 30 fps): os do iPhone (HEVC, HDR) não abrem
 * em todos os browsers, e assim ficam todos iguais para montar. A conversão também tira a localização e os outros
 * dados que o telemóvel põe no ficheiro. O original é apagado no fim.
 */
class VideosBiblioteca
{
    public const MAX_BYTES = 500 * 1024 * 1024;

    public const MAX_SEGUNDOS = 300;

    /** Tamanho de cada bocado do envio (menos, se o PHP aceitar menos). */
    public const BOCADO = 4 * 1024 * 1024;

    /** O disco é partilhado com as outras apps: abaixo disto não se aceitam mais vídeos. */
    private const DISCO_LIVRE = 5 * 1024 * 1024 * 1024;

    private const MAX_TENTATIVAS = 3;

    /** Onde ficam os envios a meio e os originais por converter. */
    public static function pasta(): string
    {
        return storage_path('app/videos');
    }

    /** Há espaço para o original e para o convertido? */
    public function haEspaco(int $bytes): bool
    {
        File::ensureDirectoryExists(self::pasta());
        $livre = @disk_free_space(self::pasta());

        return $livre === false || $livre - 2 * $bytes > self::DISCO_LIVRE;
    }

    /**
     * Junta um bocado ao envio. $inicio é onde o bocado começa: se não for onde o ficheiro vai (um bocado repetido
     * depois de a rede falhar), não escreve nada. Devolve quantos bytes já cá estão.
     */
    public function juntar(string $envio, int $inicio, string $bytes): int
    {
        File::ensureDirectoryExists(self::pasta());
        $f = fopen(self::pasta()."/{$envio}.envio", 'c+b');
        if (! $f || ! flock($f, LOCK_EX)) {
            throw new RuntimeException('Não consegui guardar o vídeo no servidor.');
        }
        try {
            $tem = fstat($f)['size'];
            if ($tem === $inicio) {
                fseek($f, 0, SEEK_END);
                if (fwrite($f, $bytes) !== strlen($bytes)) {
                    ftruncate($f, $tem);
                    throw new RuntimeException('Não consegui guardar o vídeo no servidor.');
                }
                $tem += strlen($bytes);
            }
        } finally {
            fclose($f);
        }

        return $tem;
    }

    public function apagarEnvio(string $envio): void
    {
        File::delete(self::pasta()."/{$envio}.envio");
    }

    /** O envio está completo: confirma que é um vídeo a sério e põe-no na biblioteca, "a preparar". */
    public function concluir(string $envio, string $descricao, int $userId): ImagemBiblioteca
    {
        $ficheiro = self::pasta()."/{$envio}.envio";
        try {
            $info = $this->analisar($ficheiro);
            $original = Str::random(24).'.original';
            File::move($ficheiro, self::pasta().'/'.$original);
        } catch (RuntimeException $e) {
            File::delete($ficheiro);
            throw $e;
        }

        return ImagemBiblioteca::create([
            'tipo' => ImagemBiblioteca::VIDEO, 'descricao' => $descricao, 'ficheiro' => 'video-'.Str::lower(Str::random(24)).'.mp4',
            'user_id' => $userId, 'estado' => ImagemBiblioteca::A_PREPARAR, 'enviado' => $original, 'duracao' => $info['duracao'],
        ]);
    }

    /** O formato do ficheiro, pelos primeiros bytes (o nome e o tipo que o browser diz não contam). Null se não for vídeo. */
    public static function formato(string $inicio): ?string
    {
        return match (true) {
            in_array(substr($inicio, 4, 4), ['ftyp', 'moov', 'mdat', 'wide', 'free', 'skip'], true) => 'mov', // MP4, MOV, M4V, 3GP
            str_starts_with($inicio, "\x1A\x45\xDF\xA3") => 'matroska',                                      // WEBM, MKV
            default => null,
        };
    }

    /**
     * Opções para ler um ficheiro enviado: o formato vai dito e só se abrem ficheiros. Se fosse o ffmpeg a adivinhar,
     * um ficheiro com uma lista lá dentro fazia-o abrir outros.
     *
     * @return list<string>
     */
    private static function leitura(string $ficheiro): array
    {
        $formato = self::formato((string) @file_get_contents($ficheiro, false, null, 0, 16));
        if (! $formato) {
            throw new RuntimeException('Este ficheiro não é um vídeo MP4, MOV ou WEBM.');
        }

        return ['-protocol_whitelist', 'file', '-f', $formato];
    }

    /**
     * O que está dentro do vídeo.
     *
     * @return array{video: int, largura: int, altura: int, fps: float, hdr: bool, som: bool, duracao: float}
     */
    public function analisar(string $ficheiro): array
    {
        $r = Process::timeout(60)->run([Ffmpeg::ffprobe(), '-v', 'error', ...self::leitura($ficheiro),
            '-show_streams', '-show_format', '-of', 'json', $ficheiro]);
        $dados = json_decode($r->output(), true);
        $faixas = collect($r->successful() && is_array($dados) ? ($dados['streams'] ?? []) : []);
        $video = $faixas->first(fn ($f) => ($f['codec_type'] ?? '') === 'video' && empty($f['disposition']['attached_pic']));
        $w = (int) ($video['width'] ?? 0);
        $h = (int) ($video['height'] ?? 0);
        $duracao = (float) ($dados['format']['duration'] ?? $video['duration'] ?? 0);
        if (! $video || $w < 16 || $h < 16 || $duracao <= 0) {
            throw new RuntimeException('Não consegui ler este vídeo. O ficheiro pode estar estragado ou incompleto.');
        }
        if ($duracao > self::MAX_SEGUNDOS + 1) {
            throw new RuntimeException('O vídeo tem mais de '.(self::MAX_SEGUNDOS / 60).' minutos. Corte-o no telemóvel e envie só a parte que interessa.');
        }
        if ($w * $h > 8192 * 4320) {
            throw new RuntimeException("O vídeo é demasiado grande ({$w}×{$h} píxeis).");
        }
        // Os telemóveis gravam deitado e dizem "rodar 90°": o que conta é como se vê.
        $rodar = (int) collect($video['side_data_list'] ?? [])->pluck('rotation')->filter()->first();
        if (abs($rodar) % 180 === 90) {
            [$w, $h] = [$h, $w];
        }
        [$n, $d] = array_map('floatval', explode('/', ($video['avg_frame_rate'] ?? '0/1').'/1'));

        return [
            'video' => (int) $video['index'], 'largura' => $w, 'altura' => $h, 'fps' => $d > 0 ? $n / $d : 0.0,
            'hdr' => in_array($video['color_transfer'] ?? '', ['arib-std-b67', 'smpte2084'], true),
            'som' => $faixas->contains(fn ($f) => ($f['codec_type'] ?? '') === 'audio'), 'duracao' => round($duracao, 2),
        ];
    }

    /** Converte um vídeo por preparar e tira-lhe a capa. Se falhar de vez, fica "falhou" com o motivo. */
    public function preparar(ImagemBiblioteca $video): void
    {
        $original = self::pasta().'/'.basename((string) $video->enviado);
        $temp = self::pasta().'/'.pathinfo($video->ficheiro, PATHINFO_FILENAME);
        $capa = pathinfo($video->ficheiro, PATHINFO_FILENAME).'.jpg';
        $video->increment('tentativas');
        try {
            if (! $video->enviado || ! is_file($original)) {
                throw new RuntimeException('O ficheiro enviado já não está no servidor.');
            }
            if ($video->tentativas > self::MAX_TENTATIVAS) {
                throw new RuntimeException('A conversão parou a meio várias vezes.');
            }
            $info = $this->analisar($original);
            [$w, $h] = self::medidas($info['largura'], $info['altura']);
            $this->converter($original, $info, $w, $h, "{$temp}.mp4", "{$temp}.jpg");
            $final = $this->analisar("{$temp}.mp4");

            // Se foi removido entretanto, não deixa ficheiros na pasta pública.
            if (! ImagemBiblioteca::whereKey($video->id)->exists()) {
                File::delete($original);

                return;
            }
            File::ensureDirectoryExists(ImagemBiblioteca::pasta());
            File::move("{$temp}.mp4", $video->caminho());
            File::move("{$temp}.jpg", ImagemBiblioteca::pasta().'/'.$capa);
            $video->update(['estado' => ImagemBiblioteca::PRONTO, 'erro' => null, 'enviado' => null, 'capa' => $capa,
                'duracao' => $final['duracao'], 'largura' => $w, 'altura' => $h]);
            File::delete($original);
        } catch (\Throwable $e) {
            report($e);
            $motivo = $e instanceof RuntimeException ? $e->getMessage() : 'A conversão falhou.';
            $video->update(['estado' => ImagemBiblioteca::FALHOU, 'erro' => mb_substr($motivo, 0, 300), 'enviado' => null]);
            File::delete($original);
        } finally {
            File::delete(["{$temp}.mp4", "{$temp}.jpg"]);
        }
    }

    /**
     * Medidas finais: cabe em 1920×1080 (ou 1080×1920, ao alto), sem aumentar e sempre em números pares (o H.264 exige).
     *
     * @return array{int, int}
     */
    public static function medidas(int $w, int $h): array
    {
        $escala = min(1, 1920 / max($w, $h), 1080 / min($w, $h));

        return [max(2, 2 * intdiv((int) round($w * $escala), 2)), max(2, 2 * intdiv((int) round($h * $escala), 2))];
    }

    private function converter(string $original, array $info, int $w, int $h, string $video, string $capa): void
    {
        $ffmpeg = [Ffmpeg::caminho(), '-y', '-nostdin', '-hide_banner', '-loglevel', 'error'];
        // Com menos prioridade e só 2 processadores: o servidor é partilhado com as outras apps.
        $calma = PHP_OS_FAMILY === 'Windows' ? [] : ['nice', '-n', '15'];
        $filtro = "scale={$w}:{$h},setsar=1";
        if ($info['hdr']) {
            // HDR do telemóvel → cores normais (sem isto o vídeo fica esbatido)
            $filtro .= ',zscale=t=linear:npl=100,format=gbrpf32le,zscale=p=bt709,tonemap=tonemap=hable:desat=0,zscale=t=bt709:m=bt709:r=tv';
        }
        $filtro .= ',format=yuv420p';
        $fps = $info['fps'] >= 10 && $info['fps'] <= 30.5 ? $info['fps'] : 30;

        $r = Process::timeout(1500)->run([...$calma, ...$ffmpeg, '-filter_threads', '2', '-threads', '2', ...self::leitura($original), '-i', $original,
            '-map', '0:'.$info['video'], '-map', '0:a:0?', '-sn', '-dn', '-map_metadata', '-1', '-map_chapters', '-1',
            '-vf', $filtro, '-r', sprintf('%.3F', $fps), '-threads', '2',
            '-c:v', 'libx264', '-preset', 'medium', '-crf', '20', '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '160k', '-ac', '2', '-ar', '48000', '-t', (string) (self::MAX_SEGUNDOS + 1), '-movflags', '+faststart', $video]);
        if (! $r->successful() || ! is_file($video)) {
            throw new RuntimeException('Não consegui converter este vídeo. '.trim(mb_substr($r->errorOutput(), 0, 200)));
        }
        $r = Process::timeout(60)->run([...$ffmpeg, '-ss', sprintf('%.2F', min(1, $info['duracao'] / 2)), '-i', $video,
            '-frames:v', '1', '-update', '1', '-q:v', '3', $capa]);
        if (! $r->successful() || ! is_file($capa)) {
            throw new RuntimeException('Não consegui tirar a imagem de capa deste vídeo.');
        }
    }

    /** Apaga os envios que ficaram a meio há mais de um dia. */
    public function limparEnvios(): void
    {
        foreach (glob(self::pasta().'/*.envio') ?: [] as $f) {
            if (filemtime($f) < now()->subDay()->getTimestamp()) {
                File::delete($f);
            }
        }
    }
}
