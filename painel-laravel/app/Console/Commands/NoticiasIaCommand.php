<?php

namespace App\Console\Commands;

use App\Services\NoticiasIa;
use App\Services\Ia\ClienteIa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * O agente das notícias de IA: recolhe as notícias dos feeds e a IA faz o resumo (página "Notícias de IA").
 * Corre à segunda e à quinta-feira às 08:00 e, com --pedido, a cada minuto só se alguém carregou em "Recolher agora".
 * No fim, a IA traduz para português os títulos novos (--traduzir: só isso, sem recolher nem resumir).
 */
class NoticiasIaCommand extends Command
{
    protected $signature = 'ia:noticias {--pedido : Só trabalha se alguém pediu no painel ("Recolher agora")}
        {--traduzir : Só traduz as notícias que ainda estão por traduzir}';

    protected $description = 'Recolhe as notícias de IA dos feeds e faz o resumo com a IA';

    /** Pedido do botão "Recolher agora". */
    public const PEDIDO = 'noticias-ia:pedido';

    /** Enquanto o agente trabalha (a página mostra "a recolher…"). */
    public const A_TRABALHAR = 'noticias-ia:a-trabalhar';

    public function handle(NoticiasIa $agente, ClienteIa $ia): int
    {
        if ($this->option('pedido') && ! Cache::pull(self::PEDIDO)) {
            return self::SUCCESS;
        }
        $trinco = Cache::lock('ia:noticias', 15 * 60);
        if (! $trinco->get()) {
            $this->line('O agente já está a trabalhar.');

            return self::SUCCESS;
        }
        Cache::put(self::A_TRABALHAR, 1, now()->addMinutes(10));
        try {
            if ($this->option('traduzir')) {
                $ia->configurado() ? $this->traduzir($agente) : $this->line('IA não configurada (IA_CHAVE).');

                return self::SUCCESS;
            }
            $r = $agente->recolher();
            $this->info("Notícias novas: {$r['novas']}");
            foreach ($r['erros'] as $fonte => $erro) {
                $this->warn("{$fonte}: {$erro}");
            }
            if (! $ia->configurado()) {
                $this->line('IA não configurada (IA_CHAVE): notícias guardadas, sem resumo.');

                return self::SUCCESS;
            }
            try {
                $resumo = $agente->resumir();
                $this->info($resumo ? "Resumo #{$resumo->id}: {$resumo->conteudo['titulo']} ({$resumo->n_noticias} notícias)" : 'Sem notícias novas para resumir.');
            } catch (Throwable $e) {
                // ex.: limite de pedidos da IA: as notícias ficam guardadas e entram no próximo resumo
                Log::warning('Resumo das notícias de IA falhou: '.$e->getMessage());
                $this->warn('O resumo falhou: '.$e->getMessage());
            }
            Cache::forget(self::A_TRABALHAR); // a página já pode mostrar tudo; a tradução demora uns minutos
            $this->traduzir($agente);
        } finally {
            Cache::forget(self::A_TRABALHAR);
            $trinco->release();
        }

        return self::SUCCESS;
    }

    /** A tradução falhar (ex.: limite de pedidos da IA) não estraga nada: as que faltam ficam para a próxima vez. */
    private function traduzir(NoticiasIa $agente): void
    {
        try {
            $this->info('Notícias traduzidas: '.$agente->traduzirPorFazer());
        } catch (Throwable $e) {
            Log::warning('Tradução das notícias falhou: '.$e->getMessage());
            $this->warn('A tradução falhou: '.$e->getMessage());
        }
    }
}
