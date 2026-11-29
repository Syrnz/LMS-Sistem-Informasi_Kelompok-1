<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\AuthService;
use Illuminate\Http\JsonResponse;

class ChangePasswordController extends ApiController
{
    public function __invoke(ChangePasswordRequest $request, AuthService $auth): JsonResponse
    {
        $auth->changePassword($request->user(), $request->string('password')->toString());

        return $this->data(UserResource::profileOf($request->user()->refresh()));
    }
}
