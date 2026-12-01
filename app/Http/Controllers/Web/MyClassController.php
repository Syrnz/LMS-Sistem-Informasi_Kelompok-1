<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\CourseOffering;
use App\Services\Academic\MyClassService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MyClassController extends Controller
{
    public function __construct(private readonly MyClassService $classes) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'semester' => ['nullable', Rule::in(['active', 'all'])],
            'q' => ['nullable', 'string', 'max:150'],
        ]);
        $filters['semester'] ??= 'active';

        return view('my-classes.index', [
            'title' => 'Kelas Saya',
            'items' => $this->classes->paginate($request->user(), $filters),
            'filters' => $filters,
        ]);
    }

    public function show(Request $request, CourseOffering $course_offering): View
    {
        Gate::authorize('viewMyClass', $course_offering);

        return view('my-classes.show', [
            'title' => 'Detail Kelas',
            'item' => $this->classes->detail($course_offering, $request->user()),
            'isLecturer' => $request->user()->hasRole('dosen')
                && $request->user()->lecturer !== null
                && $course_offering->offeringLecturers()->where('lecturer_id', $request->user()->lecturer->id)->exists(),
        ]);
    }
}
