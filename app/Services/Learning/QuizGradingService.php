<?php

namespace App\Services\Learning;

use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class QuizGradingService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{status?: string|null, q?: string|null, page?: int|string|null, per_page?: int|string|null}  $filters
     * @return LengthAwarePaginator<int, QuizAttempt>
     */
    public function listAttemptsForGrading(Quiz $quiz, array $filters, User $actor): LengthAwarePaginator
    {
        $quiz->loadMissing('section.courseOffering');
        $offering = $quiz->section->courseOffering;
        abort_unless($offering !== null, 404);
        Gate::forUser($actor)->authorize('viewSubmissions', $offering);

        $query = QuizAttempt::query()
            ->where('quiz_id', $quiz->id)
            ->whereIn('status', ['submitted', 'graded'])
            ->with(['student', 'answers.question']);

        $status = $filters['status'] ?? null;
        if ($status === 'needs_grading') {
            $query->where('status', 'submitted');
        } elseif ($status === 'graded') {
            $query->where('status', 'graded');
        }

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            if (mb_strlen($term) < 2) {
                throw ValidationException::withMessages([
                    'q' => 'Masukkan minimal 2 karakter untuk mencari mahasiswa.',
                ]);
            }

            $like = '%'.mb_strtolower($term).'%';
            $query->whereHas('student', function (Builder $students) use ($like) {
                $students->whereRaw('lower(nim) like ?', [$like])
                    ->orWhereRaw('lower(full_name) like ?', [$like]);
            });
        }

        return $query
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->paginate(
                min(100, max(1, (int) ($filters['per_page'] ?? 15))),
                ['*'],
                'page',
                max(1, (int) ($filters['page'] ?? 1)),
            )
            ->withQueryString();
    }

    public function gradeAnswer(
        QuizAnswer $answer,
        mixed $score,
        ?string $feedback,
        User $actor,
    ): QuizAnswer {
        $answer->loadMissing(['attempt.quiz.section.courseOffering', 'question']);
        $offering = $answer->attempt->quiz->section->courseOffering;
        Gate::forUser($actor)->authorize('manageGrading', $offering);

        return DB::transaction(function () use ($answer, $score, $feedback, $actor) {
            $attempt = QuizAttempt::query()->lockForUpdate()->findOrFail($answer->quiz_attempt_id);
            $targetAnswer = QuizAnswer::query()->with('question')->lockForUpdate()->findOrFail($answer->id);

            if ($targetAnswer->question->question_type !== 'essay') {
                throw ValidationException::withMessages([
                    'answer' => 'Hanya soal esai yang dapat dinilai secara manual.',
                ]);
            }

            $maxScore = (float) $targetAnswer->question->points;
            $numScore = filter_var($score, FILTER_VALIDATE_FLOAT);

            if ($score !== null && ($numScore === false || $numScore < 0 || $numScore > $maxScore)) {
                throw ValidationException::withMessages([
                    'score' => "Nilai harus berupa angka antara 0 sampai {$maxScore}.",
                ]);
            }

            $finalScore = $score === null ? null : round((float) $score, 2);
            $normalizedFeedback = $this->normalizeText($feedback);
            $now = CarbonImmutable::now('UTC');

            $old = $targetAnswer->only(['score', 'feedback', 'graded_by', 'graded_at']);
            $targetAnswer->fill([
                'score' => $finalScore,
                'feedback' => $normalizedFeedback,
                'graded_by' => $actor->id,
                'graded_at' => $now,
            ])->save();

            $this->audit->log(
                'quiz_answer.graded',
                'academic',
                $targetAnswer,
                $old,
                $targetAnswer->only(['score', 'feedback', 'graded_by', 'graded_at']),
                $actor->id,
            );

            $this->recalculateAttemptStatusAndScore($attempt);

            return $targetAnswer->fresh();
        });
    }

    /**
     * @param  array<int, array{quiz_answer_id: string, score: mixed, feedback?: string|null}>  $grades
     */
    public function gradeMany(QuizAttempt $attempt, array $grades, User $actor): QuizAttempt
    {
        $attempt->loadMissing('quiz.section.courseOffering');
        $offering = $attempt->quiz->section->courseOffering;
        Gate::forUser($actor)->authorize('manageGrading', $offering);

        if (count($grades) > 200) {
            throw ValidationException::withMessages([
                'grades' => 'Penilaian massal maksimal 200 baris.',
            ]);
        }

        return DB::transaction(function () use ($attempt, $grades, $actor) {
            $lockedAttempt = QuizAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            $now = CarbonImmutable::now('UTC');

            foreach ($grades as $index => $item) {
                $rowNum = $index + 1;
                $answerId = $item['quiz_answer_id'] ?? null;

                $answer = QuizAnswer::query()
                    ->where('quiz_attempt_id', $lockedAttempt->id)
                    ->where('id', $answerId)
                    ->with('question')
                    ->lockForUpdate()
                    ->first();

                if ($answer === null) {
                    throw ValidationException::withMessages([
                        "grades.{$index}.quiz_answer_id" => "Jawaban pada baris {$rowNum} tidak ditemukan pada percobaan kuis ini.",
                    ]);
                }

                if ($answer->question->question_type !== 'essay') {
                    throw ValidationException::withMessages([
                        "grades.{$index}.quiz_answer_id" => "Jawaban pada baris {$rowNum} bukan merupakan soal esai.",
                    ]);
                }

                $maxScore = (float) $answer->question->points;
                $score = $item['score'] ?? null;
                $numScore = filter_var($score, FILTER_VALIDATE_FLOAT);

                if ($score !== null && ($numScore === false || $numScore < 0 || $numScore > $maxScore)) {
                    throw ValidationException::withMessages([
                        "grades.{$index}.score" => "Nilai pada baris {$rowNum} harus berupa angka antara 0 sampai {$maxScore}.",
                    ]);
                }

                $finalScore = $score === null ? null : round((float) $score, 2);
                $normalizedFeedback = $this->normalizeText($item['feedback'] ?? null);

                $old = $answer->only(['score', 'feedback', 'graded_by', 'graded_at']);
                $answer->fill([
                    'score' => $finalScore,
                    'feedback' => $normalizedFeedback,
                    'graded_by' => $actor->id,
                    'graded_at' => $now,
                ])->save();

                $this->audit->log(
                    'quiz_answer.graded',
                    'academic',
                    $answer,
                    $old,
                    $answer->only(['score', 'feedback', 'graded_by', 'graded_at']),
                    $actor->id,
                );
            }

            $this->recalculateAttemptStatusAndScore($lockedAttempt);

            return $lockedAttempt->fresh(['answers.question', 'answers.grader']);
        });
    }

    public function bestScoreFor(Quiz $quiz, Student $student): ?float
    {
        $best = QuizAttempt::query()
            ->where('quiz_id', $quiz->id)
            ->where('student_id', $student->id)
            ->where('status', 'graded')
            ->max('score');

        return $best !== null ? (float) $best : null;
    }

    private function recalculateAttemptStatusAndScore(QuizAttempt $attempt): void
    {
        $attempt->load(['quiz.questions', 'answers.question']);
        $answers = $attempt->answers->keyBy('quiz_question_id');

        $allEssaysGraded = true;
        $totalScore = 0.0;

        foreach ($attempt->quiz->questions as $question) {
            $ans = $answers->get($question->id);

            if ($question->question_type === 'essay') {
                if ($ans === null || $ans->score === null) {
                    $allEssaysGraded = false;
                } else {
                    $totalScore += (float) $ans->score;
                }
            } else {
                if ($ans !== null && $ans->score !== null) {
                    $totalScore += (float) $ans->score;
                }
            }
        }

        $newStatus = $allEssaysGraded ? 'graded' : 'submitted';
        $newScore = $allEssaysGraded ? round($totalScore, 2) : null;

        $old = Arr::only($attempt->getAttributes(), ['status', 'score']);
        $attempt->update([
            'status' => $newStatus,
            'score' => $newScore,
        ]);

        $this->audit->log(
            'quiz_attempt.score_recalculated',
            'academic',
            $attempt,
            $old,
            ['status' => $newStatus, 'score' => $newScore],
            null,
        );
    }

    private function normalizeText(mixed $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
