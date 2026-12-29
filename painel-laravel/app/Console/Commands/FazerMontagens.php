<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Services\MontagemVideo;
use Illuminate\Console\Command;

/** Faz os vídeos dos posts em montagem (um de cada vez, a cada minuto pelo agendador). Nunca aprova nem publica. */
class FazerMontagens extends Command
{
    protected $signature = 'post:montagens';

    protected $description = 'Faz os vídeos dos posts em montagem que foram guardados no editor';

    /** Ao fim destes minutos não começa outro vídeo (fica para a volta seguinte), para acabar antes do limite do agendador. */
    private const MINUTOS = 45;

    public function handle(MontagemVideo $montagens): int
    {
        $fim = now()->addMinutes(self::MINUTOS);
        while (now()->lt($fim) && $post = Post::where('montagem_estado', Post::MONTAGEM_A_FAZER)
            ->whereNotIn('status', [Post::APPROVED, Post::PUBLISHED])->oldest('updated_at')->first()) {
            $montagens->fazer($post);
            $this->info("#{$post->id} {$post->title}: {$post->montagem_estado}".($post->montagem_erro ? " ({$post->montagem_erro})" : ''));
        }

        return self::SUCCESS;
    }
}
