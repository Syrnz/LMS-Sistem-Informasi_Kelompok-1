<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Users\IndexUsersRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Users\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserController extends ApiController
{
    public function __construct(private readonly UserService $users) {}

    public function index(IndexUsersRequest $request): JsonResponse
    {
        $page = $this->users->paginate($request->user(), $request->validated(), (int) $request->input('per_page', 15));

        return $this->data(UserResource::collection($page)->resolve(), meta: [
            'current_page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        [$user, $temporaryPassword] = $this->users->create($request->validated(), $request->user());

        return $this->created(UserResource::profileOf($user), ['temporary_password' => $temporaryPassword]);
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return $this->data(UserResource::profileOf($user));
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $user = $this->users->update($user, $request->validated(), $request->user());

        return $this->data(UserResource::profileOf($user));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        Gate::authorize('delete', $user);

        $this->users->delete($user, $request->user());

        return $this->noContent();
    }

    public function restore(Request $request, User $user): JsonResponse
    {
        Gate::authorize('restore', $user);

        return $this->data(UserResource::profileOf($this->users->restore($user, $request->user())));
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        Gate::authorize('resetPassword', $user);

        $temporary = $this->users->resetPassword($user, $request->user(), 'api');

        return $this->data(UserResource::profileOf($user->refresh()), meta: ['temporary_password' => $temporary]);
    }
}
