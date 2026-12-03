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

    /**
     * @param  array{q?: string|null, entry_year?: int|string|null, study_program_id?: string|null, all_programs?: bool|int|string|null, page?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, Student>
     */
    public function availableStudents(CourseOffering $offering, User $actor, array $filters = []): LengthAwarePaginator
    {
        $this->scope->assertOfferingAccess($actor, $offering);

        $courseProgramId = $offering->course()->value('study_program_id');
        $allPrograms = (bool) ($filters['all_programs'] ?? false);
        $visibleProgramIds = $allPrograms ? $this->visibleStudyProgramIds($actor) : [$courseProgramId];
        $query = Student::query()
            ->where('status', 'active')
            ->whereDoesntHave('enrollments', fn (Builder $query) => $query->where('course_offering_id', $offering->id))
            ->whereDoesntHave('enrollments', fn (Builder $query) => $this->siblingEnrollments($offering, $query));

        if ($visibleProgramIds !== null) {
            $query->whereIn('study_program_id', $visibleProgramIds);
        }

        if (! empty($filters['study_program_id'])) {
            if ($visibleProgramIds === null || in_array($filters['study_program_id'], $visibleProgramIds, true)) {
                $query->where('study_program_id', $filters['study_program_id']);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $term = trim((string) ($filters['q'] ?? ''));

        if ($term !== '') {
            if (mb_strlen($term) < 2) {
                throw ValidationException::withMessages(['q' => 'Masukkan minimal 2 karakter untuk mencari mahasiswa.']);
            }

            $like = '%'.mb_strtolower($term).'%';
            $query->where(fn (Builder $students) => $students
                ->whereRaw('lower(nim) like ?', [$like])
                ->orWhereRaw('lower(full_name) like ?', [$like]));
        }

        if (! empty($filters['entry_year'])) {
            $query->where('entry_year', $filters['entry_year']);
        }

        return $query
            ->with('studyProgram:id,code')
            ->orderBy('full_name')
            ->orderBy('id')
            ->paginate(20, ['id', 'nim', 'full_name', 'entry_year', 'study_program_id'], 'page', (int) ($filters['page'] ?? 1))
            ->withQueryString();
    }

    public function activeCount(CourseOffering $offering, User $actor): int
    {
        $this->scope->assertOfferingAccess($actor, $offering);

        return $offering->enrollments()->where('status', 'active')->count();
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, valid_count: int, remaining_capacity: int}
     */
    public function previewByNims(CourseOffering $offering, string $input, User $actor, bool $allPrograms = false): array
    {
        $this->scope->assertOfferingAccess($actor, $offering);

        if (in_array($offering->status, ['cancelled', 'completed'], true)) {
            throw ValidationException::withMessages([
                'course_offering' => 'Mahasiswa tidak dapat didaftarkan pada kelas yang dibatalkan atau telah selesai.',
            ]);
        }

        $nims = preg_split('/[,\s;]+/u', trim($input), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($nims === []) {
            throw ValidationException::withMessages(['nims' => 'Masukkan minimal satu NIM.']);
        }

        if (count($nims) > 200) {
            throw ValidationException::withMessages(['nims' => 'Maksimal 200 NIM dapat diperiksa sekaligus.']);
        }

        $nims = array_values(array_unique($nims));
        $students = Student::query()
            ->with('studyProgram:id,code')
            ->whereIn('nim', $nims)
            ->get(['id', 'nim', 'full_name', 'entry_year', 'status', 'study_program_id'])
            ->keyBy('nim');
        $studentIds = $students->pluck('id')->all();
        $alreadyInClass = Enrollment::query()
            ->where('course_offering_id', $offering->id)
            ->whereIn('student_id', $studentIds)
            ->pluck('student_id')
            ->flip();
        $siblingEnrollments = $this->siblingEnrollments($offering, Enrollment::query())
            ->whereIn('student_id', $studentIds)
            ->with('courseOffering:id,class_code')
            ->get()
            ->keyBy('student_id');
        $courseProgramId = $offering->course()->value('study_program_id');
        $visibleProgramIds = $allPrograms ? $this->visibleStudyProgramIds($actor) : [$courseProgramId];
        $remainingCapacity = max(0, $offering->capacity - $this->activeCount($offering, $actor));
        $validCount = 0;
        $items = [];

        foreach ($nims as $nim) {
            $student = $students->get($nim);
            $item = [
                'id' => $student?->id,
                'nim' => $nim,
                'full_name' => $student?->full_name,
                'entry_year' => $student?->entry_year,
                'study_program' => $student?->studyProgram?->code,
                'status' => 'ditolak',
                'alasan' => null,
                'pesan' => null,
            ];

            if ($student === null) {
                $item['alasan'] = 'tidak_ditemukan';
                $item['pesan'] = 'NIM tidak ditemukan.';
            } elseif ($visibleProgramIds !== null && ! in_array($student->study_program_id, $visibleProgramIds, true)) {
                $item['id'] = null;
                $item['full_name'] = null;
                $item['entry_year'] = null;
                $item['study_program'] = null;
                $item['alasan'] = 'di_luar_scope';
                $item['pesan'] = 'Mahasiswa berada di luar lingkup program studi yang dapat dipilih.';
            } elseif ($student->status !== 'active') {
                $item['alasan'] = 'nonaktif';
                $item['pesan'] = 'Status mahasiswa tidak aktif.';
            } elseif ($alreadyInClass->has($student->id)) {
                $item['alasan'] = 'sudah_terdaftar_di_kelas_ini';
                $item['pesan'] = 'Mahasiswa sudah memiliki enrollment pada kelas ini.';
            } elseif ($siblingEnrollments->has($student->id)) {
                $classCode = $siblingEnrollments->get($student->id)->courseOffering->class_code;
                $item['alasan'] = 'sudah_aktif_di_kelas_lain';
                $item['pesan'] = "Mahasiswa sudah aktif pada kelas {$classCode}.";
            } elseif ($validCount >= $remainingCapacity) {
                $item['alasan'] = 'melebihi_kapasitas';
                $item['pesan'] = 'Mahasiswa ini melebihi sisa kapasitas kelas.';
            } else {
                $item['status'] = 'ok';
                $validCount++;
            }

            $items[] = $item;
        }

        return [
            'items' => $items,
            'valid_count' => $validCount,
            'remaining_capacity' => $remainingCapacity,
        ];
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

    /**
     * @param  array<int, string>  $enrollmentIds
     * @return Collection<int, Enrollment>
     */
    public function updateStatuses(CourseOffering $offering, array $enrollmentIds, string $status, User $actor): Collection
    {
        return DB::transaction(function () use ($offering, $enrollmentIds, $status, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            $this->scope->assertOfferingAccess($actor, $offering);

            if ($enrollmentIds === [] || count(array_unique($enrollmentIds)) !== count($enrollmentIds)) {
                throw ValidationException::withMessages([
                    'enrollment_ids' => 'Pilih satu atau beberapa enrollment yang berbeda.',
                ]);
            }

            $enrollments = $offering->enrollments()
                ->whereIn('id', $enrollmentIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($enrollments->count() !== count($enrollmentIds)) {
                throw ValidationException::withMessages([
                    'enrollment_ids' => 'Satu atau beberapa enrollment tidak ditemukan pada kelas ini; tidak ada perubahan yang disimpan.',
                ]);
            }

            return collect($enrollmentIds)->map(
                fn (string $id) => $this->updateStatus($offering, $enrollments->get($id), $status, $actor),
            );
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

    /** @return array<int, string>|null Null means the actor can see every study program. */
    private function visibleStudyProgramIds(User $actor): ?array
    {
        return $actor->hasRole('super_admin') ? null : $this->scope->studyProgramIds($actor);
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
