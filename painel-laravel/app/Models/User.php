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
