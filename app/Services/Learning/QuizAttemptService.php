<?php

namespace App\Services\Learning;

use App\Models\Enrollment;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuizAttemptService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function infoForStudent(Quiz $quiz, User $actor): array
    {
        $student = $this->studentProfile($actor);
        $quiz = Quiz::query()
            ->whereKey($quiz->id)
            ->with(['section.courseOffering.course'])
            ->firstOrFail();
        $this->assertCanAccessQuiz($quiz, $student);

        if ($quiz->status !== 'published') {
            abort(404);
        }

        $attemptsUsed = QuizAttempt::query()
            ->where('quiz_id', $quiz->id)
            ->where('student_id', $student->id)
            ->count();
        $inProgress = QuizAttempt::query()
            ->where('quiz_id', $quiz->id)
            ->where('student_id', $student->id)
            ->where('status', 'in_progress')
            ->with('quiz')
            ->orderByDesc('attempt_number')
            ->first();
        $now = CarbonImmutable::now('UTC');
        if ($inProgress !== null && $now->greaterThanOrEqualTo($this->deadlineFor($inProgress, $quiz))) {
            $inProgress = null;
        }

        return [
            'quiz' => $quiz,
            'attempts_used' => $attemptsUsed,
            'attempts_remaining' => max(0, $quiz->max_attempts - $attemptsUsed),
            'in_progress_attempt' => $inProgress,
            'is_open' => ($quiz->open_at === null || ! $now->lessThan($quiz->open_at))
                && ($quiz->close_at === null || $now->lessThan($quiz->close_at)),
        ];
    }

    public function startOrResume(Quiz $quiz, User $actor): QuizAttempt
    {
        $student = $this->studentProfile($actor);

        return DB::transaction(function () use ($quiz, $actor, $student) {
            $quiz = Quiz::query()
                ->with(['section.courseOffering'])
                ->lockForUpdate()
                ->findOrFail($quiz->id);
            $this->assertCanAccessQuiz($quiz, $student, true);

            if ($quiz->status !== 'published') {
                throw ValidationException::withMessages(['quiz' => 'Kuis ini tidak sedang menerima percobaan.']);
            }

            $now = CarbonImmutable::now('UTC');
            $attempt = QuizAttempt::query()
                ->where('quiz_id', $quiz->id)
                ->where('student_id', $student->id)
                ->where('status', 'in_progress')
                ->orderByDesc('attempt_number')
                ->lockForUpdate()
                ->first();

            if ($attempt !== null && $now->greaterThanOrEqualTo($this->deadlineFor($attempt, $quiz))) {
                $this->finalizeLocked($attempt, true, $actor);
                $attempt = null;
            }

            if ($attempt !== null) {
                return $this->loadAttemptForStudent($attempt);
            }

            $this->assertWithinQuizWindow($quiz, $now);
            $lastAttemptNumber = (int) QuizAttempt::query()
                ->where('quiz_id', $quiz->id)
                ->where('student_id', $student->id)
                ->max('attempt_number');

            if ($lastAttemptNumber >= $quiz->max_attempts) {
                throw ValidationException::withMessages(['quiz' => 'Batas jumlah percobaan kuis telah tercapai.']);
            }

            $questions = $quiz->questions()->with('options')->get();
            $questionOrder = $questions->pluck('id')->map(fn ($id) => (string) $id)->all();
            if ($quiz->shuffle_questions) {
                shuffle($questionOrder);
            }

            $optionOrders = [];
            foreach ($questions as $question) {
                $optionIds = $question->options->pluck('id')->map(fn ($id) => (string) $id)->all();
                if ($quiz->shuffle_options) {
                    shuffle($optionIds);
                }
                $optionOrders[$question->id] = $optionIds;
            }

            $attempt = QuizAttempt::query()->create([
                'quiz_id' => $quiz->id,
                'student_id' => $student->id,
                'attempt_number' => $lastAttemptNumber + 1,
                'started_at' => $now,
                'status' => 'in_progress',
                'question_order' => $questionOrder,
                'option_orders' => $optionOrders,
            ]);
            $this->audit->log(
                'quiz_attempt.started',
                'academic',
                $attempt,
                null,
                ['quiz_id' => $quiz->id, 'attempt_number' => $attempt->attempt_number],
                $actor->id,
            );

            return $this->loadAttemptForStudent($attempt);
        });
    }

    public function getForStudent(QuizAttempt $attempt, User $actor): QuizAttempt
    {
        $student = $this->studentProfile($actor);
        $attempt->loadMissing(['quiz.section.courseOffering']);
        $this->assertOwner($attempt, $student);

        if ($attempt->status === 'in_progress') {
            $this->assertCanAccessQuiz($attempt->quiz, $student);
            if (CarbonImmutable::now('UTC')->greaterThanOrEqualTo($this->deadlineFor($attempt, $attempt->quiz))) {
                $this->expireAttempt($attempt->id);
            }
        }

        return $this->loadAttemptForStudent($attempt->fresh());
    }

    public function saveAnswer(QuizAttempt $attempt, array $payload, User $actor): QuizAnswer
    {
        $student = $this->studentProfile($actor);
        $this->assertOwner($attempt, $student);
        $expired = false;

        $answer = DB::transaction(function () use ($attempt, $payload, $actor, $student, &$expired) {
            $attempt = QuizAttempt::query()
                ->lockForUpdate()
                ->findOrFail($attempt->id);
            $this->assertOwner($attempt, $student);

            if ($attempt->status !== 'in_progress') {
                throw ValidationException::withMessages(['attempt' => 'Percobaan kuis ini sudah tidak dapat diubah.']);
            }

            $attempt->load('quiz.section.courseOffering');
            $this->assertCanAccessQuiz($attempt->quiz, $student);
            $now = CarbonImmutable::now('UTC');

            if ($now->greaterThanOrEqualTo($this->deadlineFor($attempt, $attempt->quiz))) {
                $this->finalizeLocked($attempt, true, $actor);
                $expired = true;

                return new QuizAnswer;
            }

            $question = QuizQuestion::query()
                ->whereKey($payload['quiz_question_id'])
                ->where('quiz_id', $attempt->quiz_id)
                ->with('options')
                ->first();
            if ($question === null) {
                throw ValidationException::withMessages([
                    'quiz_question_id' => 'Soal tidak termasuk dalam kuis percobaan ini.',
                ]);
            }

            $optionId = $payload['quiz_option_id'] ?? null;
            $answerText = $payload['answer_text'] ?? null;
            if ($question->question_type === 'essay') {
                if ($optionId !== null) {
                    throw ValidationException::withMessages(['quiz_option_id' => 'Soal esai tidak menerima pilihan jawaban.']);
                }
            } else {
                if ($answerText !== null && $answerText !== '') {
                    throw ValidationException::withMessages(['answer_text' => 'Soal objektif hanya menerima pilihan jawaban.']);
                }
                if ($optionId !== null && ! $question->options->contains('id', $optionId)) {
                    throw ValidationException::withMessages([
                        'quiz_option_id' => 'Pilihan jawaban tidak termasuk dalam soal ini.',
                    ]);
                }
            }

            $answer = QuizAnswer::query()
                ->where('quiz_attempt_id', $attempt->id)
                ->where('quiz_question_id', $question->id)
                ->lockForUpdate()
                ->first();
            $old = $answer?->only(['quiz_option_id', 'answer_text']);
            $answer ??= new QuizAnswer([
                'quiz_attempt_id' => $attempt->id,
                'quiz_question_id' => $question->id,
            ]);
            $answer->fill([
                'quiz_option_id' => $optionId,
                'answer_text' => $answerText,
                'is_correct' => null,
                'score' => null,
                'graded_by' => null,
                'graded_at' => null,
                'feedback' => null,
            ]);
            $answer->save();
            $this->audit->log(
                'quiz_answer.saved',
                'academic',
                $answer,
                $old,
                ['quiz_question_id' => $question->id],
                $actor->id,
            );

            return $answer;
        });

        if ($expired) {
            throw ValidationException::withMessages(['attempt' => 'Waktu pengerjaan telah habis. Jawaban sebelumnya telah dikirim otomatis.']);
        }

        return $answer;
    }

    public function submit(QuizAttempt $attempt, bool $isExpired = false, ?User $actor = null): QuizAttempt
    {
        $student = $actor === null ? null : $this->studentProfile($actor);
        if ($student !== null) {
            $this->assertOwner($attempt, $student);
        }

        return DB::transaction(function () use ($attempt, $isExpired, $actor, $student) {
            $attempt = QuizAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($student !== null) {
                $this->assertOwner($attempt, $student);
                $attempt->load('quiz.section.courseOffering');
                $this->assertCanAccessQuiz($attempt->quiz, $student);
            } else {
                $attempt->load('quiz');
            }

            if ($attempt->status !== 'in_progress') {
                return $this->loadAttemptForStudent($attempt);
            }

            $isExpired = $isExpired
                || CarbonImmutable::now('UTC')->greaterThanOrEqualTo($this->deadlineFor($attempt, $attempt->quiz));

            return $this->loadAttemptForStudent($this->finalizeLocked($attempt, $isExpired, $actor));
        });
    }

    public function expireDueAttempts(): int
    {
        $expiredCount = 0;
        QuizAttempt::query()
            ->where('status', 'in_progress')
            ->orderBy('id')
            ->chunkById(100, function ($attempts) use (&$expiredCount) {
                foreach ($attempts as $attempt) {
                    if ($this->expireAttempt($attempt->id)) {
                        $expiredCount++;
                    }
                }
            });

        return $expiredCount;
    }

    public function deadlineFor(QuizAttempt $attempt, ?Quiz $quiz = null): CarbonImmutable
    {
        $quiz ??= $attempt->quiz;
        $deadline = CarbonImmutable::instance($attempt->started_at)
            ->utc()
            ->addMinutes($quiz->duration_minutes);

        if ($quiz->close_at !== null && $quiz->close_at->lessThan($deadline)) {
            return $quiz->close_at->utc();
        }

        return $deadline;
    }

    private function expireAttempt(string $attemptId): bool
    {
        return DB::transaction(function () use ($attemptId) {
            $attempt = QuizAttempt::query()->lockForUpdate()->findOrFail($attemptId);
            if ($attempt->status !== 'in_progress') {
                return false;
            }
            $attempt->load('quiz');
            if (CarbonImmutable::now('UTC')->lessThan($this->deadlineFor($attempt, $attempt->quiz))) {
                return false;
            }

            $this->finalizeLocked($attempt, true, null);

            return true;
        });
    }

    private function finalizeLocked(QuizAttempt $attempt, bool $isExpired, ?User $actor): QuizAttempt
    {
        $attempt->load(['quiz.questions.options', 'answers']);
        $quiz = $attempt->quiz;
        $hasEssay = false;
        $totalScore = 0.0;
        $answers = $attempt->answers->keyBy('quiz_question_id');

        foreach ($quiz->questions as $question) {
            $answer = $answers->get($question->id);
            if ($question->question_type === 'essay') {
                $hasEssay = true;
                $answer ??= new QuizAnswer([
                    'quiz_attempt_id' => $attempt->id,
                    'quiz_question_id' => $question->id,
                    'answer_text' => null,
                ]);
                $answer->fill(['is_correct' => null, 'score' => null]);
                $answer->save();

                continue;
            }

            $isCorrect = $answer !== null
                && $answer->quiz_option_id !== null
                && $question->options->contains(
                    fn ($option) => $option->id === $answer->quiz_option_id && $option->is_correct,
                );
            $score = $isCorrect ? (float) $question->points : 0.0;
            $totalScore += $score;
            $answer ??= new QuizAnswer([
                'quiz_attempt_id' => $attempt->id,
                'quiz_question_id' => $question->id,
                'quiz_option_id' => null,
            ]);
            $answer->fill(['is_correct' => $isCorrect, 'score' => $score]);
            $answer->save();
        }

        $status = $isExpired ? 'expired' : ($hasEssay ? 'submitted' : 'graded');
        $score = $hasEssay ? null : round($totalScore, 2);
        $old = ['status' => $attempt->status, 'score' => $attempt->score];
        $attempt->update([
            'status' => $status,
            'submitted_at' => CarbonImmutable::now('UTC'),
            'score' => $score,
        ]);
        $this->audit->log(
            $isExpired ? 'quiz_attempt.expired' : 'quiz_attempt.submitted',
            'academic',
            $attempt,
            $old,
            ['status' => $status, 'score' => $score, 'contains_essay' => $hasEssay],
            $actor?->id,
        );

        return $attempt->fresh(['quiz.questions.options', 'quiz.questions.mediaFile', 'answers']);
    }

    private function loadAttemptForStudent(QuizAttempt $attempt): QuizAttempt
    {
        $attempt->load([
            'quiz.questions.options',
            'quiz.questions.mediaFile',
            'answers',
        ]);

        $questionPositions = array_flip($attempt->question_order ?? []);
        $questions = $attempt->quiz->questions
            ->sortBy(fn (QuizQuestion $question) => $questionPositions[$question->id] ?? PHP_INT_MAX)
            ->values();
        $optionOrders = $attempt->option_orders ?? [];

        foreach ($questions as $question) {
            $optionPositions = array_flip($optionOrders[$question->id] ?? []);
            $question->setRelation(
                'options',
                $question->options
                    ->sortBy(fn ($option) => $optionPositions[$option->id] ?? PHP_INT_MAX)
                    ->values(),
            );
        }

        $attempt->quiz->setRelation('questions', $questions);

        return $attempt;
    }

    private function studentProfile(User $actor): Student
    {
        if (! $actor->hasRole('mahasiswa') || $actor->student === null) {
            throw new AuthorizationException('Fitur ini hanya tersedia untuk mahasiswa.');
        }

        return $actor->student;
    }

    private function assertOwner(QuizAttempt $attempt, Student $student): void
    {
        if ($attempt->student_id !== $student->id) {
            throw new AuthorizationException('Percobaan kuis ini bukan milik Anda.');
        }
    }

    private function assertCanAccessQuiz(Quiz $quiz, Student $student, bool $lockEnrollment = false): void
    {
        $quiz->loadMissing('section.courseOffering');
        $offering = $quiz->section?->courseOffering;
        if ($offering === null || $offering->status !== 'active') {
            throw new AuthorizationException('Kuis hanya dapat diakses melalui kelas yang aktif.');
        }

        $enrollmentQuery = Enrollment::query()
            ->where('course_offering_id', $offering->id)
            ->where('student_id', $student->id);
        if ($lockEnrollment) {
            $enrollmentQuery->lockForUpdate();
        }
        $enrollment = $enrollmentQuery->first();

        if ($enrollment === null || $enrollment->status !== 'active') {
            throw new AuthorizationException('Enrollment aktif diperlukan untuk mengakses kuis ini.');
        }
    }

    private function assertWithinQuizWindow(Quiz $quiz, CarbonImmutable $now): void
    {
        if ($quiz->open_at !== null && $now->lessThan($quiz->open_at)) {
            throw ValidationException::withMessages(['quiz' => 'Kuis ini belum dibuka.']);
        }

        if ($quiz->close_at !== null && $now->greaterThanOrEqualTo($quiz->close_at)) {
            throw ValidationException::withMessages(['quiz' => 'Waktu pengerjaan kuis telah ditutup.']);
        }
    }
}
