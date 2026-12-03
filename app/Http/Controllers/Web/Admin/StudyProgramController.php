<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\StudyProgramRequest;
use App\Models\StudyProgram;
use App\Services\Academic\StudyProgramService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Halaman admin Program Studi (Super Admin). Memakai StudyProgramService yang sama dengan API. */
class StudyProgramController extends Controller
{
    public function __construct(private readonly StudyProgramService $programs) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'in:0,1'],
        ]);

        return view('admin.study-programs.index', [
            'title' => 'Program Studi',
            'items' => $this->programs->paginate($filters),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('admin.study-programs.form', ['title' => 'Tambah Program Studi', 'item' => null]);
    }

    public function store(StudyProgramRequest $request): RedirectResponse
    {
        $program = $this->programs->create($request->validated(), $request->user());

        return redirect()->route('admin.study-programs.index')->with('status', "Prodi {$program->code} berhasil dibuat.");
    }

    public function edit(StudyProgram $studyProgram): View
    {
        return view('admin.study-programs.form', ['title' => 'Ubah Program Studi', 'item' => $studyProgram]);
    }

    public function update(StudyProgramRequest $request, StudyProgram $studyProgram): RedirectResponse
    {
        $this->programs->update($studyProgram, $request->validated(), $request->user());

        return redirect()->route('admin.study-programs.index')->with('status', 'Perubahan prodi disimpan.');
    }

    public function destroy(Request $request, StudyProgram $studyProgram): RedirectResponse
    {
        $this->programs->delete($studyProgram, $request->user());

        return redirect()->route('admin.study-programs.index')->with('status', "Prodi {$studyProgram->code} dihapus.");
    }
}
