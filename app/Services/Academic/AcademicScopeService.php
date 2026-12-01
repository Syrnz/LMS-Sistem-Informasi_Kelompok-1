<?php

namespace App\Services\Academic;

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

class AcademicScopeService
{
    /** @return array<int, string> */
    public function studyProgramIds(User $user): array
    {
        return $user->managedStudyProgramIds();
    }

    public function constrainCourses(Builder $query, User $user): Builder
    {
        if ($user->hasRole('super_admin')) {
            return $query;
        }

        if (! $user->hasRole('admin_prodi')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('study_program_id', $this->studyProgramIds($user));
    }

    public function constrainOfferings(Builder $query, User $user): Builder
    {
        if ($user->hasRole('super_admin')) {
            return $query;
        }

        return $query->whereHas('course', fn (Builder $courses) => $this->constrainCourses($courses, $user));
    }

    public function assertStudyProgramAccess(User $user, string $studyProgramId): void
    {
        if ($user->hasRole('super_admin')) {
            return;
        }

        if (! $user->hasRole('admin_prodi') || ! in_array($studyProgramId, $this->studyProgramIds($user), true)) {
            throw new AuthorizationException('Anda tidak memiliki akses ke program studi ini.');
        }
    }

    public function assertCourseAccess(User $user, Course $course): void
    {
        $this->assertStudyProgramAccess($user, $course->study_program_id);
    }

    public function assertOfferingAccess(User $user, CourseOffering $offering): void
    {
        $this->assertCourseAccess($user, $offering->course()->firstOrFail());
    }

    public function assertLecturerAccess(User $user, string $studyProgramId): void
    {
        $this->assertStudyProgramAccess($user, $studyProgramId);
    }
}
