<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\UtilizadorSuite;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Com o portal ligado: quem entrou no portal (sessão partilhada da suite, guarda "web") e tem o painel atribuído lá
 * passa a ser, neste pedido, a conta local do painel com o mesmo email (criada na primeira vez). Sem sessão do portal,
 * com a conta desativada, de fora (cliente), com a palavra-passe mudada depois de entrar ou sem acesso a esta
 * aplicação, não há ninguém: o "auth" manda para o portal. Nada é gravado na sessão da suite.
 */
class EntrarPeloPortal
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('portal.ligado')) {
            return $next($request);
        }

        $pessoa = $this->pessoaDoPortal($request);
        if ($pessoa) {
            Auth::guard('painel')->setUser($this->contaLocal($pessoa));
        }

        return $next($request);
    }

    private function pessoaDoPortal(Request $request): ?UtilizadorSuite
    {
        try {
            $pessoa = Auth::guard('web')->user();
            if (! $pessoa instanceof UtilizadorSuite || ! $pessoa->ativo || $pessoa->papel === 'cliente') {
                return null;
            }
            // A sessão é de antes da última mudança da palavra-passe (como no portal e no Suporte): não serve
            if ($pessoa->password_alterada_em
                && (int) $request->session()->get('autenticado_em', 0) < $pessoa->password_alterada_em->timestamp) {
                return null;
            }

            return $pessoa->temAcesso() ? $pessoa : null;
        } catch (Throwable $e) {
            // ex.: a base da suite em baixo: ninguém entra (nunca entra alguém sem confirmar o acesso)
            Log::warning('Portal: não foi possível confirmar quem entrou: '.$e->getMessage());

            return null;
        }
    }

    /** A conta local com o mesmo email (o nome e o "administrador" vêm do portal). */
    private function contaLocal(UtilizadorSuite $pessoa): User
    {
        $email = mb_strtolower(trim((string) $pessoa->email));
        $nome = trim((string) $pessoa->nome) ?: $email;
        $papel = $pessoa->papelNoPainel(); // Administrador / Aprovador / Editor, escolhido na Gestão do portal
        $admin = $papel === 'admin';
        $local = User::where('email', $email)->first();
        if (! $local) {
            $local = new User;
            $local->forceFill(['name' => $nome, 'email' => $email, 'password' => Str::password(40), 'is_admin' => $admin, 'papel' => $papel])->save();

            return $local;
        }
        if ($local->name !== $nome || (bool) $local->is_admin !== $admin || $local->papel !== $papel) {
            $local->forceFill(['name' => $nome, 'is_admin' => $admin, 'papel' => $papel])->save();
        }

        return $local;
    }
}
