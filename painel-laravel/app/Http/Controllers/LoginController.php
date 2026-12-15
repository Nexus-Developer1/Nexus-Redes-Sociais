<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    /** Com o portal ligado, o login é o do portal (config/portal.php). */
    public function show(): View|RedirectResponse
    {
        return config('portal.ligado') ? redirect()->away(config('portal.url')) : view('login');
    }

    public function login(Request $request): RedirectResponse
    {
        if (config('portal.ligado')) {
            return redirect()->away(config('portal.url'));
        }

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Email ou palavra-passe errados.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('painel'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
