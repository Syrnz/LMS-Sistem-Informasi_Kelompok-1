<?php

namespace App\Services\Learning;

use App\Models\CourseOffering;
<<<<<<< HEAD
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Storage\MediaStorage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
=======
use App\Models\CourseSection;
use App\Models\Quiz;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
>>>>>>> develop
use Illuminate\Validation\ValidationException;

class QuizService
{
<<<<<<< HEAD
    private const FIELDS = [
        'course_section_id',
        'title',
        'description',
        'duration_minutes',
        'open_at',
        'close_at',
        'max_attempts',
        'shuffle_questions',
        'shuffle_options',
        'result_visibility',
    ];

    private const LOCKED_AFTER_ATTEMPT = [
        'course_section_id',
        'duration_minutes',
        'open_at',
        'close_at',
        'max_attempts',
        'shuffle_questions',
        'shuffle_options',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MediaStorage $mediaStorage,
    ) {}

    /** @return Collection<int, CourseOffering> */
    public function availableOfferings(User $viewer): Collection
    {
        $query = CourseOffering::query()
            ->with(['course', 'semester'])
            ->orderBy('class_code');

        if ($viewer->hasRole('super_admin')) {
            return $query->where('status', 'active')->get();
        }

        if ($viewer->hasRole('admin_prodi')) {
            $programIds = DB::table('user_study_programs')
                ->where('user_id', $viewer->id)
                ->pluck('study_program_id');

            return $query->where('status', 'active')
                ->whereHas('course', fn ($courses) => $courses->whereIn('study_program_id', $programIds))
                ->get();
        }

        if ($viewer->hasRole('dosen') && $viewer->lecturer !== null) {
            return $query->where('status', 'active')
                ->whereHas('offeringLecturers', fn ($lecturers) => $lecturers
                    ->where('lecturer_id', $viewer->lecturer->id))
                ->get();
        }

        if ($viewer->hasRole('mahasiswa') && $viewer->student !== null) {
            return $query->whereHas('enrollments', fn ($enrollments) => $enrollments
                ->where('student_id', $viewer->student->id)
                ->whereIn('status', ['active', 'completed']))
                ->get();
        }

        return $query->whereRaw('1 = 0')->get();
    }

    /** @return Collection<int, Quiz> */
    public function listForOffering(CourseOffering $offering, User $viewer): Collection
    {
        Gate::forUser($viewer)->authorize('viewQuizzes', $offering);
        $canManage = $viewer->can('manageQuizzes', $offering);

        $query = Quiz::query()
            ->whereHas('section', fn ($sections) => $sections
                ->where('course_offering_id', $offering->id)
                ->whereNull('deleted_at'))
            ->with('section')
            ->orderBy('created_at')
            ->orderBy('id');

        if ($canManage) {
            $query->withCount('questions');
        } else {
            $query->whereIn('status', ['published', 'closed'])
                ->whereHas('section', fn ($sections) => $sections->where('is_published', true));

            if ($viewer->student !== null) {
                $query->withCount([
                    'attempts as student_attempts_count' => fn ($attempts) => $attempts
                        ->where('student_id', $viewer->student->id),
                ])->addSelect([
                    'latest_attempt_status' => QuizAttempt::query()
                        ->select('status')
                        ->whereColumn('quiz_id', 'quizzes.id')
                        ->where('student_id', $viewer->student->id)
                        ->orderByDesc('attempt_number')
                        ->limit(1),
                ]);
            }
=======
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, Quiz> */
    public function list(CourseOffering $offering, User $viewer): Collection
    {
        $query = Quiz::query()
            ->whereHas('section', fn ($sections) => $sections->where('course_offering_id', $offering->id))
            ->with(['section', 'creator'])
            ->withCount('questions')
            ->orderBy('created_at')
            ->orderBy('id');

        if (! $viewer->can('viewDraftContent', $offering)) {
            $query->where('status', '!=', 'draft')
                ->whereHas('section', fn ($sections) => $sections->where('is_published', true));
>>>>>>> develop
        }

        return $query->get();
    }

<<<<<<< HEAD
    public function findForViewer(Quiz $quiz, User $viewer): Quiz
    {
        $quiz = Quiz::query()
            ->with(['section.courseOffering.course', 'section.courseOffering.semester'])
            ->whereKey($quiz->id)
            ->firstOrFail();
        $offering = $quiz->section->courseOffering;
        Gate::forUser($viewer)->authorize('viewQuizzes', $offering);

        if ($viewer->can('manageQuizzes', $offering)) {
            return $quiz->load(['questions.options', 'questions.mediaFile'])
                ->loadCount('attempts');
        }

        abort_unless(in_array($quiz->status, ['published', 'closed'], true) && $quiz->section->is_published, 404);

        return $quiz;
=======
    public function find(CourseOffering $offering, Quiz $quiz): Quiz
    {
        return Quiz::query()
            ->whereKey($quiz->id)
            ->whereHas('section', fn ($sections) => $sections->where('course_offering_id', $offering->id))
            ->with(['section', 'creator', 'questions.options', 'questions.mediaFile'])
            ->firstOrFail();
>>>>>>> develop
    }

    public function create(CourseOffering $offering, array $data, User $actor): Quiz
    {
<<<<<<< HEAD
        Gate::forUser($actor)->authorize('manageQuizzes', $offering);

        return DB::transaction(function () use ($offering, $data, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            Gate::forUser($actor)->authorize('manageQuizzes', $offering);
            $section = $offering->sections()->lockForUpdate()->findOrFail($data['course_section_id']);
            $this->validateValues($data);
            $this->validateWindow($data);

            $quiz = $section->quizzes()->create([
                ...Arr::only($data, self::FIELDS),
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);
            $this->audit->log('quiz.created', 'learning', $quiz, null, $this->snapshot($quiz), $actor->id);

            return $quiz->load('section');
        });
=======
        $section = $this->resolveSection($offering, $data['course_section_id']);

        $quiz = DB::transaction(function () use ($section, $data, $actor) {
            $quiz = $section->quizzes()->create([
                ...Arr::only($data, [
                    'title',
                    'description',
                    'open_at',
                    'close_at',
                    'duration_minutes',
                    'max_attempts',
                    'shuffle_questions',
                    'shuffle_options',
                    'result_visibility',
                ]),
                'status' => 'draft',
                'created_by' => $actor->id,
            ]);
            $this->audit->log('quiz.created', 'academic', $quiz, null, $this->snapshot($quiz), $actor->id);

            return $quiz;
        });

        return $quiz->load(['section', 'creator', 'questions.options']);
>>>>>>> develop
    }

    public function update(CourseOffering $offering, Quiz $quiz, array $data, User $actor): Quiz
    {
<<<<<<< HEAD
        Gate::forUser($actor)->authorize('manageQuizzes', $offering);

        return DB::transaction(function () use ($offering, $quiz, $data, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            Gate::forUser($actor)->authorize('manageQuizzes', $offering);
            $quiz = $this->managedQuiz($offering, $quiz)->lockForUpdate()->firstOrFail();
            $sectionId = $data['course_section_id'] ?? $quiz->course_section_id;
            $offering->sections()->lockForUpdate()->findOrFail($sectionId);
            $values = array_replace($quiz->getAttributes(), $data);
            $this->validateValues($values);
            $this->validateWindow($values);

            if ($quiz->attempts()->exists()) {
                foreach (self::LOCKED_AFTER_ATTEMPT as $field) {
                    if (array_key_exists($field, $data) && ! $this->sameValue($field, $quiz->getAttribute($field), $data[$field])) {
                        throw ValidationException::withMessages([
                            $field => 'Pengaturan ini tidak dapat diubah setelah kuis memiliki percobaan.',
                        ]);
                    }
                }
            }

            $old = $this->snapshot($quiz);
            $quiz->fill(Arr::only($data, self::FIELDS))->save();
            $this->audit->log('quiz.updated', 'learning', $quiz, $old, $this->snapshot($quiz->refresh()), $actor->id);

            return $quiz->load('section');
        });
    }

    public function delete(CourseOffering $offering, Quiz $quiz, User $actor): ?Quiz
    {
        Gate::forUser($actor)->authorize('manageQuizzes', $offering);
        $removedMedia = collect();

        $result = DB::transaction(function () use ($offering, $quiz, $actor, &$removedMedia) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            Gate::forUser($actor)->authorize('manageQuizzes', $offering);
            $quiz = $this->managedQuiz($offering, $quiz)->lockForUpdate()->firstOrFail();
            $old = $this->snapshot($quiz);

            if ($quiz->attempts()->exists()) {
                $quiz->update(['status' => 'closed']);
                $this->audit->log('quiz.closed', 'learning', $quiz, $old, $this->snapshot($quiz->refresh()), $actor->id);

                return $quiz;
            }

            $removedMedia = $quiz->questions()->with('mediaFile')->get()->pluck('mediaFile')->filter();
            $quiz->questions()->delete();
            $quiz->delete();
            $this->audit->log('quiz.deleted', 'learning', $quiz, $old, null, $actor->id);

            return null;
        });

        foreach ($removedMedia as $media) {
            if (! $this->mediaStorage->isAttached($media)) {
                $this->mediaStorage->delete($media, $actor);
            }
        }

        return $result;
    }

    public function publish(CourseOffering $offering, Quiz $quiz, User $actor): Quiz
    {
        Gate::forUser($actor)->authorize('manageQuizzes', $offering);

        return DB::transaction(function () use ($offering, $quiz, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            Gate::forUser($actor)->authorize('manageQuizzes', $offering);
            $quiz = $this->managedQuiz($offering, $quiz)->with('questions.options')->lockForUpdate()->firstOrFail();
            $section = $offering->sections()->lockForUpdate()->findOrFail($quiz->course_section_id);

            if (! $section->is_published) {
                throw ValidationException::withMessages([
                    'course_section_id' => 'Terbitkan bagian kelas terlebih dahulu sebelum menerbitkan kuis.',
                ]);
            }

            if ($quiz->questions->isEmpty()) {
                throw ValidationException::withMessages([
                    'questions' => 'Tambahkan sedikitnya satu soal sebelum menerbitkan kuis.',
                ]);
            }

            foreach ($quiz->questions as $question) {
                $this->validateQuestionForPublishing($question);
            }

            if ($quiz->status === 'closed') {
                throw ValidationException::withMessages([
                    'status' => 'Kuis yang sudah ditutup tidak dapat diterbitkan kembali.',
                ]);
=======
        $quiz = $this->find($offering, $quiz);

        return DB::transaction(function () use ($quiz, $offering, $data, $actor) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
            $old = $this->snapshot($quiz);

            if (array_key_exists('course_section_id', $data)) {
                $quiz->course_section_id = $this->resolveSection($offering, $data['course_section_id'])->id;
            }

            $quiz->fill(Arr::only($data, [
                'title',
                'description',
                'open_at',
                'close_at',
                'duration_minutes',
                'max_attempts',
                'shuffle_questions',
                'shuffle_options',
                'result_visibility',
            ]));
            $quiz->save();
            $this->audit->log('quiz.updated', 'academic', $quiz, $old, $this->snapshot($quiz->refresh()), $actor->id);

            return $quiz->load(['section', 'creator', 'questions.options', 'questions.mediaFile']);
        });
    }

    public function publish(Quiz $quiz, User $actor): Quiz
    {
        return DB::transaction(function () use ($quiz, $actor) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
            if (! $quiz->questions()->exists()) {
                throw ValidationException::withMessages(['quiz' => 'Kuis harus memiliki minimal satu soal sebelum diterbitkan.']);
>>>>>>> develop
            }

            $old = $this->snapshot($quiz);
            $quiz->update(['status' => 'published']);
<<<<<<< HEAD
            $this->audit->log('quiz.published', 'learning', $quiz, $old, $this->snapshot($quiz->refresh()), $actor->id);

            return $quiz->load(['section', 'questions.options']);
        });
    }

    public function close(CourseOffering $offering, Quiz $quiz, User $actor): Quiz
    {
        Gate::forUser($actor)->authorize('manageQuizzes', $offering);

        return DB::transaction(function () use ($offering, $quiz, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            Gate::forUser($actor)->authorize('manageQuizzes', $offering);
            $quiz = $this->managedQuiz($offering, $quiz)->lockForUpdate()->firstOrFail();
            $old = $this->snapshot($quiz);
            $quiz->update(['status' => 'closed']);
            $this->audit->log('quiz.closed', 'learning', $quiz, $old, $this->snapshot($quiz->refresh()), $actor->id);

            return $quiz->load('section');
        });
    }

    private function managedQuiz(CourseOffering $offering, Quiz $quiz): Builder
    {
        return Quiz::query()
            ->whereKey($quiz->id)
            ->whereHas('section', fn ($sections) => $sections
                ->where('course_offering_id', $offering->id)
                ->whereNull('deleted_at'));
    }

    /** @param array<string, mixed> $data */
    private function validateWindow(array $data): void
    {
        $openAt = $data['open_at'] ?? null;
        $closeAt = $data['close_at'] ?? null;

        if ($openAt && $closeAt
            && CarbonImmutable::parse((string) $closeAt)->lessThanOrEqualTo(CarbonImmutable::parse((string) $openAt))) {
            throw ValidationException::withMessages([
                'close_at' => 'Waktu akhir harus setelah waktu mulai.',
            ]);
        }
    }

    /** @param array<string, mixed> $data */
    private function validateValues(array $data): void
    {
        $duration = filter_var($data['duration_minutes'] ?? null, FILTER_VALIDATE_INT);
        if ($duration === false || $duration < 1 || $duration > 32767) {
            throw ValidationException::withMessages([
                'duration_minutes' => 'Durasi kuis harus antara 1 sampai 32.767 menit.',
            ]);
        }

        $attempts = filter_var($data['max_attempts'] ?? null, FILTER_VALIDATE_INT);
        if ($attempts === false || $attempts < 1 || $attempts > 10) {
            throw ValidationException::withMessages([
                'max_attempts' => 'Jumlah percobaan harus antara 1 sampai 10.',
            ]);
        }

        $visibility = $data['result_visibility'] ?? 'after_close';
        if (! in_array($visibility, Quiz::RESULT_VISIBILITIES, true)) {
            throw ValidationException::withMessages([
                'result_visibility' => 'Tampilan hasil kuis tidak valid.',
            ]);
        }
    }

    private function validateQuestionForPublishing(QuizQuestion $question): void
    {
        $options = $question->options;
        $correctCount = $options->where('is_correct', true)->count();

        if ($question->question_type === 'multiple_choice' && ($options->count() < 2 || $correctCount !== 1)) {
            throw ValidationException::withMessages([
                'questions' => 'Setiap soal pilihan ganda harus memiliki sedikitnya dua pilihan dan tepat satu jawaban benar.',
            ]);
        }

        if ($question->question_type === 'true_false' && ($options->count() !== 2 || $correctCount !== 1)) {
            throw ValidationException::withMessages([
                'questions' => 'Setiap soal benar atau salah harus memiliki dua pilihan dan tepat satu jawaban benar.',
            ]);
        }

        if ($question->question_type === 'essay' && $options->isNotEmpty()) {
            throw ValidationException::withMessages([
                'questions' => 'Soal esai tidak boleh memiliki pilihan jawaban.',
            ]);
        }
    }

    private function sameValue(string $field, mixed $current, mixed $incoming): bool
    {
        if (in_array($field, ['open_at', 'close_at'], true)) {
            if ($current === null || $incoming === null || $incoming === '') {
                return $current === null && ($incoming === null || $incoming === '');
            }

            return CarbonImmutable::parse((string) $current)->equalTo(CarbonImmutable::parse((string) $incoming));
        }

        if (in_array($field, ['shuffle_questions', 'shuffle_options'], true)) {
            return (bool) $current === filter_var($incoming, FILTER_VALIDATE_BOOLEAN);
        }

        return (string) $current === (string) $incoming;
    }

    /** @return array<string, mixed> */
    private function snapshot(Quiz $quiz): array
    {
        return Arr::only($quiz->getAttributes(), [...self::FIELDS, 'status', 'created_by']);
=======
            $this->audit->log('quiz.published', 'academic', $quiz, $old, $this->snapshot($quiz->refresh()), $actor->id);

            return $quiz->load(['section', 'creator', 'questions.options', 'questions.mediaFile']);
        });
    }

    public function close(Quiz $quiz, User $actor): Quiz
    {
        return DB::transaction(function () use ($quiz, $actor) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
            $old = $this->snapshot($quiz);
            $quiz->update(['status' => 'closed']);
            $this->audit->log('quiz.closed', 'academic', $quiz, $old, $this->snapshot($quiz->refresh()), $actor->id);

            return $quiz->load(['section', 'creator', 'questions.options', 'questions.mediaFile']);
        });
    }

    public function delete(Quiz $quiz, User $actor): void
    {
        DB::transaction(function () use ($quiz, $actor) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
            if ($quiz->attempts()->exists()) {
                throw ValidationException::withMessages(['quiz' => 'Kuis yang sudah memiliki attempt tidak dapat dihapus.']);
            }

            $old = $this->snapshot($quiz);
            $quiz->questions()->delete();
            $quiz->delete();
            $this->audit->log('quiz.deleted', 'academic', $quiz, $old, null, $actor->id);
        });
    }

    private function resolveSection(CourseOffering $offering, string $sectionId): CourseSection
    {
        return $offering->sections()->whereKey($sectionId)->firstOrFail();
    }

    private function snapshot(Quiz $quiz): array
    {
        return Arr::only($quiz->getAttributes(), [
            'course_section_id',
            'title',
            'description',
            'open_at',
            'close_at',
            'duration_minutes',
            'max_attempts',
            'shuffle_questions',
            'shuffle_options',
            'result_visibility',
            'status',
            'created_by',
        ]);
>>>>>>> develop
    }
}
