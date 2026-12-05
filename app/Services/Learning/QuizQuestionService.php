<?php

namespace App\Services\Learning;

use App\Models\CourseOffering;
use App\Models\MediaFile;
use App\Models\Quiz;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Storage\MediaStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class QuizQuestionService
{
    private const FIELDS = ['question_text', 'question_type', 'points', 'position'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MediaStorage $mediaStorage,
    ) {}

    /** @return Collection<int, QuizQuestion> */
    public function list(Quiz $quiz, User $viewer): Collection
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        Gate::forUser($viewer)->authorize('manageQuizzes', $offering);

        return $this->managedQuiz($quiz, $offering)
            ->firstOrFail()
            ->questions()
            ->with(['options', 'mediaFile'])
            ->get();
    }

    public function find(Quiz $quiz, QuizQuestion $question, User $viewer): QuizQuestion
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        Gate::forUser($viewer)->authorize('manageQuizzes', $offering);

        return $this->managedQuiz($quiz, $offering)
            ->firstOrFail()
            ->questions()
            ->whereKey($question->id)
            ->with(['options', 'mediaFile'])
            ->firstOrFail();
    }

    public function create(CourseOffering $offering, Quiz $quiz, array $data, User $actor): QuizQuestion
    {
        Gate::forUser($actor)->authorize('manageQuizzes', $offering);
        $this->assertValidData($data);
        $uploaded = $this->storeImage($data, $actor);

        try {
            $question = DB::transaction(function () use ($offering, $quiz, $data, $actor, $uploaded) {
                $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
                Gate::forUser($actor)->authorize('manageQuizzes', $offering);
                $quiz = $this->managedQuiz($quiz, $offering)->lockForUpdate()->firstOrFail();
                $this->assertNoAttempts($quiz);
                $values = Arr::only($data, self::FIELDS);
                $values['position'] ??= ((int) $quiz->questions()->max('position')) + 1;
                $values['media_file_id'] = $uploaded?->id;

                $question = $quiz->questions()->create($values);
                $this->replaceOptions($question, $data['options'] ?? []);
                $this->audit->log(
                    'quiz_question.created',
                    'learning',
                    $question,
                    null,
                    $this->snapshot($question->load('options')),
                    $actor->id,
                );

                return $question->load(['options', 'mediaFile']);
            });
        } catch (Throwable $exception) {
            $this->cleanupUnattached($uploaded, $actor);
            throw $exception;
        }

        return $question;
    }

    public function update(
        CourseOffering $offering,
        Quiz $quiz,
        QuizQuestion $question,
        array $data,
        User $actor,
    ): QuizQuestion {
        Gate::forUser($actor)->authorize('manageQuizzes', $offering);
        $this->assertValidData($data, $question);
        $uploaded = $this->storeImage($data, $actor);
        $removed = null;

        try {
            $question = DB::transaction(function () use (
                $offering,
                $quiz,
                $question,
                $data,
                $actor,
                $uploaded,
                &$removed,
            ) {
                $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
                Gate::forUser($actor)->authorize('manageQuizzes', $offering);
                $quiz = $this->managedQuiz($quiz, $offering)->lockForUpdate()->firstOrFail();
                $question = $quiz->questions()->whereKey($question->id)->lockForUpdate()->firstOrFail();
                $question->load('options');
                $this->assertNoAttempts($quiz, $question, $data);
                $old = $this->snapshot($question);

                if ($uploaded !== null) {
                    $removed = $question->mediaFile;
                    $question->media_file_id = $uploaded->id;
                } elseif (filter_var($data['remove_image'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $removed = $question->mediaFile;
                    $question->media_file_id = null;
                }

                $question->fill(Arr::only($data, self::FIELDS))->save();
                if (array_key_exists('options', $data)) {
                    $this->replaceOptions($question, $data['options']);
                } elseif (($data['question_type'] ?? null) === 'essay' && $question->wasChanged('question_type')) {
                    $this->replaceOptions($question, []);
                }

                $this->audit->log(
                    'quiz_question.updated',
                    'learning',
                    $question,
                    $old,
                    $this->snapshot($question->refresh()->load('options')),
                    $actor->id,
                );

                return $question->load(['options', 'mediaFile']);
            });
        } catch (Throwable $exception) {
            $this->cleanupUnattached($uploaded, $actor);
            throw $exception;
        }

        $this->cleanupUnattached($removed, $actor);

        return $question;
    }

    public function delete(CourseOffering $offering, Quiz $quiz, QuizQuestion $question, User $actor): void
    {
        Gate::forUser($actor)->authorize('manageQuizzes', $offering);
        $removed = DB::transaction(function () use ($offering, $quiz, $question, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            Gate::forUser($actor)->authorize('manageQuizzes', $offering);
            $quiz = $this->managedQuiz($quiz, $offering)->lockForUpdate()->firstOrFail();
            $question = $quiz->questions()->whereKey($question->id)->lockForUpdate()->firstOrFail();
            $this->assertNoAttempts($quiz, $question);
            $old = $this->snapshot($question->load('options'));
            $media = $question->mediaFile;
            $question->delete();
            $this->audit->log('quiz_question.deleted', 'learning', $question, $old, null, $actor->id);

            return $media;
        });

        $this->cleanupUnattached($removed, $actor);
    }

    /** @param array<int, string> $orderedIds */
    public function reorder(Quiz $quiz, array $orderedIds, User $actor): void
    {
        $offering = $quiz->section?->courseOffering;
        abort_unless($offering !== null, 404);
        Gate::forUser($actor)->authorize('manageQuizzes', $offering);

        DB::transaction(function () use ($quiz, $offering, $orderedIds, $actor) {
            $offering = CourseOffering::query()->lockForUpdate()->findOrFail($offering->id);
            Gate::forUser($actor)->authorize('manageQuizzes', $offering);
            $quiz = $this->managedQuiz($quiz, $offering)->lockForUpdate()->firstOrFail();
            $this->assertNoAttempts($quiz);
            $questions = $quiz->questions()->lockForUpdate()->get(['id', 'position']);
            $currentIds = $questions->pluck('id')->all();

            if (count($orderedIds) !== count(array_unique($orderedIds))
                || count($orderedIds) !== count($currentIds)
                || array_diff($orderedIds, $currentIds) !== []
                || array_diff($currentIds, $orderedIds) !== []) {
                throw ValidationException::withMessages([
                    'ordered_ids' => 'Urutan harus memuat setiap soal kuis ini tepat satu kali.',
                ]);
            }

            $old = $questions->sortBy('position')->pluck('id')->values()->all();

            foreach ($orderedIds as $position => $id) {
                $quiz->questions()->whereKey($id)->update(['position' => $position + 1]);
            }

            $this->audit->log(
                'quiz_question.reordered',
                'learning',
                $quiz,
                ['ordered_ids' => $old],
                ['ordered_ids' => $orderedIds],
                $actor->id,
            );
        });
    }

    private function managedQuiz(Quiz $quiz, CourseOffering $offering): Builder
    {
        return Quiz::query()
            ->whereKey($quiz->id)
            ->whereHas('section', fn ($sections) => $sections
                ->where('course_offering_id', $offering->id)
                ->whereNull('deleted_at'));
    }

    private function assertNoAttempts(Quiz $quiz, ?QuizQuestion $question = null, array $data = []): void
    {
        if (! $quiz->attempts()->exists()) {
            return;
        }

        if ($question !== null && $this->isUnchanged($question, $data)) {
            return;
        }

        throw ValidationException::withMessages([
            'quiz' => 'Soal dan pilihan tidak dapat diubah setelah kuis memiliki percobaan.',
        ]);
    }

    /** @param array<string, mixed> $data */
    private function isUnchanged(QuizQuestion $question, array $data): bool
    {
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $current = $question->getAttribute($field);
                $incoming = $data[$field];
                $same = $field === 'points'
                    ? (float) $current === (float) $incoming
                    : (string) $current === (string) $incoming;

                if (! $same) {
                    return false;
                }
            }
        }

        if (array_key_exists('options', $data)) {
            $existing = $question->options->map(fn (QuizOption $option) => [
                'text' => $option->option_text,
                'is_correct' => (bool) $option->is_correct,
            ])->values()->all();
            $incoming = collect($data['options'])
                ->filter(fn (array $option) => filled($option['text'] ?? null))
                ->map(fn (array $option) => [
                    'text' => $option['text'],
                    'is_correct' => filter_var($option['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ])->values()->all();

            if ($existing !== $incoming) {
                return false;
            }
        }

        if (($data['image'] ?? null) instanceof UploadedFile
            || filter_var($data['remove_image'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return true;
    }

    /** @param array<string, mixed> $data */
    private function assertValidData(array $data, ?QuizQuestion $question = null): void
    {
        $type = $data['question_type'] ?? $question?->question_type;
        $points = $data['points'] ?? $question?->points;
        $options = $data['options'] ?? (
            $type === 'essay' && $question?->question_type !== 'essay'
                ? []
                : ($question?->options->map(fn (QuizOption $option) => [
                    'text' => $option->option_text,
                    'is_correct' => $option->is_correct,
                ])->all() ?? [])
        );
        $options = array_values(array_filter($options, fn (array $option) => filled($option['text'] ?? null)));
        $optionCount = count($options);
        $correctCount = collect($options)->filter(fn (array $option) => filter_var(
            $option['is_correct'] ?? false,
            FILTER_VALIDATE_BOOLEAN,
        ))->count();

        if (! in_array($type, QuizQuestion::TYPES, true)) {
            throw ValidationException::withMessages(['question_type' => 'Tipe soal tidak valid.']);
        }

        if (! is_numeric($points)
            || (float) $points <= 0
            || (float) $points > 9999.99
            || (float) number_format((float) $points, 2, '.', '') !== (float) $points) {
            throw ValidationException::withMessages(['points' => 'Poin soal harus lebih besar dari 0 dan maksimal memiliki dua angka desimal.']);
        }

        if ($type === 'multiple_choice' && ($optionCount < 2 || $correctCount !== 1)) {
            throw ValidationException::withMessages(['options' => 'Pilihan ganda harus memiliki sedikitnya dua pilihan dan tepat satu jawaban benar.']);
        }

        if ($type === 'true_false' && ($optionCount !== 2 || $correctCount !== 1)) {
            throw ValidationException::withMessages(['options' => 'Soal benar atau salah harus memiliki dua pilihan dan tepat satu jawaban benar.']);
        }

        if ($type === 'essay' && $optionCount > 0) {
            throw ValidationException::withMessages(['options' => 'Soal esai tidak menggunakan pilihan jawaban.']);
        }
    }

    /** @param array<int, array{text: string, is_correct?: bool|string|int}> $options */
    private function replaceOptions(QuizQuestion $question, array $options): void
    {
        $question->options()->delete();

        foreach (array_values(array_filter($options, fn (array $option) => filled($option['text'] ?? null))) as $position => $option) {
            $question->options()->create([
                'option_text' => $option['text'],
                'is_correct' => filter_var($option['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'position' => $position + 1,
            ]);
        }
    }

    /** @param array<string, mixed> $data */
    private function storeImage(array $data, User $actor): ?MediaFile
    {
        $image = $data['image'] ?? null;

        return $image instanceof UploadedFile
            ? $this->mediaStorage->store($image, 'quiz_asset', $actor)
            : null;
    }

    private function cleanupUnattached(?MediaFile $media, User $actor): void
    {
        if ($media !== null && $media->exists && ! $this->mediaStorage->isAttached($media)) {
            $this->mediaStorage->delete($media, $actor);
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(QuizQuestion $question): array
    {
        return [
            ...Arr::only($question->getAttributes(), [...self::FIELDS, 'quiz_id', 'media_file_id']),
            'options' => $question->relationLoaded('options')
                ? $question->options->map(fn (QuizOption $option) => [
                    'id' => $option->id,
                    'text' => $option->option_text,
                    'is_correct' => $option->is_correct,
                ])->all()
                : [],
        ];
    }
}
