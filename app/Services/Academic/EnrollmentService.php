<?php

namespace App\Services\Academic;

use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EnrollmentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AcademicScopeService $scope,
    ) {}

    public function paginate(CourseOffering $offering, array $filters, User $actor, int $perPage = 20): LengthAwarePaginator
    {
        $this->scope->assertOfferingAccess($actor, $offering);

        return $offering->enrollments()
            ->with('student')
            ->when(! empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(! empty($filters['q']), function ($query) use ($filters) {
                $term = '%'.mb_strtolower(trim($filters['q'])).'%';
                $query->whereHas('student', fn (Builder $student) => $student
                    ->whereRaw('lower(full_name) like ?', [$term])
                    ->orWhereRaw('lower(nim) like ?', [$term]));
            })
            ->orderByDesc('enrolled_at')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return Collection<int, Student> */
    public function availableStudents(CourseOffering $offering, User $actor): Collection
    {
        $this->scope->assertOfferingAccess($actor, $offering);

        return Student::query()
            ->where('status', 'active')
            ->whereDoesntHave('enrollments', fn (Builder $query) => $query->where('course_offering_id', $offering->id))
            ->whereDoesntHave('enrollments', fn (Builder $query) => $this->siblingEnrollments($offering, $query))
            ->orderBy('full_name')
            ->get(['id', 'nim', 'full_name']);
    }

    /** @param array<int, string> $studentIds
     * @return Collection<int, Enrollment>
     */
    public function enrollStudents(CourseOffering $offering, array $studentIds, User $actor): Collection
    {
        return DB::transaction(function () use ($offering, $studentIds, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $this->scope->assertOfferingAccess($actor, $offering);

            if (in_array($offering->status, ['cancelled', 'completed'], true)) {
                throw ValidationException::withMessages([
                    'course_offering' => 'Mahasiswa tidak dapat didaftarkan pada kelas yang dibatalkan atau telah selesai.',
                ]);
            }

            if ($studentIds === [] || count(array_unique($studentIds)) !== count($studentIds)) {
                throw ValidationException::withMessages(['student_ids' => 'Pilih satu atau beberapa mahasiswa yang berbeda.']);
            }

            $students = Student::query()->whereIn('id', $studentIds)->lockForUpdate()->get();

            if ($students->count() !== count($studentIds)) {
                throw ValidationException::withMessages(['student_ids' => 'Satu atau beberapa mahasiswa tidak ditemukan.']);
            }

            if ($students->contains(fn (Student $student) => $student->status !== 'active')) {
                throw ValidationException::withMessages(['student_ids' => 'Semua mahasiswa yang didaftarkan harus berstatus aktif.']);
            }

            $alreadyEnrolled = $offering->enrollments()->whereIn('student_id', $studentIds)->exists();

            if ($alreadyEnrolled) {
                throw ValidationException::withMessages(['student_ids' => 'Satu atau beberapa mahasiswa sudah memiliki enrollment pada kelas ini.']);
            }

            $this->assertNoSameCourseEnrollment($offering, $studentIds, 'student_ids');

            $activeCount = $offering->enrollments()->where('status', 'active')->lockForUpdate()->get(['id'])->count();

            if ($activeCount + count($studentIds) > $offering->capacity) {
                throw ValidationException::withMessages(['student_ids' => 'Jumlah mahasiswa melebihi kapasitas kelas.']);
            }

            return collect($studentIds)->map(function (string $studentId) use ($offering, $actor) {
                $enrollment = $offering->enrollments()->create([
                    'student_id' => $studentId,
                    'enrolled_at' => now(),
                    'status' => 'active',
                ]);
                $this->audit->log('enrollment.created', 'academic', $enrollment, null, $this->snapshot($enrollment), $actor->id);

                return $enrollment;
            });
        });
    }

    public function updateStatus(CourseOffering $offering, Enrollment $enrollment, string $status, User $actor): Enrollment
    {
        return DB::transaction(function () use ($offering, $enrollment, $status, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $this->scope->assertOfferingAccess($actor, $offering);
            $enrollment = $offering->enrollments()->lockForUpdate()->findOrFail($enrollment->id);

            if (! in_array($status, ['active', 'dropped', 'completed'], true)) {
                throw ValidationException::withMessages(['status' => 'Status enrollment tidak valid.']);
            }

            if ($enrollment->status !== 'active' && $status === 'active') {
                $this->assertNoSameCourseEnrollment($offering, [$enrollment->student_id], 'status');
            }

            if ($enrollment->status === 'dropped' && $status === 'active') {
                $activeCount = $offering->enrollments()->where('status', 'active')->lockForUpdate()->get(['id'])->count();

                if ($activeCount >= $offering->capacity) {
                    throw ValidationException::withMessages(['status' => 'Kelas telah mencapai kapasitas maksimum.']);
                }
            }

            $old = $this->snapshot($enrollment);
            $enrollment->update(['status' => $status]);
            $this->audit->log('enrollment.updated', 'academic', $enrollment, $old, $this->snapshot($enrollment->refresh()), $actor->id);

            return $enrollment;
        });
    }

    public function delete(CourseOffering $offering, Enrollment $enrollment, User $actor): void
    {
        DB::transaction(function () use ($offering, $enrollment, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $this->scope->assertOfferingAccess($actor, $offering);
            $enrollment = $offering->enrollments()->lockForUpdate()->findOrFail($enrollment->id);

            if ($this->hasActivity($offering, $enrollment)) {
                throw ValidationException::withMessages([
                    'enrollment' => 'Enrollment memiliki data aktivitas. Ubah status menjadi dropped, bukan menghapusnya.',
                ]);
            }

            $old = $this->snapshot($enrollment);
            $enrollment->delete();
            $this->audit->log('enrollment.deleted', 'academic', $enrollment, $old, null, $actor->id);
        });
    }

    private function siblingEnrollments(CourseOffering $offering, Builder $query): Builder
    {
        return $query
            ->where('enrollments.status', 'active')
            ->whereHas('courseOffering', fn (Builder $sibling) => $sibling
                ->where('course_id', $offering->course_id)
                ->where('semester_id', $offering->semester_id)
                ->where('id', '!=', $offering->id)
                ->where('status', '!=', 'cancelled'));
    }

    /**
     * @param  array<int, string>  $studentIds
     */
    private function assertNoSameCourseEnrollment(CourseOffering $offering, array $studentIds, string $errorKey): void
    {
        $conflictingEnrollment = $this->siblingEnrollments($offering, Enrollment::query())
            ->whereIn('student_id', $studentIds)
            ->with(['student', 'courseOffering'])
            ->first();

        if ($conflictingEnrollment === null) {
            return;
        }

        $student = $conflictingEnrollment->student;
        $conflictingOffering = $conflictingEnrollment->courseOffering;

        throw ValidationException::withMessages([
            $errorKey => "Mahasiswa {$student->full_name} (NIM {$student->nim}) sudah memiliki enrollment aktif pada kelas {$conflictingOffering->class_code} untuk mata kuliah dan semester ini.",
        ]);
    }

    private function hasActivity(CourseOffering $offering, Enrollment $enrollment): bool
    {
        $attendance = DB::table('attendances')
            ->join('class_sessions', 'class_sessions.id', '=', 'attendances.class_session_id')
            ->where('class_sessions.course_offering_id', $offering->id)
            ->where('attendances.student_id', $enrollment->student_id)
            ->exists();

        $assignmentSubmission = DB::table('assignment_submissions')
            ->join('assignments', 'assignments.id', '=', 'assignment_submissions.assignment_id')
            ->join('course_sections', 'course_sections.id', '=', 'assignments.course_section_id')
            ->where('course_sections.course_offering_id', $offering->id)
            ->where('assignment_submissions.student_id', $enrollment->student_id)
            ->exists();

        $quizAttempt = DB::table('quiz_attempts')
            ->join('quizzes', 'quizzes.id', '=', 'quiz_attempts.quiz_id')
            ->join('course_sections', 'course_sections.id', '=', 'quizzes.course_section_id')
            ->where('course_sections.course_offering_id', $offering->id)
            ->where('quiz_attempts.student_id', $enrollment->student_id)
            ->exists();

        $assessmentScore = DB::table('assessment_scores')
            ->join('assessment_items', 'assessment_items.id', '=', 'assessment_scores.assessment_item_id')
            ->where('assessment_items.course_offering_id', $offering->id)
            ->where('assessment_scores.student_id', $enrollment->student_id)
            ->exists();

        $finalGrade = DB::table('final_grades')
            ->where('course_offering_id', $offering->id)
            ->where('student_id', $enrollment->student_id)
            ->exists();

        return $attendance || $assignmentSubmission || $quizAttempt || $assessmentScore || $finalGrade;
    }

    private function snapshot(Enrollment $enrollment): array
    {
        return Arr::only($enrollment->getAttributes(), [
            'course_offering_id',
            'student_id',
            'enrolled_at',
            'status',
        ]);
    }
}
