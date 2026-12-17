<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Papéis no painel (16 dez). Com o portal ligado vêm da Gestão do portal; sem ele, da página Utilizadores.
     * Sem papel (contas antigas) conta como aprovador: até aqui todos aprovavam.
     */
    public const PAPEIS = [
        'admin' => 'Administrador',
        'aprovador' => 'Aprovador',
        'editor' => 'Editor',
    ];

    /** Aprova, rejeita, pede alterações, desfaz, elimina e gere os parceiros. O editor não. */
    public function podeAprovar(): bool
    {
        return $this->is_admin || $this->papel !== 'editor';
    }

    /**
     * Pode aprovar neste momento. Com o portal ligado, confirma-se lá: o papel da conta local só se atualiza quando a
     * pessoa abre o painel, e quem passou a editor, perdeu o acesso ou foi desativado no portal não pode continuar a
     * decidir pelos links dos emails nem a recebê-los. Se o portal não responder, não pode (nunca decide sem confirmar).
     */
    public function podeAprovarAgora(): bool
    {
        if (! config('portal.ligado')) {
            return $this->podeAprovar();
        }
        try {
            $pessoa = UtilizadorSuite::whereRaw('lower(email) = ?', [mb_strtolower(trim((string) $this->email))])->first();
            if (! $pessoa || ! $pessoa->ativo || $pessoa->papel === 'cliente' || ! $pessoa->temAcesso()) {
                return false;
            }

            return $pessoa->papelNoPainel() !== 'editor';
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Portal: não foi possível confirmar o papel da conta #'.$this->id.': '.$e->getMessage());

            return false;
        }
    }

    /** Quem recebe os pedidos de aprovação (emails e lembretes). */
    public function scopeAprovadores($query)
    {
        return $query->where(fn ($q) => $q->where('is_admin', true)->orWhereNull('papel')->orWhere('papel', '!=', 'editor'));
    }

    public function nomePapel(): string
    {
        return self::PAPEIS[$this->is_admin ? 'admin' : ($this->papel ?? 'aprovador')] ?? 'Aprovador';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
        ];
    }
}
