<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends ApiController
{
    public function login(LoginRequest $request, AuthService $auth): JsonResponse
    {
        $user = $auth->attempt($request->string('login')->toString(), $request->string('password')->toString());
        $auth->login($user, $request->boolean('remember'), $request);

        return $this->data(UserResource::profileOf($user));
    }

    public function logout(Request $request, AuthService $auth): JsonResponse
    {
        $auth->logout($request);

        return $this->noContent();
    }
}
