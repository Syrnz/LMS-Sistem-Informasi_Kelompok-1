<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\CourseRequest;
use App\Models\Course;
use App\Services\Academic\CourseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CourseController extends Controller
{
    public function __construct(private readonly CourseService $courses) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'study_program_id' => ['nullable', 'uuid', Rule::exists('study_programs', 'id')],
        ]);

        return view('admin.courses.index', [
            'title' => 'Mata Kuliah',
            'items' => $this->courses->paginate($filters, $request->user()),
            'filters' => $filters,
            'programs' => $this->courses->studyPrograms($request->user()),
        ]);
    }

    public function create(Request $request): View
    {
        return view('admin.courses.form', [
            'title' => 'Tambah Mata Kuliah',
            'item' => null,
            'programs' => $this->courses->studyPrograms($request->user()),
        ]);
    }

    public function store(CourseRequest $request): RedirectResponse
    {
        $course = $this->courses->create($request->validated(), $request->user());

        return redirect()->route('admin.courses.index')->with('status', "Mata kuliah {$course->code} berhasil dibuat.");
    }

    public function edit(Request $request, Course $course): View
    {
        $this->courses->ensureAccess($course, $request->user());

        return view('admin.courses.form', [
            'title' => 'Ubah Mata Kuliah',
            'item' => $course,
            'programs' => $this->courses->studyPrograms($request->user()),
        ]);
    }

    public function update(CourseRequest $request, Course $course): RedirectResponse
    {
        $this->courses->update($course, $request->validated(), $request->user());

        return redirect()->route('admin.courses.index')->with('status', 'Perubahan mata kuliah disimpan.');
    }

    public function destroy(Request $request, Course $course): RedirectResponse
    {
        $this->courses->delete($course, $request->user());

        return redirect()->route('admin.courses.index')->with('status', "Mata kuliah {$course->code} dihapus.");
    }
}
