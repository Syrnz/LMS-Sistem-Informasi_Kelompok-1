<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\ClassSessionRequest;
use App\Http\Requests\Academic\GenerateClassSessionsRequest;
use App\Http\Requests\Academic\UpdateClassSessionStatusRequest;
use App\Models\ClassSession;
use App\Models\CourseOffering;
use App\Services\Academic\ClassSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ClassSessionController extends Controller
{
    public function __construct(private readonly ClassSessionService $sessions) {}

    public function store(ClassSessionRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $this->sessions->create($course_offering, $request->validated(), $request->user());

        return $this->backToOffering($request, $course_offering)->with('status', 'Pertemuan berhasil ditambahkan.');
    }

    public function update(
        ClassSessionRequest $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): RedirectResponse {
        $this->sessions->update($course_offering, $class_session, $request->validated(), $request->user());

        return $this->backToOffering($request, $course_offering)->with('status', 'Perubahan pertemuan berhasil disimpan.');
    }

    public function destroy(
        Request $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): RedirectResponse {
        Gate::authorize('manageSessions', $course_offering);
        $this->sessions->delete($course_offering, $class_session, $request->user());

        return $this->backToOffering($request, $course_offering)->with('status', 'Pertemuan berhasil dihapus.');
    }

    public function status(
        UpdateClassSessionStatusRequest $request,
        CourseOffering $course_offering,
        ClassSession $class_session,
    ): RedirectResponse {
        $this->sessions->changeStatus(
            $course_offering,
            $class_session,
            $request->validated('status'),
            $request->user(),
        );

        return $this->backToOffering($request, $course_offering)->with('status', 'Status pertemuan berhasil diperbarui.');
    }

    public function generate(GenerateClassSessionsRequest $request, CourseOffering $course_offering): RedirectResponse
    {
        $result = $this->sessions->generateFromSchedules($course_offering, $request->validated(), $request->user());

        return $this->backToOffering($request, $course_offering)->with(
            'status',
            "Pertemuan dari jadwal dibuat {$result['created_count']}, dilewati {$result['skipped_count']}.",
        );
    }

    private function backToOffering(Request $request, CourseOffering $offering): RedirectResponse
    {
        $route = $request->routeIs('admin.course-offerings.sessions.*')
            ? 'admin.course-offerings.show'
            : 'my-classes.show';

        return redirect()->route($route, $offering);
    }
}
