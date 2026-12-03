<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learning\CourseSectionRequest;
use App\Http\Requests\Learning\ReorderCourseSectionsRequest;
use App\Models\CourseOffering;
use App\Models\CourseSection;
use App\Services\Learning\CourseSectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CourseSectionController extends Controller
{
    public function __construct(private readonly CourseSectionService $sections) {}

    public function store(CourseSectionRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $this->sections->create($course_offering, $request->validated(), $request->user());

        return back()->with('status', 'Bagian kelas berhasil ditambahkan.');
    }

    public function update(
        CourseSectionRequest $request,
        CourseOffering $course_offering,
        CourseSection $section,
    ): RedirectResponse {
        $this->sections->update($course_offering, $section, $request->validated(), $request->user());

        return back()->with('status', 'Bagian kelas berhasil diperbarui.');
    }

    public function destroy(Request $request, CourseOffering $course_offering, CourseSection $section): RedirectResponse
    {
        Gate::authorize('manageContent', $course_offering);
        $this->sections->delete($course_offering, $section, $request->user());

        return back()->with('status', 'Bagian kelas berhasil dihapus.');
    }

    public function reorder(ReorderCourseSectionsRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $this->sections->reorder($course_offering, $request->validated('ordered_ids'), $request->user());

        return back()->with('status', 'Urutan bagian kelas berhasil diperbarui.');
    }
}
