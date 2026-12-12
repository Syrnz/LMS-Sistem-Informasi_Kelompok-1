<?php

namespace App\Policies;

use App\Models\CourseOffering;
use App\Models\User;
use App\Services\Academic\AcademicScopeService;
use Illuminate\Auth\Access\AuthorizationException;

class CourseOfferingPolicy
{
    public function __construct(private readonly AcademicScopeService $scope) {}

    public function viewMyClass(User $user, CourseOffering $offering): bool
    {
        if ($user->hasRole('dosen') && $user->lecturer
            && $offering->offeringLecturers()->where('lecturer_id', $user->lecturer->id)->exists()) {
            return true;
        }

        return $user->hasRole('mahasiswa')
            && $user->student !== null
            && $offering->status === 'active'
            && $offering->enrollments()
                ->where('student_id', $user->student->id)
                ->where('status', 'active')
                ->exists();
    }

    public function viewOwnAttendanceReport(User $user, CourseOffering $offering): bool
    {
        return $user->hasRole('mahasiswa')
            && $user->student !== null
            && in_array($offering->status, ['active', 'completed'], true)
            && $offering->enrollments()
                ->where('student_id', $user->student->id)
                ->whereIn('status', ['active', 'completed'])
                ->exists();
    }

    public function manageContent(User $user, CourseOffering $offering): bool
    {
        if (in_array($offering->status, ['completed', 'cancelled'], true)) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            try {
                $this->scope->assertOfferingAccess($user, $offering);

                return true;
            } catch (AuthorizationException) {
                return false;
            }
        }

        return $user->hasRole('dosen')
            && $user->lecturer !== null
            && $offering->offeringLecturers()
                ->where('lecturer_id', $user->lecturer->id)
                ->whereIn('teaching_role', ['coordinator', 'lecturer'])
                ->exists();
    }

    public function manageSessions(User $user, CourseOffering $offering): bool
    {
        if (in_array($offering->status, ['completed', 'cancelled'], true)) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            try {
                $this->scope->assertOfferingAccess($user, $offering);

                return true;
            } catch (AuthorizationException) {
                return false;
            }
        }

        return $this->isAssignedLecturer($user, $offering, ['coordinator', 'lecturer']);
    }

    public function manageAssignments(User $user, CourseOffering $offering): bool
    {
        if (in_array($offering->status, ['completed', 'cancelled'], true)) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            try {
                $this->scope->assertOfferingAccess($user, $offering);

                return true;
            } catch (AuthorizationException) {
                return false;
            }
        }

        return $this->isAssignedLecturer($user, $offering, ['coordinator', 'lecturer']);
    }

    public function manageQuizzes(User $user, CourseOffering $offering): bool
    {
        return $this->manageContent($user, $offering);
    }

    /** Mahasiswa boleh memulai/mengerjakan kuis pada kelas aktif dengan enrollment aktif. */
    public function attemptQuiz(User $user, CourseOffering $offering): bool
    {
        return $user->hasRole('mahasiswa')
            && $user->student !== null
            && $offering->status === 'active'
            && $offering->enrollments()
                ->where('student_id', $user->student->id)
                ->where('status', 'active')
                ->exists();
    }

    /** Mahasiswa boleh melihat riwayat percobaan pada kelas aktif/completed (baca-saja). */
    public function viewQuizAttempt(User $user, CourseOffering $offering): bool
    {
        return $user->hasRole('mahasiswa')
            && $user->student !== null
            && in_array($offering->status, ['active', 'completed'], true)
            && $offering->enrollments()
                ->where('student_id', $user->student->id)
                ->whereIn('status', ['active', 'completed'])
                ->exists();
    }

    public function viewAssignments(User $user, CourseOffering $offering): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            try {
                $this->scope->assertOfferingAccess($user, $offering);

                return true;
            } catch (AuthorizationException) {
                return false;
            }
        }

        if ($this->isAssignedLecturer($user, $offering)) {
            return true;
        }

        return $user->hasRole('mahasiswa')
            && $user->student !== null
            && in_array($offering->status, ['active', 'completed'], true)
            && $offering->enrollments()
                ->where('student_id', $user->student->id)
                ->whereIn('status', ['active', 'completed'])
                ->exists();
    }

    public function viewQuizzes(User $user, CourseOffering $offering): bool
    {
        return $this->viewAssignments($user, $offering);
    }

    public function viewSubmissions(User $user, CourseOffering $offering): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            try {
                $this->scope->assertOfferingAccess($user, $offering);

                return true;
            } catch (AuthorizationException) {
                return false;
            }
        }

        return $this->isAssignedLecturer($user, $offering);
    }

    public function manageGrading(User $user, CourseOffering $offering): bool
    {
        if ($offering->status === 'draft') {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            try {
                $this->scope->assertOfferingAccess($user, $offering);

                return true;
            } catch (AuthorizationException) {
                return false;
            }
        }

        return $this->isAssignedLecturer($user, $offering, ['coordinator', 'lecturer']);
    }

    /**
     * Publikasi/cabut publikasi nilai akhir: kelas bukan draf dan hanya koordinator,
     * Super Admin, atau Admin Prodi dalam cakupannya.
     */
    public function publishGrades(User $user, CourseOffering $offering): bool
    {
        if ($offering->status === 'draft') {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            try {
                $this->scope->assertOfferingAccess($user, $offering);

                return true;
            } catch (AuthorizationException) {
                return false;
            }
        }

        return $this->isAssignedLecturer($user, $offering, ['coordinator']);
    }

    public function viewDiscussions(User $user, CourseOffering $offering): bool
    {
        if ($offering->status === 'draft') {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            try {
                $this->scope->assertOfferingAccess($user, $offering);

                return true;
            } catch (AuthorizationException) {
                return false;
            }
        }

        if ($this->isAssignedLecturer($user, $offering)) {
            return true;
        }

        return $user->hasRole('mahasiswa')
            && $user->student !== null
            && in_array($offering->status, ['active', 'completed', 'cancelled'], true)
            && $offering->enrollments()
                ->where('student_id', $user->student->id)
                ->whereIn('status', ['active', 'completed'])
                ->exists();
    }

    public function postDiscussion(User $user, CourseOffering $offering): bool
    {
        if ($offering->status !== 'active') {
            return false;
        }

        if ($user->hasRole('super_admin') || $user->hasRole('admin_prodi')) {
            return false;
        }

        if ($this->isAssignedLecturer($user, $offering)) {
            return true;
        }

        return $user->hasRole('mahasiswa')
            && $user->student !== null
            && $offering->enrollments()
                ->where('student_id', $user->student->id)
                ->whereIn('status', ['active', 'completed'])
                ->exists();
    }

    public function moderateDiscussions(User $user, CourseOffering $offering): bool
    {
        if ($offering->status === 'draft') {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            try {
                $this->scope->assertOfferingAccess($user, $offering);

                return true;
            } catch (AuthorizationException) {
                return false;
            }
        }

        return $this->isAssignedLecturer($user, $offering, ['coordinator', 'lecturer']);
    }

    public function viewAssignmentReport(User $user, CourseOffering $offering): bool
    {
        return $this->viewSubmissions($user, $offering);
    }

    public function viewAttendanceReport(User $user, CourseOffering $offering): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            try {
                $this->scope->assertOfferingAccess($user, $offering);

                return true;
            } catch (AuthorizationException) {
                return false;
            }
        }

        return $this->isAssignedLecturer($user, $offering, ['coordinator', 'lecturer']);
    }

    public function viewSessions(User $user, CourseOffering $offering): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            try {
                $this->scope->assertOfferingAccess($user, $offering);

                return true;
            } catch (AuthorizationException) {
                return false;
            }
        }

        if ($this->isAssignedLecturer($user, $offering)) {
            return true;
        }

        return $this->viewMyClass($user, $offering);
    }

    public function viewContent(User $user, CourseOffering $offering): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            try {
                $this->scope->assertOfferingAccess($user, $offering);

                return true;
            } catch (AuthorizationException) {
                return false;
            }
        }

        if ($user->hasRole('dosen') && $user->lecturer
            && $offering->offeringLecturers()->where('lecturer_id', $user->lecturer->id)->exists()) {
            return true;
        }

        return $this->viewMyClass($user, $offering);
    }

    public function viewDraftContent(User $user, CourseOffering $offering): bool
    {
        if ($user->can('manageContent', $offering) || $user->hasRole('super_admin')) {
            return true;
        }

        if ($user->hasRole('admin_prodi')) {
            return $user->can('viewContent', $offering);
        }

        return $user->hasRole('dosen')
            && $user->lecturer !== null
            && $offering->offeringLecturers()
                ->where('lecturer_id', $user->lecturer->id)
                ->whereIn('teaching_role', ['coordinator', 'lecturer'])
                ->exists();
    }

    /** @param array<int, string>|null $roles */
    private function isAssignedLecturer(User $user, CourseOffering $offering, ?array $roles = null): bool
    {
        if (! $user->hasRole('dosen') || $user->lecturer === null) {
            return false;
        }

        $assignments = $offering->offeringLecturers();

        if ($offering->relationLoaded('offeringLecturers')) {
            return $offering->offeringLecturers->contains(fn ($assignment) => $assignment->lecturer_id === $user->lecturer->id
                && ($roles === null || in_array($assignment->teaching_role, $roles, true)));
        }

        return $assignments
            ->where('lecturer_id', $user->lecturer->id)
            ->when($roles, fn ($query) => $query->whereIn('teaching_role', $roles))
            ->exists();
    }
}
