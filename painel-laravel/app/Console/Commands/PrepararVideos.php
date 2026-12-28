<?php

namespace App\Console\Commands;

use App\Models\ImagemBiblioteca;
use App\Services\VideosBiblioteca;
use Illuminate\Console\Command;

/** Converte os vídeos acabados de enviar para a biblioteca (um de cada vez, a cada minuto pelo agendador). */
class PrepararVideos extends Command
{
    protected $signature = 'biblioteca:videos';

    protected $description = 'Converte os vídeos novos da biblioteca para MP4 e faz-lhes a capa';

    public function handle(VideosBiblioteca $videos): int
    {
        $videos->limparEnvios();
        while ($video = ImagemBiblioteca::where('estado', ImagemBiblioteca::A_PREPARAR)->oldest('id')->first()) {
            $videos->preparar($video);
            $this->info("Vídeo #{$video->id}: {$video->estado}".($video->erro ? " ({$video->erro})" : ''));
        }

        return self::SUCCESS;
    }
}
