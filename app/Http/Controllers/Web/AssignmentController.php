<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learning\AssignmentRequest;
use App\Models\Assignment;
use App\Models\CourseOffering;
use App\Services\Learning\AssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AssignmentController extends Controller
{
    public function __construct(private readonly AssignmentService $assignments) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        abort_unless($request->user()->hasAnyRole(['dosen', 'mahasiswa']), 403);

        $items = $request->user()->hasRole('mahasiswa')
            ? $this->assignments->paginateForStudent($filters, $request->user(), (int) ($filters['per_page'] ?? 20))
            : $this->assignments->paginateNeedingGrading($filters, $request->user(), (int) ($filters['per_page'] ?? 20));

        return view('assignments.index', [
            'title' => 'Tugas',
            'items' => $items,
            'isStudent' => $request->user()->hasRole('mahasiswa'),
        ]);
    }

    public function store(AssignmentRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $this->assignments->create($course_offering, $request->validated(), $request->user());

        return back()->with('status', 'Tugas berhasil disimpan sebagai draf.');
    }

    public function update(AssignmentRequest $request, CourseOffering $course_offering, Assignment $assignment): RedirectResponse
    {
        abort_unless($assignment->section?->course_offering_id === $course_offering->id, 404);
        $this->assignments->update($assignment, $request->validated(), $request->user());

        return back()->with('status', 'Perubahan tugas berhasil disimpan.');
    }

    public function destroy(Request $request, CourseOffering $course_offering, Assignment $assignment): RedirectResponse
    {
        abort_unless($assignment->section?->course_offering_id === $course_offering->id, 404);
        $result = $this->assignments->delete($assignment, $request->user());

        return back()->with('status', $result === null
            ? 'Tugas berhasil dihapus.'
            : 'Tugas memiliki pengumpulan dan telah ditutup agar riwayat tetap tersimpan.');
    }

    public function publish(Request $request, CourseOffering $course_offering, Assignment $assignment): RedirectResponse
    {
        abort_unless($assignment->section?->course_offering_id === $course_offering->id, 404);
        $this->assignments->publish($assignment, $request->user());

        return back()->with('status', 'Tugas berhasil diterbitkan.');
    }

    public function unpublish(Request $request, CourseOffering $course_offering, Assignment $assignment): RedirectResponse
    {
        abort_unless($assignment->section?->course_offering_id === $course_offering->id, 404);
        $assignment = $this->assignments->unpublish($assignment, $request->user());

        return back()->with('status', $assignment->status === 'closed'
            ? 'Tugas ditutup karena sudah memiliki pengumpulan.'
            : 'Tugas ditarik dan disimpan sebagai draf.');
    }
}
