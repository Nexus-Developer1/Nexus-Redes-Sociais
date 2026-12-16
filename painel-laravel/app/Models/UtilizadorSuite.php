<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Auth\Authenticatable as PodeAutenticar;
use Illuminate\Support\Facades\DB;

/**
 * Uma pessoa da suite NEXUS (tabela `utilizadores` da base da Nexus Infra, partilhada com o portal e as outras
 * aplicações). O painel só a lê: as contas e os acessos geram-se no portal. Quem entra pelo portal fica ligado à conta
 * local do painel com o mesmo email (App\Http\Middleware\EntrarPeloPortal), porque os posts, o histórico e as
 * decisões estão ligados às contas locais.
 */
class UtilizadorSuite extends Model implements Authenticatable
{
    use PodeAutenticar;

    protected $table = 'utilizadores';

    protected $hidden = ['password', 'remember_token'];

    /** As únicas colunas que o painel lê (a conta da base só tem acesso a estas: nunca às palavras-passe). */
    public const COLUNAS = ['id', 'nome', 'email', 'papel', 'ativo', 'password_alterada_em', 'remember_token'];

    protected static function booted(): void
    {
        static::addGlobalScope('colunas', function ($consulta) {
            $consulta->select(array_map(fn ($c) => 'utilizadores.'.$c, self::COLUNAS));
        });
    }

    public function getConnectionName(): ?string
    {
        return config('portal.ligacao');
    }

    protected function casts(): array
    {
        return ['ativo' => 'boolean', 'password_alterada_em' => 'datetime'];
    }

    /** Tem o painel atribuído no portal (e a aplicação está ativa lá). */
    public function temAcesso(): bool
    {
        return $this->acesso() !== null;
    }

    /** O acesso a este painel no portal (com o papel escolhido na Gestão), ou null. */
    public function acesso(): ?object
    {
        return DB::connection(config('portal.ligacao'))->table('acessos')
            ->join('aplicacoes', 'aplicacoes.id', '=', 'acessos.aplicacao_id')
            ->where('aplicacoes.chave', config('portal.chave'))
            ->where('aplicacoes.activa', true)
            ->where('acessos.utilizador_id', $this->id)
            ->first(['acessos.papel']);
    }

    /**
     * Papel neste painel: o administrador da suite é admin; os outros, o papel do acesso (Administrador, Aprovador ou
     * Editor, na Gestão do portal). Acessos sem papel (os de antes de 16 dez) contam como aprovador.
     */
    public function papelNoPainel(): string
    {
        if ($this->ehAdmin()) {
            return 'admin';
        }
        $papel = $this->acesso()?->papel;

        return isset(\App\Models\User::PAPEIS[$papel]) ? $papel : 'aprovador';
    }

    /** Administrador da suite: pode gerir os acessos na Gestão do portal. */
    public function ehAdmin(): bool
    {
        return $this->papel === 'admin';
    }
}
