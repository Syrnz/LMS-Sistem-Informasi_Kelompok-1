<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login', ['title' => 'Masuk']);
    }

    public function store(LoginRequest $request, AuthService $auth): RedirectResponse
    {
        $user = $auth->attempt($request->string('login')->toString(), $request->string('password')->toString());
        $auth->login($user, $request->boolean('remember'), $request);

        // Akun yang wajib ganti sandi dialihkan oleh middleware EnsurePasswordIsChanged.
        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request, AuthService $auth): RedirectResponse
    {
        $auth->logout($request);

        return redirect()->route('login');
    }
}
