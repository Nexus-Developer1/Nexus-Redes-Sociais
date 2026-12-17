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
     * Pode decidir sobre os posts neste momento (17 dez: só há administradores; quem tem acesso pode tudo). Com o portal
     * ligado, confirma-se lá: a conta local só se atualiza quando a pessoa abre o painel, e quem perdeu o acesso ou foi
     * desativado no portal não pode continuar a decidir pelos links dos emails nem a recebê-los. Se o portal não
     * responder, não pode (nunca decide sem confirmar).
     */
    public function temAcessoAgora(): bool
    {
        if (! config('portal.ligado')) {
            return true;
        }
        try {
            $pessoa = UtilizadorSuite::whereRaw('lower(email) = ?', [mb_strtolower(trim((string) $this->email))])->first();

            return $pessoa && $pessoa->ativo && $pessoa->papel !== 'cliente' && $pessoa->temAcesso();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Portal: não foi possível confirmar o acesso da conta #'.$this->id.': '.$e->getMessage());

            return false;
        }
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
