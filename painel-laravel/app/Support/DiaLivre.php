<?php

namespace App\Support;

use App\Http\Controllers\CalendarioController;
use App\Models\Post;
use Illuminate\Support\Carbon;

/**
 * Próximo dia útil sem outro post (17 dez, "posts atrasados"): os posts pedidos sem data juntavam-se todos no mesmo
 * dia e hora, e os que ninguém aprovava a tempo ficavam "Atrasado". Dia livre = segunda a sexta, sem feriado e sem
 * outro post marcado (os avisos não contam: são extra, como no calendário automático).
 */
class DiaLivre
{
    /** Quantos dias para a frente se procura; depois disso fica o primeiro dia útil (melhor do que nenhum). */
    private const MAXIMO_DIAS = 90;

    /** O próprio dia de $desde, se estiver livre, ou o seguinte que esteja; a hora de $desde mantém-se. */
    public static function aPartirDe(Carbon $desde, ?int $ignorar = null): Carbon
    {
        $d = $desde->copy();
        // nunca no passado nem a menos de uma hora (senão ficava logo "Atrasado")
        while ($d->lt(now()->addHour())) {
            $d->addDay();
        }
        $ocupados = self::diasOcupados($d, $ignorar);
        $primeiroUtil = null;
        for ($i = 0; $i < self::MAXIMO_DIAS; $i++, $d->addDay()) {
            if (! self::util($d)) {
                continue;
            }
            $primeiroUtil ??= $d->copy();
            if (! isset($ocupados[$d->toDateString()])) {
                return $d;
            }
        }

        return $primeiroUtil ?? $desde->copy();
    }

    public static function util(Carbon $d): bool
    {
        return ! $d->isWeekend() && ! isset(CalendarioController::feriados($d->year)[$d->toDateString()]);
    }

    /** Dias (AAAA-MM-DD) que já têm um post, a partir de $desde. */
    private static function diasOcupados(Carbon $desde, ?int $ignorar): array
    {
        $dias = [];
        $posts = Post::where('status', '!=', Post::REJECTED)
            ->whereBetween('scheduled_at', [$desde->copy()->startOfDay(), $desde->copy()->addDays(self::MAXIMO_DIAS + 1)])
            ->when($ignorar, fn ($q) => $q->whereKeyNot($ignorar))
            ->get(['id', 'title', 'source', 'design', 'scheduled_at']);
        foreach ($posts as $p) {
            if (! $p->isAviso()) {
                $dias[$p->scheduled_at->toDateString()] = true;
            }
        }

        return $dias;
    }
}
