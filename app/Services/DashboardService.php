<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\CourseOffering;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    /**
     * @return array{
     *     cards: array<int, array{label: string, value: int|string}>,
     *     announcements: Collection<int, object>
     * }
     */
    public function cards(User $user): array
    {
        $now = CarbonImmutable::now('UTC');
        $managedProgramIds = $user->hasRole('super_admin')
            ? null
            : ($user->hasAnyRole(['admin_prodi', 'kaprodi'])
                ? $user->studyPrograms()->pluck('study_programs.id')->all()
                : null);
        $announcementsQuery = $this->visibleAnnouncementsQuery($user, $managedProgramIds, $now);
        $announcements = (clone $announcementsQuery)
            ->select(['id', 'title', 'content', 'scope', 'published_at'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();
        $newAnnouncementsCount = (clone $announcementsQuery)
            ->where('published_at', '>=', $now->subDays(7))
            ->count();

        if ($user->hasRole('super_admin')) {
            $cards = $this->managerCards($now, null, $newAnnouncementsCount);
        } elseif ($user->hasAnyRole(['admin_prodi', 'kaprodi'])) {
            $cards = $this->managerCards($now, $managedProgramIds ?? [], $newAnnouncementsCount);
        } elseif ($user->hasRole('dosen')) {
            $cards = $this->lecturerCards($user, $now, $newAnnouncementsCount);
        } elseif ($user->hasRole('mahasiswa')) {
            $cards = $this->studentCards($user, $now);
        } else {
            $cards = [];
        }

        return [
            'cards' => $cards,
            'announcements' => $announcements,
        ];
    }

    /**
     * @param  array<int, string>|null  $programIds  Null means every program.
     * @return array<int, array{label: string, value: int}>
     */
    private function managerCards(CarbonImmutable $now, ?array $programIds, int $newAnnouncementsCount): array
    {
        return [
            [
                'label' => 'Kelas Aktif',
                'value' => $this->activeOfferingsQuery($programIds)->count(),
            ],
            [
                'label' => 'Tugas Menunggu',
                'value' => $this->openAssignmentsQuery($now, $programIds)->count(),
            ],
            [
                'label' => 'Kuis Aktif',
                'value' => $this->activeQuizzesQuery($now)
                    ->whereHas('section', fn (EloquentBuilder $sections) => $sections
                        ->where('is_published', true)
                        ->whereHas('courseOffering', fn (EloquentBuilder $offerings) => $this
                            ->scopeOfferingsByProgram($offerings->where('status', 'active'), $programIds)))
                    ->count(),
            ],
            [
                'label' => 'Pengumuman Baru',
                'value' => $newAnnouncementsCount,
            ],
        ];
    }

    /**
     * @return array<int, array{label: string, value: int|string}>
     */
    private function studentCards(User $user, CarbonImmutable $now): array
    {
        $studentId = $user->student?->id;

        return [
            [
                'label' => 'Kelas Aktif',
                'value' => $studentId === null
                    ? 0
                    : CourseOffering::query()
                        ->where('status', 'active')
                        ->whereHas('enrollments', fn (EloquentBuilder $enrollments) => $enrollments
                            ->where('student_id', $studentId)
                            ->where('status', 'active'))
                        ->count(),
            ],
            [
                'label' => 'Tugas Menunggu',
                'value' => $studentId === null ? 0 : $this->pendingStudentAssignmentsCount($studentId, $now),
            ],
            [
                'label' => 'Kuis Aktif',
                'value' => $studentId === null ? 0 : $this->availableStudentQuizzesCount($studentId, $now),
            ],
            [
                'label' => 'Kehadiran',
                'value' => $studentId === null ? '0%' : $this->studentAttendancePercentage($studentId),
            ],
        ];
    }

    /**
     * @return array<int, array{label: string, value: int}>
     */
    private function lecturerCards(User $user, CarbonImmutable $now, int $newAnnouncementsCount): array
    {
        $lecturerId = $user->lecturer?->id;

        return [
            [
                'label' => 'Kelas Diampu',
                'value' => $lecturerId === null
                    ? 0
                    : CourseOffering::query()
                        ->where('status', 'active')
                        ->whereHas('offeringLecturers', fn (EloquentBuilder $lecturers) => $lecturers
                            ->where('lecturer_id', $lecturerId))
                        ->count(),
            ],
            [
                'label' => 'Perlu Dinilai',
                'value' => $lecturerId === null ? 0 : $this->pendingGradingCount($lecturerId),
            ],
            [
                'label' => 'Kuis Aktif',
                'value' => $lecturerId === null
                    ? 0
                    : $this->activeQuizzesQuery($now)
                        ->whereHas('section', fn (EloquentBuilder $sections) => $sections
                            ->where('is_published', true)
                            ->whereHas('courseOffering', fn (EloquentBuilder $offerings) => $offerings
                                ->where('status', 'active')
                                ->whereHas('offeringLecturers', fn (EloquentBuilder $lecturers) => $lecturers
                                    ->where('lecturer_id', $lecturerId))))
                        ->count(),
            ],
            [
                'label' => 'Pengumuman Baru',
                'value' => $newAnnouncementsCount,
            ],
        ];
    }

    private function pendingStudentAssignmentsCount(string $studentId, CarbonImmutable $now): int
    {
        return Assignment::query()
            ->where('status', 'published')
            ->where(fn (EloquentBuilder $assignments) => $assignments
                ->whereNull('open_at')
                ->orWhere('open_at', '<=', $now))
            ->where(fn (EloquentBuilder $assignments) => $assignments
                ->whereNull('due_at')
                ->orWhere('due_at', '>=', $now))
            ->whereHas('section', fn (EloquentBuilder $sections) => $sections
                ->where('is_published', true)
                ->whereHas('courseOffering', fn (EloquentBuilder $offerings) => $offerings
                    ->where('status', 'active')
                    ->whereHas('enrollments', fn (EloquentBuilder $enrollments) => $enrollments
                        ->where('student_id', $studentId)
                        ->where('status', 'active'))))
            ->whereDoesntHave('submissions', fn (EloquentBuilder $submissions) => $submissions
                ->where('student_id', $studentId)
                ->whereIn('status', ['submitted', 'graded']))
            ->count();
    }

    private function availableStudentQuizzesCount(string $studentId, CarbonImmutable $now): int
    {
        return $this->activeQuizzesQuery($now)
            ->whereHas('section', fn (EloquentBuilder $sections) => $sections
                ->where('is_published', true)
                ->whereHas('courseOffering', fn (EloquentBuilder $offerings) => $offerings
                    ->where('status', 'active')
                    ->whereHas('enrollments', fn (EloquentBuilder $enrollments) => $enrollments
                        ->where('student_id', $studentId)
                        ->where('status', 'active'))))
            ->whereRaw(
                '(SELECT COUNT(*) FROM quiz_attempts WHERE quiz_attempts.quiz_id = quizzes.id AND quiz_attempts.student_id = ?) < quizzes.max_attempts',
                [$studentId],
            )
            ->count();
    }

    private function studentAttendancePercentage(string $studentId): string
    {
        $attendance = DB::table('enrollments')
            ->join('class_sessions', function ($join) {
                $join->on('class_sessions.course_offering_id', '=', 'enrollments.course_offering_id')
                    ->where('class_sessions.status', 'completed');
            })
            ->leftJoin('attendances', function ($join) use ($studentId) {
                $join->on('attendances.class_session_id', '=', 'class_sessions.id')
                    ->where('attendances.student_id', '=', $studentId);
            })
            ->where('enrollments.student_id', $studentId)
            ->whereIn('enrollments.status', ['active', 'completed', 'dropped'])
            ->selectRaw('COUNT(class_sessions.id) AS completed_count')
            ->selectRaw("SUM(CASE WHEN attendances.status IN ('present', 'late') THEN 1 ELSE 0 END) AS attended_count")
            ->first();

        $completedCount = (int) ($attendance->completed_count ?? 0);
        $attendedCount = (int) ($attendance->attended_count ?? 0);
        $percentage = $completedCount === 0 ? 0 : round($attendedCount / $completedCount * 100, 1);
        $formatted = rtrim(rtrim(number_format($percentage, 1, ',', '.'), '0'), ',');

        return $formatted.'%';
    }

    private function pendingGradingCount(string $lecturerId): int
    {
        $pendingAssignments = AssignmentSubmission::query()
            ->where('status', 'submitted')
            ->whereHas('assignment.section.courseOffering.offeringLecturers', fn (EloquentBuilder $lecturers) => $lecturers
                ->where('lecturer_id', $lecturerId)
                ->whereIn('teaching_role', ['coordinator', 'lecturer']))
            ->count();
        $pendingEssays = QuizAnswer::query()
            ->whereNull('graded_at')
            ->whereHas('question', fn (EloquentBuilder $questions) => $questions->where('question_type', 'essay'))
            ->whereHas('attempt', fn (EloquentBuilder $attempts) => $attempts
                ->where('status', 'submitted')
                ->whereHas('quiz.section.courseOffering.offeringLecturers', fn (EloquentBuilder $lecturers) => $lecturers
                    ->where('lecturer_id', $lecturerId)
                    ->whereIn('teaching_role', ['coordinator', 'lecturer'])))
            ->count();

        return $pendingAssignments + $pendingEssays;
    }

    private function activeQuizzesQuery(CarbonImmutable $now): EloquentBuilder
    {
        return Quiz::query()
            ->where('status', 'published')
            ->where(fn (EloquentBuilder $quizzes) => $quizzes
                ->whereNull('open_at')
                ->orWhere('open_at', '<=', $now))
            ->where(fn (EloquentBuilder $quizzes) => $quizzes
                ->whereNull('close_at')
                ->orWhere('close_at', '>', $now));
    }

    private function activeOfferingsQuery(?array $programIds): EloquentBuilder
    {
        return $this->scopeOfferingsByProgram(
            CourseOffering::query()->where('status', 'active'),
            $programIds,
        );
    }

    private function openAssignmentsQuery(CarbonImmutable $now, ?array $programIds): EloquentBuilder
    {
        return Assignment::query()
            ->where('status', 'published')
            ->where(fn (EloquentBuilder $assignments) => $assignments
                ->whereNull('open_at')
                ->orWhere('open_at', '<=', $now))
            ->where(fn (EloquentBuilder $assignments) => $assignments
                ->whereNull('close_at')
                ->orWhere('close_at', '>=', $now))
            ->where(fn (EloquentBuilder $assignments) => $assignments
                ->where('allow_late_submission', true)
                ->orWhereNull('due_at')
                ->orWhere('due_at', '>=', $now))
            ->whereHas('section', fn (EloquentBuilder $sections) => $sections
                ->where('is_published', true)
                ->whereHas('courseOffering', fn (EloquentBuilder $offerings) => $this
                    ->scopeOfferingsByProgram($offerings->where('status', 'active'), $programIds)));
    }

    private function scopeOfferingsByProgram(EloquentBuilder $offerings, ?array $programIds): EloquentBuilder
    {
        if ($programIds !== null) {
            $offerings->whereHas('course', fn (EloquentBuilder $courses) => $courses
                ->whereIn('study_program_id', $programIds));
        }

        return $offerings;
    }

    /**
     * @param  array<int, string>|null  $managedProgramIds
     */
    private function visibleAnnouncementsQuery(
        User $user,
        ?array $managedProgramIds,
        CarbonImmutable $now,
    ): QueryBuilder {
        return DB::table('announcements')
            ->where('announcements.status', 'published')
            ->whereNull('announcements.deleted_at')
            ->whereNotNull('announcements.published_at')
            ->where('announcements.published_at', '<=', $now)
            ->where(fn (QueryBuilder $announcements) => $announcements
                ->whereNull('announcements.expires_at')
                ->orWhere('announcements.expires_at', '>', $now))
            ->where(function (QueryBuilder $announcements) use ($user, $managedProgramIds) {
                // Scope program tidak memiliki foreign key program studi sehingga berlaku umum.
                $announcements->where('announcements.scope', 'program');

                if ($user->hasRole('super_admin')) {
                    $announcements->orWhere(function (QueryBuilder $courseAnnouncements) {
                        $courseAnnouncements->where('announcements.scope', 'course')
                            ->whereExists(fn (QueryBuilder $offerings) => $offerings
                                ->selectRaw('1')
                                ->from('course_offerings')
                                ->whereColumn('course_offerings.id', 'announcements.course_offering_id'));
                    });

                    return;
                }

                if ($user->hasRole('mahasiswa') && $user->student !== null) {
                    $studentId = $user->student->id;
                    $announcements->orWhere(function (QueryBuilder $courseAnnouncements) use ($studentId) {
                        $courseAnnouncements->where('announcements.scope', 'course')
                            ->whereExists(fn (QueryBuilder $offerings) => $offerings
                                ->selectRaw('1')
                                ->from('course_offerings')
                                ->whereColumn('course_offerings.id', 'announcements.course_offering_id')
                                ->whereIn('course_offerings.status', ['active', 'completed'])
                                ->whereExists(fn (QueryBuilder $enrollments) => $enrollments
                                    ->selectRaw('1')
                                    ->from('enrollments')
                                    ->whereColumn('enrollments.course_offering_id', 'course_offerings.id')
                                    ->where('enrollments.student_id', $studentId)
                                    ->whereIn('enrollments.status', ['active', 'completed'])));
                    });

                    return;
                }

                if ($user->hasRole('dosen') && $user->lecturer !== null) {
                    $lecturerId = $user->lecturer->id;
                    $announcements->orWhere(function (QueryBuilder $courseAnnouncements) use ($lecturerId) {
                        $courseAnnouncements->where('announcements.scope', 'course')
                            ->whereExists(fn (QueryBuilder $offerings) => $offerings
                                ->selectRaw('1')
                                ->from('course_offerings')
                                ->whereColumn('course_offerings.id', 'announcements.course_offering_id')
                                ->whereExists(fn (QueryBuilder $lecturers) => $lecturers
                                    ->selectRaw('1')
                                    ->from('offering_lecturers')
                                    ->whereColumn('offering_lecturers.course_offering_id', 'course_offerings.id')
                                    ->where('offering_lecturers.lecturer_id', $lecturerId)));
                    });

                    return;
                }

                if ($user->hasAnyRole(['admin_prodi', 'kaprodi'])) {
                    $announcements->orWhere(function (QueryBuilder $courseAnnouncements) use ($managedProgramIds) {
                        $courseAnnouncements->where('announcements.scope', 'course')
                            ->whereExists(fn (QueryBuilder $offerings) => $offerings
                                ->selectRaw('1')
                                ->from('course_offerings')
                                ->join('courses', 'courses.id', '=', 'course_offerings.course_id')
                                ->whereColumn('course_offerings.id', 'announcements.course_offering_id')
                                ->whereIn('courses.study_program_id', $managedProgramIds ?? []));
                    });
                }
            });
    }
}
