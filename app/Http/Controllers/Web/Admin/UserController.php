<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\IndexUsersRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\Users\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Halaman admin (Blade). Memakai UserService yang sama dengan API /api/v1/users. */
class UserController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    public function index(IndexUsersRequest $request): View
    {
        $filters = $request->validated();
        $fixedRole = $request->route('role'); // diisi route /admin/mahasiswa dan /admin/dosen
        if ($fixedRole) {
            $filters['role'] = $fixedRole;
        }

        return view('admin.users.index', [
            'title' => 'Akun Pengguna',
            'users' => $this->users->paginate($request->user(), $filters, (int) $request->input('per_page', 15)),
            'filters' => $filters,
            'fixedRole' => $fixedRole,
            'roles' => RoleName::cases(),
            'programs' => $this->programsFor($request->user()),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', User::class);

        return view('admin.users.create', $this->formData($request->user()) + ['title' => 'Tambah Pengguna', 'user' => null]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        [$user, $temporaryPassword] = $this->users->create($request->validated(), $request->user());

        return redirect()->route('admin.users.index')
            ->with('status', "Akun {$user->name} berhasil dibuat.")
            ->with('temporary_password', $temporaryPassword)
            ->with('temporary_for', $user->email);
    }

    public function edit(Request $request, User $user): View
    {
        Gate::authorize('update', $user);

        $user->load(['roles', 'student.studyProgram', 'lecturer.studyProgram', 'studyPrograms']);

        return view('admin.users.edit', $this->formData($request->user()) + ['title' => 'Ubah Pengguna', 'user' => $user]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->users->update($user, $request->validated(), $request->user());

        return redirect()->route('admin.users.index')->with('status', 'Perubahan akun disimpan.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        $this->users->delete($user, $request->user());

        return redirect()->route('admin.users.index')->with('status', "Akun {$user->name} dihapus. Dapat dipulihkan dari filter \"Terhapus\".");
    }

    public function restore(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('restore', $user);

        $this->users->restore($user, $request->user());

        return redirect()->route('admin.users.index')->with('status', "Akun {$user->name} dipulihkan.");
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('resetPassword', $user);

        $temporary = $this->users->resetPassword($user, $request->user(), 'web');

        return redirect()->route('admin.users.index')
            ->with('status', "Kata sandi {$user->name} direset.")
            ->with('temporary_password', $temporary)
            ->with('temporary_for', $user->email);
    }

    private function formData(User $actor): array
    {
        return [
            'assignableRoles' => collect(RoleName::cases())->filter(fn (RoleName $r) => in_array($r->value, RoleName::assignableBy($actor), true))->values(),
            'programs' => $this->programsFor($actor),
            'isSuperAdmin' => $actor->hasRole('super_admin'),
        ];
    }

    private function programsFor(User $actor)
    {
        return StudyProgram::query()
            ->where('is_active', true)
            ->when(! $actor->hasRole('super_admin'), fn ($q) => $q->whereIn('id', $actor->managedStudyProgramIds()))
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }
}
