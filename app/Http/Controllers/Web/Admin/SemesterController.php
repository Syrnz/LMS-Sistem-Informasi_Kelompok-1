<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\SemesterRequest;
use App\Models\AcademicYear;
use App\Models\Semester;
use App\Services\Academic\SemesterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SemesterController extends Controller
{
    public function __construct(private readonly SemesterService $semesters) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['academic_year_id' => ['nullable', 'uuid']]);

        return view('admin.semesters.index', [
            'title' => 'Semester',
            'items' => $this->semesters->paginate($filters),
            'filters' => $filters,
            'years' => $this->years(),
        ]);
    }

    public function create(): View
    {
        return view('admin.semesters.form', ['title' => 'Tambah Semester', 'item' => null, 'years' => $this->years()]);
    }

    public function store(SemesterRequest $request): RedirectResponse
    {
        $semester = $this->semesters->create($request->validated(), $request->user());

        return redirect()->route('admin.semesters.index')->with('status', "Semester {$semester->name} berhasil dibuat.");
    }

    public function edit(Semester $semester): View
    {
        return view('admin.semesters.form', ['title' => 'Ubah Semester', 'item' => $semester, 'years' => $this->years()]);
    }

    public function update(SemesterRequest $request, Semester $semester): RedirectResponse
    {
        $this->semesters->update($semester, $request->validated(), $request->user());

        return redirect()->route('admin.semesters.index')->with('status', 'Perubahan semester disimpan.');
    }

    public function destroy(Request $request, Semester $semester): RedirectResponse
    {
        $this->semesters->delete($semester, $request->user());

        return redirect()->route('admin.semesters.index')->with('status', "Semester {$semester->name} dihapus.");
    }

    public function activate(Request $request, Semester $semester): RedirectResponse
    {
        $this->semesters->activate($semester, $request->user());

        return redirect()->route('admin.semesters.index')->with('status', "Semester {$semester->name} kini aktif.");
    }

    private function years()
    {
        return AcademicYear::query()->orderByDesc('start_date')->get(['id', 'name', 'start_date', 'end_date']);
    }
}
