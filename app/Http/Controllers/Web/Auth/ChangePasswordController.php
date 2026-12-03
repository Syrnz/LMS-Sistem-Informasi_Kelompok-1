<?php

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Services\Auth\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ChangePasswordController extends Controller
{
    public function edit(): View
    {
        return view('auth.change-password', ['title' => 'Ganti Kata Sandi']);
    }

    public function update(ChangePasswordRequest $request, AuthService $auth): RedirectResponse
    {
        $auth->changePassword($request->user(), $request->string('password')->toString());

        return redirect()->route('dashboard')->with('status', 'Kata sandi berhasil diganti.');
    }
}
