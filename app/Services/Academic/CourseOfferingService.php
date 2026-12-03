<?php

namespace App\Services\Academic;

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Lecturer;
use App\Models\OfferingLecturer;
use App\Models\Semester;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CourseOfferingService
{
    private const FIELDS = ['course_id', 'semester_id', 'class_code', 'capacity', 'delivery_mode', 'status'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AcademicScopeService $scope,
    ) {}

    public function paginate(array $filters, User $actor, int $perPage = 15): LengthAwarePaginator
    {
        $query = $this->scope->constrainOfferings(CourseOffering::query(), $actor)
            ->with(['course.studyProgram', 'semester.academicYear'])
            ->withCount(['offeringLecturers', 'enrollments']);

        if (! empty($filters['course_id'])) {
            $course = Course::findOrFail($filters['course_id']);
            $this->scope->assertCourseAccess($actor, $course);
            $query->where('course_id', $course->id);
        }

        return $query
            ->when(! empty($filters['semester_id']), fn ($q) => $q->where('semester_id', $filters['semester_id']))
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function courses(User $actor)
    {
        return $this->scope->constrainCourses(Course::query(), $actor)
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'study_program_id', 'code', 'name', 'credits']);
    }

    public function semesters()
    {
        return Semester::query()
            ->with('academicYear:id,name')
            ->orderByDesc('start_date')
            ->get(['id', 'academic_year_id', 'name', 'start_date', 'end_date']);
    }

    public function lecturers(User $actor)
    {
        return Lecturer::query()
            ->where('status', 'active')
            ->when(! $actor->hasRole('super_admin'), fn ($query) => $query->whereIn('study_program_id', $this->scope->studyProgramIds($actor)))
            ->orderBy('full_name')
            ->get(['id', 'study_program_id', 'nidn', 'full_name']);
    }

    public function create(array $data, User $actor): CourseOffering
    {
        return DB::transaction(function () use ($data, $actor) {
            $course = Course::query()->lockForUpdate()->findOrFail($data['course_id']);
            $this->scope->assertCourseAccess($actor, $course);
            Semester::findOrFail($data['semester_id']);

            $offering = CourseOffering::create(Arr::only($data, self::FIELDS) + [
                'delivery_mode' => 'offline',
                'status' => 'draft',
            ]);
            $this->audit->log('course_offering.created', 'academic', $offering, null, $this->snapshot($offering), $actor->id);

            return $offering;
        });
    }

    public function update(CourseOffering $offering, array $data, User $actor): CourseOffering
    {
        return DB::transaction(function () use ($offering, $data, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $this->scope->assertOfferingAccess($actor, $offering);
            $old = $this->snapshot($offering);

            $courseId = $data['course_id'] ?? $offering->course_id;
            $semesterId = $data['semester_id'] ?? $offering->semester_id;
            $classCode = $data['class_code'] ?? $offering->class_code;
            $identityChanged = $courseId !== $offering->course_id
                || $semesterId !== $offering->semester_id
                || $classCode !== $offering->class_code;

            if ($identityChanged && $this->hasIdentityDependencies($offering)) {
                throw ValidationException::withMessages([
                    'class_code' => 'Mata kuliah, semester, dan kode kelas tidak dapat diubah setelah kelas memiliki data perkuliahan terkait.',
                ]);
            }

            $course = Course::query()->lockForUpdate()->findOrFail($courseId);
            $this->scope->assertCourseAccess($actor, $course);
            Semester::findOrFail($semesterId);

            $offering->fill(Arr::only($data, self::FIELDS))->save();
            $this->audit->log('course_offering.updated', 'academic', $offering, $old, $this->snapshot($offering->refresh()), $actor->id);

            return $offering;
        });
    }

    public function delete(CourseOffering $offering, User $actor): void
    {
        DB::transaction(function () use ($offering, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $this->scope->assertOfferingAccess($actor, $offering);

            if ($this->hasDeleteDependencies($offering)) {
                throw ValidationException::withMessages([
                    'course_offering' => 'Kelas tidak dapat dihapus karena sudah memiliki data perkuliahan atau tim dosen pengampu.',
                ]);
            }

            $old = $this->snapshot($offering);
            $offering->delete();
            $this->audit->log('course_offering.deleted', 'academic', $offering, $old, null, $actor->id);
        });
    }

    public function assignLecturer(CourseOffering $offering, string $lecturerId, string $teachingRole, User $actor): OfferingLecturer
    {
        return DB::transaction(function () use ($offering, $lecturerId, $teachingRole, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $this->scope->assertOfferingAccess($actor, $offering);
            $lecturer = Lecturer::query()->lockForUpdate()->findOrFail($lecturerId);
            $this->assertLecturerCanBeAssigned($offering, $lecturer, $actor);
            $this->guardCoordinator($offering, $teachingRole);

            $assignment = $offering->offeringLecturers()->create([
                'lecturer_id' => $lecturer->id,
                'teaching_role' => $teachingRole,
            ]);
            $this->audit->log('offering_lecturer.assigned', 'academic', $assignment, null, $this->lecturerSnapshot($assignment), $actor->id);

            return $assignment;
        });
    }

    public function updateLecturerRole(CourseOffering $offering, OfferingLecturer $assignment, string $teachingRole, User $actor): OfferingLecturer
    {
        return DB::transaction(function () use ($offering, $assignment, $teachingRole, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $this->scope->assertOfferingAccess($actor, $offering);
            $assignment = $offering->offeringLecturers()->lockForUpdate()->findOrFail($assignment->id);
            $this->guardCoordinator($offering, $teachingRole, $assignment->id);
            $old = $this->lecturerSnapshot($assignment);

            $assignment->update(['teaching_role' => $teachingRole]);
            $this->audit->log('offering_lecturer.updated', 'academic', $assignment, $old, $this->lecturerSnapshot($assignment->refresh()), $actor->id);

            return $assignment;
        });
    }

    public function removeLecturer(CourseOffering $offering, OfferingLecturer $assignment, User $actor): void
    {
        DB::transaction(function () use ($offering, $assignment, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $this->scope->assertOfferingAccess($actor, $offering);
            $assignment = $offering->offeringLecturers()->lockForUpdate()->findOrFail($assignment->id);
            $old = $this->lecturerSnapshot($assignment);

            $assignment->delete();
            $this->audit->log('offering_lecturer.removed', 'academic', $assignment, $old, null, $actor->id);
        });
    }

    public function ensureAccess(CourseOffering $offering, User $actor): void
    {
        $this->scope->assertOfferingAccess($actor, $offering);
    }

    private function hasIdentityDependencies(CourseOffering $offering): bool
    {
        return $this->hasRows('enrollments', $offering)
            || $this->hasRows('course_sections', $offering)
            || $this->hasRows('class_sessions', $offering);
    }

    private function hasDeleteDependencies(CourseOffering $offering): bool
    {
        return $this->hasIdentityDependencies($offering)
            || $this->hasRows('assessment_items', $offering)
            || $this->hasRows('discussion_threads', $offering)
            || $this->hasRows('offering_schedules', $offering)
            || $this->hasRows('offering_lecturers', $offering);
    }

    private function hasRows(string $table, CourseOffering $offering): bool
    {
        return DB::table($table)->where('course_offering_id', $offering->id)->exists();
    }

    private function assertLecturerCanBeAssigned(CourseOffering $offering, Lecturer $lecturer, User $actor): void
    {
        if ($lecturer->status !== 'active') {
            throw ValidationException::withMessages(['lecturer_id' => 'Dosen harus berstatus aktif.']);
        }

        $this->scope->assertLecturerAccess($actor, $lecturer->study_program_id);

        if ($offering->offeringLecturers()->where('lecturer_id', $lecturer->id)->exists()) {
            throw ValidationException::withMessages(['lecturer_id' => 'Dosen tersebut sudah ditugaskan pada kelas ini.']);
        }
    }

    private function guardCoordinator(CourseOffering $offering, string $teachingRole, ?string $exceptId = null): void
    {
        if ($teachingRole === 'coordinator' && $offering->offeringLecturers()
            ->where('teaching_role', 'coordinator')
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->exists()) {
            throw ValidationException::withMessages([
                'teaching_role' => 'Setiap kelas hanya boleh memiliki satu dosen koordinator.',
            ]);
        }
    }

    private function snapshot(CourseOffering $offering): array
    {
        return Arr::only($offering->getAttributes(), self::FIELDS);
    }

    private function lecturerSnapshot(OfferingLecturer $assignment): array
    {
        return Arr::only($assignment->getAttributes(), ['course_offering_id', 'lecturer_id', 'teaching_role']);
    }
}
