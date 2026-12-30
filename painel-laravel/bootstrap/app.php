<?php

use App\Http\Middleware\EntrarPeloPortal;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Com o portal ligado, quem entrou no portal (e tem acesso a esta aplicação) é quem usa o painel;
        // sem sessão vai-se ao portal fazer o login (config/portal.php).
        $middleware->web(append: [EntrarPeloPortal::class]);
        // tem de correr antes do "auth" (senão o "auth" manda para o portal sem saber quem entrou)
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EntrarPeloPortal::class,
        );
        $middleware->redirectGuestsTo(fn () => config('portal.ligado') ? config('portal.url') : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->dontFlash(['app_segredo']); // o segredo da app da Meta nunca fica na sessão

        // 419 = a página esteve aberta tempo demais e o formulário já não é válido.
        // Em vez da página "Page Expired", volta atrás com o texto escrito e um aviso.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null;
            }
            if (! $request->user()) {
                return redirect()->route('login')
                    ->with('erro', 'A sessão expirou. Entre outra vez e repita o que estava a fazer.');
            }

            // Nenhuma palavra-passe fica guardada na sessão (formulário de login e de mudar a palavra-passe).
            return back()->withInput($request->except('_token', 'password', 'password_confirmation', 'current_password', 'app_segredo'))
                ->with('erro', 'A página esteve aberta muito tempo. Confirme e envie outra vez.');
        });
    })->create();
