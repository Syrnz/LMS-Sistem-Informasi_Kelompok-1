<?php

namespace App\Policies;

use App\Models\MediaFile;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MediaFilePolicy
{
    public function download(User $user, MediaFile $media): bool
    {
        if ($user->hasRole('super_admin')) {
            return true;
        }

        if ($media->purpose === 'quiz_asset') {
            return $this->canAccessQuizAsset($user, $media);
        }

        if ($media->purpose === 'announcement') {
            return $this->isOwnerOrSuperAdmin($user, $media)
                || $this->canAccessAttachedAnnouncement($user, $media);
        }

        if ($media->purpose === 'event_poster') {
            return $this->isOwnerOrSuperAdmin($user, $media)
                || $this->canAccessAttachedEventPoster($user, $media);
        }

        if ($user->hasRole('mahasiswa')) {
            return $this->canAccessAttachedMaterial($user, $media)
                || $this->canAccessAttachedAssignment($user, $media)
                || $this->canAccessAttachedSubmission($user, $media)
                || $this->canAccessAttachedQuizImage($user, $media)
                || ($media->uploaded_by === $user->id && ! $media->materialAttachments()->exists()
                    && ! $media->assignmentAttachments()->exists()
                    && ! $media->submissionAttachments()->exists());
        }

        return $this->isOwnerOrSuperAdmin($user, $media)
            || $this->canAccessAttachedMaterial($user, $media)
            || $this->canAccessAttachedAssignment($user, $media)
            || $this->canAccessAttachedSubmission($user, $media)
            || $this->canAccessAttachedQuizImage($user, $media);
    }

    public function delete(User $user, MediaFile $media): bool
    {
        return $this->isOwnerOrSuperAdmin($user, $media)
            || $this->canManageAttachedMaterial($user, $media);
    }

    private function canAccessQuizAsset(User $user, MediaFile $media): bool
    {
        $query = DB::table('quiz_questions')
            ->join('quizzes', 'quizzes.id', '=', 'quiz_questions.quiz_id')
            ->join('course_sections', 'course_sections.id', '=', 'quizzes.course_section_id')
            ->join('course_offerings', 'course_offerings.id', '=', 'course_sections.course_offering_id')
            ->join('courses', 'courses.id', '=', 'course_offerings.course_id')
            ->where('quiz_questions.media_file_id', $media->id)
            ->whereIn('quizzes.status', ['published', 'closed']);

        if ($user->hasRole('mahasiswa')) {
            if (! $user->student) {
                return false;
            }

            return $query
                ->where('course_offerings.status', 'active')
                ->whereExists(fn (Builder $enrollment) => $enrollment
                    ->selectRaw('1')
                    ->from('enrollments')
                    ->whereColumn('enrollments.course_offering_id', 'course_offerings.id')
                    ->where('enrollments.student_id', $user->student->id)
                    ->where('enrollments.status', 'active'))
                ->exists();
        }

        if ($user->hasRole('dosen') && $user->lecturer) {
            return $query
                ->whereExists(fn (Builder $assignment) => $assignment
                    ->selectRaw('1')
                    ->from('offering_lecturers')
                    ->whereColumn('offering_lecturers.course_offering_id', 'course_offerings.id')
                    ->where('offering_lecturers.lecturer_id', $user->lecturer->id)
                    ->whereIn('offering_lecturers.teaching_role', ['coordinator', 'lecturer']))
                ->exists();
        }

        if (! $user->hasRole('admin_prodi')) {
            return false;
        }

        return $query
            ->whereExists(fn (Builder $scope) => $scope
                ->selectRaw('1')
                ->from('user_study_programs')
                ->whereColumn('user_study_programs.study_program_id', 'courses.study_program_id')
                ->where('user_study_programs.user_id', $user->id))
            ->exists();
    }

    private function isOwnerOrSuperAdmin(User $user, MediaFile $media): bool
    {
        return $media->uploaded_by === $user->id || $user->hasRole('super_admin');
    }

    private function canAccessAttachedMaterial(User $user, MediaFile $media): bool
    {
        if ($user->hasRole('mahasiswa')) {
            if (! $user->student) {
                return false;
            }

            return $this->materialQuery($media)
                ->where('learning_materials.status', 'published')
                ->where('course_sections.is_published', true)
                ->where('course_offerings.status', 'active')
                ->whereExists(fn (Builder $query) => $query
                    ->selectRaw('1')
                    ->from('enrollments')
                    ->whereColumn('enrollments.course_offering_id', 'course_offerings.id')
                    ->where('enrollments.student_id', $user->student->id)
                    ->where('enrollments.status', 'active'))
                ->exists();
        }

        return $this->canManageAttachedMaterial($user, $media);
    }

    private function canAccessAttachedAssignment(User $user, MediaFile $media): bool
    {
        if ($user->hasRole('mahasiswa')) {
            if (! $user->student) {
                return false;
            }

            return $this->assignmentQuery($media)
                ->where('assignments.status', 'published')
                ->where('course_sections.is_published', true)
                ->whereIn('course_offerings.status', ['active', 'completed'])
                ->whereExists(fn (Builder $query) => $query
                    ->selectRaw('1')
                    ->from('enrollments')
                    ->whereColumn('enrollments.course_offering_id', 'course_offerings.id')
                    ->where('enrollments.student_id', $user->student->id)
                    ->whereIn('enrollments.status', ['active', 'completed']))
                ->exists();
        }

        if ($user->hasRole('dosen') && $user->lecturer) {
            $assigned = $this->assignmentQuery($media)
                ->whereExists(fn (Builder $query) => $query
                    ->selectRaw('1')
                    ->from('offering_lecturers')
                    ->join('lecturers', 'lecturers.id', '=', 'offering_lecturers.lecturer_id')
                    ->whereColumn('offering_lecturers.course_offering_id', 'course_offerings.id')
                    ->where('lecturers.user_id', $user->id))
                ->exists();

            if ($assigned) {
                return true;
            }
        }

        if (! $user->hasRole('admin_prodi')) {
            return false;
        }

        return $this->assignmentQuery($media)
            ->whereExists(fn (Builder $query) => $query
                ->selectRaw('1')
                ->from('user_study_programs')
                ->whereColumn('user_study_programs.study_program_id', 'courses.study_program_id')
                ->where('user_study_programs.user_id', $user->id))
            ->exists();
    }

    private function canManageAttachedMaterial(User $user, MediaFile $media): bool
    {
        if ($user->hasRole('dosen') && $user->lecturer) {
            $assigned = $this->materialQuery($media)
                ->whereExists(fn (Builder $query) => $query
                    ->selectRaw('1')
                    ->from('offering_lecturers')
                    ->join('lecturers', 'lecturers.id', '=', 'offering_lecturers.lecturer_id')
                    ->whereColumn('offering_lecturers.course_offering_id', 'course_offerings.id')
                    ->where('lecturers.user_id', $user->id))
                ->exists();

            if ($assigned) {
                return true;
            }
        }

        if (! $user->hasRole('admin_prodi')) {
            return false;
        }

        return $this->materialQuery($media)
            ->whereExists(fn (Builder $query) => $query
                ->selectRaw('1')
                ->from('user_study_programs')
                ->whereColumn('user_study_programs.study_program_id', 'courses.study_program_id')
                ->where('user_study_programs.user_id', $user->id))
            ->exists();
    }

    private function materialQuery(MediaFile $media): Builder
    {
        return DB::table('material_attachments')
            ->join('learning_materials', 'learning_materials.id', '=', 'material_attachments.learning_material_id')
            ->join('course_sections', 'course_sections.id', '=', 'learning_materials.course_section_id')
            ->join('course_offerings', 'course_offerings.id', '=', 'course_sections.course_offering_id')
            ->join('courses', 'courses.id', '=', 'course_offerings.course_id')
            ->where('material_attachments.media_file_id', $media->id)
            ->whereNull('learning_materials.deleted_at')
            ->whereNull('course_sections.deleted_at');
    }

    private function assignmentQuery(MediaFile $media): Builder
    {
        return DB::table('assignment_attachments')
            ->join('assignments', 'assignments.id', '=', 'assignment_attachments.assignment_id')
            ->join('course_sections', 'course_sections.id', '=', 'assignments.course_section_id')
            ->join('course_offerings', 'course_offerings.id', '=', 'course_sections.course_offering_id')
            ->join('courses', 'courses.id', '=', 'course_offerings.course_id')
            ->where('assignment_attachments.media_file_id', $media->id)
            ->whereNull('course_sections.deleted_at');
    }

    private function canAccessAttachedSubmission(User $user, MediaFile $media): bool
    {
        if ($user->hasRole('mahasiswa')) {
            return $user->student !== null
                && $this->submissionQuery($media)
                    ->where('assignment_submissions.student_id', $user->student->id)
                    ->exists();
        }

        if ($user->hasRole('dosen') && $user->lecturer) {
            return $this->submissionQuery($media)
                ->whereExists(fn (Builder $query) => $query
                    ->selectRaw('1')
                    ->from('offering_lecturers')
                    ->whereColumn('offering_lecturers.course_offering_id', 'course_offerings.id')
                    ->where('offering_lecturers.lecturer_id', $user->lecturer->id)
                    ->whereIn('offering_lecturers.teaching_role', ['coordinator', 'lecturer']))
                ->exists();
        }

        if (! $user->hasRole('admin_prodi')) {
            return false;
        }

        return $this->submissionQuery($media)
            ->whereExists(fn (Builder $query) => $query
                ->selectRaw('1')
                ->from('user_study_programs')
                ->whereColumn('user_study_programs.study_program_id', 'courses.study_program_id')
                ->where('user_study_programs.user_id', $user->id))
            ->exists();
    }

    private function submissionQuery(MediaFile $media): Builder
    {
        return DB::table('submission_attachments')
            ->join('submission_attempts', 'submission_attempts.id', '=', 'submission_attachments.submission_attempt_id')
            ->join('assignment_submissions', 'assignment_submissions.id', '=', 'submission_attempts.assignment_submission_id')
            ->join('assignments', 'assignments.id', '=', 'assignment_submissions.assignment_id')
            ->join('course_sections', 'course_sections.id', '=', 'assignments.course_section_id')
            ->join('course_offerings', 'course_offerings.id', '=', 'course_sections.course_offering_id')
            ->join('courses', 'courses.id', '=', 'course_offerings.course_id')
            ->where('submission_attachments.media_file_id', $media->id)
            ->whereNull('course_sections.deleted_at');
    }

    private function canAccessAttachedQuizImage(User $user, MediaFile $media): bool
    {
        $questions = QuizQuestion::query()
            ->where('media_file_id', $media->id)
            ->with(['quiz.section.courseOffering'])
            ->get();

        foreach ($questions as $question) {
            $quiz = $question->quiz;
            $section = $quiz?->section;
            $offering = $section?->courseOffering;

            if ($quiz === null || $section === null || $offering === null) {
                continue;
            }

            if ($user->hasRole('mahasiswa')) {
                if (! in_array($quiz->status, ['published', 'closed'], true) || ! $section->is_published) {
                    continue;
                }

                if ($user->student === null || ! in_array($offering->status, ['active', 'completed'], true)) {
                    continue;
                }

                $enrolled = DB::table('enrollments')
                    ->where('course_offering_id', $offering->id)
                    ->where('student_id', $user->student->id)
                    ->whereIn('status', ['active', 'completed'])
                    ->exists();

                if (! $enrolled) {
                    continue;
                }

                if ($this->quizImageAllowedForStudent($quiz, $user->student->id)) {
                    return true;
                }

                continue;
            }

            if ($user->hasRole('dosen') && $user->lecturer !== null) {
                if ($offering->offeringLecturers()->where('lecturer_id', $user->lecturer->id)->exists()) {
                    return true;
                }

                continue;
            }

            if ($user->hasRole('admin_prodi')) {
                $programId = DB::table('courses')->where('id', $offering->course_id)->value('study_program_id');

                if ($programId !== null && DB::table('user_study_programs')
                    ->where('user_id', $user->id)
                    ->where('study_program_id', $programId)
                    ->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    private function canAccessAttachedAnnouncement(User $user, MediaFile $media): bool
    {
        $now = now('UTC');
        $query = DB::table('announcements')
            ->whereNull('announcements.deleted_at')
            ->where(function (Builder $attachment) use ($media) {
                $attachment->where('announcements.cover_media_file_id', $media->id)
                    ->orWhereExists(fn (Builder $pivot) => $pivot
                        ->selectRaw('1')
                        ->from('announcement_attachments')
                        ->whereColumn('announcement_attachments.announcement_id', 'announcements.id')
                        ->where('announcement_attachments.media_file_id', $media->id));
            });

        if (! $user->can('manage announcements')) {
            $query->where('announcements.status', 'published')
                ->where(fn (Builder $published) => $published
                    ->whereNull('announcements.published_at')
                    ->orWhere('announcements.published_at', '<=', $now))
                ->where(fn (Builder $expires) => $expires
                    ->whereNull('announcements.expires_at')
                    ->orWhere('announcements.expires_at', '>', $now));
        }

        return $query->where(function (Builder $visibility) use ($user) {
            $visibility->where('announcements.scope', 'program');

            if ($user->hasRole('mahasiswa') && $user->student !== null) {
                $studentId = $user->student->id;
                $visibility->orWhere(fn (Builder $course) => $course
                    ->where('announcements.scope', 'course')
                    ->whereExists(fn (Builder $enrollment) => $enrollment
                        ->selectRaw('1')
                        ->from('enrollments')
                        ->whereColumn('enrollments.course_offering_id', 'announcements.course_offering_id')
                        ->where('enrollments.student_id', $studentId)
                        ->where('enrollments.status', 'active')
                        ->whereExists(fn (Builder $offering) => $offering
                            ->selectRaw('1')
                            ->from('course_offerings')
                            ->whereColumn('course_offerings.id', 'enrollments.course_offering_id')
                            ->where('course_offerings.status', 'active'))));
            }

            if ($user->hasRole('dosen') && $user->lecturer !== null) {
                $lecturerId = $user->lecturer->id;
                $visibility->orWhere(fn (Builder $course) => $course
                    ->where('announcements.scope', 'course')
                    ->whereExists(fn (Builder $assignment) => $assignment
                        ->selectRaw('1')
                        ->from('offering_lecturers')
                        ->whereColumn('offering_lecturers.course_offering_id', 'announcements.course_offering_id')
                        ->where('offering_lecturers.lecturer_id', $lecturerId)
                        ->whereIn('offering_lecturers.teaching_role', ['coordinator', 'lecturer'])));
            }

            if ($user->can('manage announcements')) {
                $programIds = $user->managedStudyProgramIds();

                if ($programIds !== []) {
                    $visibility->orWhere(fn (Builder $course) => $course
                        ->where('announcements.scope', 'course')
                        ->whereExists(fn (Builder $offering) => $offering
                            ->selectRaw('1')
                            ->from('course_offerings')
                            ->join('courses', 'courses.id', '=', 'course_offerings.course_id')
                            ->whereColumn('course_offerings.id', 'announcements.course_offering_id')
                            ->whereIn('courses.study_program_id', $programIds)));
                }
            }
        })->exists();
    }

    private function canAccessAttachedEventPoster(User $user, MediaFile $media): bool
    {
        $query = DB::table('events')
            ->where('poster_media_file_id', $media->id)
            ->whereNull('deleted_at');

        if (! $user->can('manage events')) {
            $query->whereIn('status', ['published', 'ongoing']);
        }

        return $query->exists();
    }

    /**
     * Gambar soal hanya boleh dibuka bila mahasiswa punya attempt aktif yang belum
     * melewati deadline, atau attempt selesai yang hasilnya boleh ditinjau saat ini.
     */
    private function quizImageAllowedForStudent(Quiz $quiz, string $studentId): bool
    {
        $now = CarbonImmutable::now('UTC');

        return QuizAttempt::query()
            ->where('quiz_id', $quiz->id)
            ->where('student_id', $studentId)
            ->get()
            ->contains(function (QuizAttempt $attempt) use ($quiz, $now) {
                $attempt->setRelation('quiz', $quiz);

                if ($attempt->status === 'in_progress') {
                    return $now->lessThanOrEqualTo($attempt->deadline());
                }

                return $attempt->resultsVisible($now);
            });
    }
}
