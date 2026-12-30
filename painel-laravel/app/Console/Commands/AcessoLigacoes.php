<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Acesso temporário a "Ligar redes" para quem não é administrador no portal (não muda nada no portal). */
class AcessoLigacoes extends Command
{
    protected $signature = 'ligacoes:acesso {email : O email da conta} {--dias=7 : Durante quantos dias (1 a 30)} {--tirar : Tira já o acesso}';

    protected $description = 'Dá ou tira o acesso temporário à página "Ligar redes"';

    public function handle(): int
    {
        $pessoa = User::where('email', mb_strtolower(trim((string) $this->argument('email'))))->first();
        if (! $pessoa) {
            $this->error('Não há nenhuma conta com este email no painel.');

            return self::FAILURE;
        }
        $ate = $this->option('tirar') ? null : now()->addDays(max(1, min(30, (int) $this->option('dias'))));
        $pessoa->forceFill(['ligacoes_ate' => $ate])->save();
        Log::info('Ligar redes: acesso temporário', ['conta' => $pessoa->id, 'ate' => $ate?->toDateTimeString()]);
        $this->info($ate ? "{$pessoa->name}: acesso a “Ligar redes” até {$ate->format('d/m/Y H:i')}." : "{$pessoa->name}: acesso temporário tirado.");

        return self::SUCCESS;
    }
}
