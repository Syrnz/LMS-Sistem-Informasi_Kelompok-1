<?php

namespace App\Services\Academic;

use App\Models\CourseOffering;
use App\Models\LearningMaterial;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class MyClassService
{
    /**
     * Definisi "kelas saya": dosen = kelas yang diampu; mahasiswa = kelas aktif/selesai dengan
     * enrollment aktif/selesai. Dipakai bersama halaman Kelas Saya, Profil, Presensi, dan Diskusi.
     *
     * @param  Builder<CourseOffering>  $query
     * @return Builder<CourseOffering>
     */
    public function restrictToUser(Builder $query, User $user): Builder
    {
        $lecturerId = $user->hasRole('dosen') ? $user->lecturer?->id : null;
        $studentId = $user->hasRole('mahasiswa') ? $user->student?->id : null;

        $query->where(function (Builder $query) use ($lecturerId, $studentId) {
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

        return $query;
    }

    /** @return Builder<CourseOffering> Kelas berstatus aktif milik pengguna. */
    public function activeOfferings(User $user): Builder
    {
        return $this->restrictToUser(CourseOffering::query()->where('status', 'active'), $user);
    }

    public function paginate(User $user, array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $query = CourseOffering::query()
            ->with(['course.studyProgram', 'semester.academicYear'])
            ->withCount('enrollments')
            ->withCount([
                'sections as published_sections_count' => fn (Builder $sections) => $sections
                    ->where('is_published', true),
            ])
            ->addSelect([
                'published_materials_count' => LearningMaterial::query()
                    ->selectRaw('count(learning_materials.id)')
                    ->join('course_sections', 'course_sections.id', '=', 'learning_materials.course_section_id')
                    ->whereColumn('course_sections.course_offering_id', 'course_offerings.id')
                    ->whereNull('course_sections.deleted_at')
                    ->where('course_sections.is_published', true)
                    ->where('learning_materials.status', 'published'),
            ]);

        $this->restrictToUser($query, $user);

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
