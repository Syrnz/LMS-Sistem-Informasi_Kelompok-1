<?php

namespace App\Services\Academic;

use App\Models\CourseOffering;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class MyClassService
{
    public function paginate(User $user, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $lecturerId = $user->hasRole('dosen') ? $user->lecturer?->id : null;
        $studentId = $user->hasRole('mahasiswa') ? $user->student?->id : null;

        $query = CourseOffering::query()
            ->with(['course.studyProgram', 'semester.academicYear'])
            ->withCount('enrollments')
            ->where(function (Builder $query) use ($lecturerId, $studentId) {
                if ($lecturerId) {
                    $query->whereHas('offeringLecturers', fn (Builder $assignments) => $assignments->where('lecturer_id', $lecturerId));
                }

                if ($studentId) {
                    $studentClasses = fn (Builder $classes) => $classes
                        ->whereIn('status', ['active', 'completed'])
                        ->whereHas('enrollments', fn (Builder $enrollments) => $enrollments
                            ->where('student_id', $studentId)
                            ->whereIn('status', ['active', 'completed']));

                    $lecturerId ? $query->orWhere($studentClasses) : $query->where($studentClasses);
                }
            });

        if (! $lecturerId && ! $studentId) {
            $query->whereRaw('1 = 0');
        }

        return $query
            ->when(($filters['semester'] ?? 'active') === 'active', fn (Builder $query) => $query->whereHas(
                'semester',
                fn (Builder $semester) => $semester->where('is_active', true),
            ))
            ->when(! empty($filters['q']), function (Builder $query) use ($filters) {
                $term = '%'.mb_strtolower(trim($filters['q'])).'%';
                $query->where(function (Builder $search) use ($term) {
                    $search->whereRaw('lower(class_code) like ?', [$term])
                        ->orWhereHas('course', fn (Builder $course) => $course
                            ->whereRaw('lower(code) like ?', [$term])
                            ->orWhereRaw('lower(name) like ?', [$term]));
                });
            })
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function detail(CourseOffering $offering, User $user): CourseOffering
    {
        $offering->load([
            'course.studyProgram',
            'semester.academicYear',
            'schedules' => fn ($query) => $query->orderBy('day_of_week')->orderBy('start_time'),
            'offeringLecturers.lecturer',
        ])->loadCount('enrollments');

        if ($this->isAssignedLecturer($offering, $user)) {
            $offering->load(['enrollments' => fn ($query) => $query
                ->with('student')
                ->orderBy('status')
                ->orderBy('enrolled_at')]);
        }

        return $offering;
    }

    private function isAssignedLecturer(CourseOffering $offering, User $user): bool
    {
        return $user->hasRole('dosen')
            && $user->lecturer !== null
            && $offering->offeringLecturers()->where('lecturer_id', $user->lecturer->id)->exists();
    }
}
