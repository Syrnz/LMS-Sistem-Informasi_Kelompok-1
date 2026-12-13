<?php

namespace App\Http\Controllers\Web;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Models\StudyProgram;
use App\Services\Academic\MyClassService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Halaman "Profil Saya": hanya baca, hanya untuk pengguna yang sedang login (tanpa parameter id). */
class ProfileController extends Controller
{
    public function __construct(private readonly MyClassService $classes) {}

    public function show(Request $request): View
    {
        $user = $request->user()->loadMissing(['student.studyProgram', 'lecturer.studyProgram']);

        return view('profile.show', [
            'title' => 'Profil Saya',
            'user' => $user,
            'roleLabels' => $user->getRoleNames()
                ->map(fn (string $name): string => RoleName::tryFrom($name)?->label() ?? $name)
                ->values(),
            'student' => $user->hasRole('mahasiswa') ? $user->student : null,
            'lecturer' => $user->hasRole('dosen') ? $user->lecturer : null,
            'managedPrograms' => $user->hasAnyRole(['admin_prodi', 'kaprodi'])
                ? StudyProgram::query()
                    ->whereIn('id', $user->managedStudyProgramIds())
                    ->orderBy('code')
                    ->get(['id', 'code', 'name'])
                : collect(),
            'activeClassCount' => $user->hasAnyRole(['dosen', 'mahasiswa'])
                ? $this->classes->activeOfferings($user)->count()
                : null,
        ]);
    }
}
