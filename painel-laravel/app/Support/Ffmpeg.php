<?php

namespace App\Support;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/** Onde estão o ffmpeg e o ffprobe (no servidor, em /usr/bin; outro ffmpeg em RENDER_FFMPEG). */
class Ffmpeg
{
    /** O ffmpeg: faz os Reels e converte os vídeos da biblioteca. */
    public static function caminho(): string
    {
        return self::procurar('ffmpeg', config('services.render.ffmpeg'));
    }

    /** O ffprobe, que vem com o ffmpeg: diz o que está dentro de um vídeo. */
    public static function ffprobe(): string
    {
        $ffmpeg = config('services.render.ffmpeg');
        $ext = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';

        return self::procurar('ffprobe', $ffmpeg ? dirname($ffmpeg).'/ffprobe'.$ext : null);
    }

    private static function procurar(string $programa, ?string $configurado): string
    {
        foreach (array_filter([$configurado, "/usr/bin/{$programa}", "/usr/local/bin/{$programa}"]) as $c) {
            if (is_file($c)) {
                return $c;
            }
        }
        $r = Process::run(PHP_OS_FAMILY === 'Windows' ? ['where', $programa] : ['which', $programa]);
        $achado = trim(strtok($r->output(), "\r\n") ?: '');
        if ($r->successful() && $achado !== '') {
            return $achado;
        }

        throw new RuntimeException("Falta o {$programa} neste servidor (é o programa que trata dos vídeos).");
    }
}
