<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Support\DiaLivre;
use Illuminate\Console\Command;

/**
 * Posts por aprovar cuja hora passou (17 dez, a pedido): em vez de ficarem "Atrasado", passam para o próximo dia útil
 * livre, à mesma hora, e fica uma linha no histórico. Continuam à espera de aprovação: nada é aprovado nem publicado.
 * Avisos e eventos ficam como estão (a data faz parte do texto: mudá-la sozinha podia pô-los depois do fecho ou do evento).
 */
class ReagendarAtrasados extends Command
{
    protected $signature = 'post:reagendar';

    protected $description = 'Passa os posts por aprovar cuja hora passou para o próximo dia livre';

    public function handle(): int
    {
        $posts = Post::where('status', Post::PENDING)
            ->whereNotNull('scheduled_at')->where('scheduled_at', '<', now())
            ->orderBy('scheduled_at')->get();

        foreach ($posts as $post) {
            if (! self::podeMudar($post)) {
                continue;
            }
            $antes = $post->scheduled_at->copy();
            $novo = DiaLivre::aPartirDe($antes->copy()->setDate(now()->year, now()->month, now()->day), $post->id);
            // só se ninguém lhe mexeu entretanto (aprovado, editado ou com outra data)
            $mudou = Post::whereKey($post->id)->where('status', Post::PENDING)->where('scheduled_at', $antes)
                ->update(['scheduled_at' => $novo, 'updated_at' => now()]);
            if ($mudou !== 1) {
                continue;
            }
            $post->reviews()->create([
                'action' => 'auto_rescheduled',
                'comment' => 'A data ('.self::rotulo($antes).') passou sem aprovação: passou para '.self::rotulo($novo).'.',
            ]);
            $this->line("“{$post->title}”: ".self::rotulo($antes).' → '.self::rotulo($novo));
        }

        return self::SUCCESS;
    }

    /** Avisos e eventos não mudam de data sozinhos. */
    public static function podeMudar(Post $post): bool
    {
        return ! $post->isAviso() && ($post->design['modelo'] ?? null) !== 'evento';
    }

    private static function rotulo($d): string
    {
        return $d->locale('pt_PT')->translatedFormat('D, j M, H:i');
    }
}
