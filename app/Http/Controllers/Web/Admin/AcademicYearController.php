<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\AcademicYearRequest;
use App\Models\AcademicYear;
use App\Services\Academic\AcademicYearService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AcademicYearController extends Controller
{
    public function __construct(private readonly AcademicYearService $years) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:50']]);

        return view('admin.academic-years.index', [
            'title' => 'Tahun Akademik',
            'items' => $this->years->paginate($filters),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        return view('admin.academic-years.form', ['title' => 'Tambah Tahun Akademik', 'item' => null]);
    }

    public function store(AcademicYearRequest $request): RedirectResponse
    {
        $year = $this->years->create($request->validated(), $request->user());

        return redirect()->route('admin.academic-years.index')->with('status', "Tahun akademik {$year->name} berhasil dibuat.");
    }

    public function edit(AcademicYear $academicYear): View
    {
        return view('admin.academic-years.form', ['title' => 'Ubah Tahun Akademik', 'item' => $academicYear]);
    }

    public function update(AcademicYearRequest $request, AcademicYear $academicYear): RedirectResponse
    {
        $this->years->update($academicYear, $request->validated(), $request->user());

        return redirect()->route('admin.academic-years.index')->with('status', 'Perubahan tahun akademik disimpan.');
    }

    public function destroy(Request $request, AcademicYear $academicYear): RedirectResponse
    {
        $this->years->delete($academicYear, $request->user());

        return redirect()->route('admin.academic-years.index')->with('status', "Tahun akademik {$academicYear->name} dihapus.");
    }

    public function activate(Request $request, AcademicYear $academicYear): RedirectResponse
    {
        $this->years->activate($academicYear, $request->user());

        return redirect()->route('admin.academic-years.index')->with('status', "Tahun akademik {$academicYear->name} kini aktif.");
    }
}
