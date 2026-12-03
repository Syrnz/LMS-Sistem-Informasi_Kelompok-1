<?php

namespace App\Services\Learning;

use App\Models\MediaFile;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Storage\MediaStorage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class QuizQuestionService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MediaStorage $mediaStorage,
    ) {}

    public function create(Quiz $quiz, array $data, User $actor): QuizQuestion
    {
        $this->assertEditable($quiz);
        $this->validateQuestionShape($data);

        $uploaded = isset($data['image']) ? $this->mediaStorage->store($data['image'], 'quiz_asset', $actor) : null;

        try {
            $question = DB::transaction(function () use ($quiz, $data, $uploaded, $actor) {
                $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
                $this->assertEditable($quiz);
                $position = $data['position'] ?? ((int) $quiz->questions()->max('position')) + 1;
                $question = $quiz->questions()->create([
                    'question_text' => $data['question_text'],
                    'question_type' => $data['question_type'],
                    'points' => $data['points'],
                    'position' => $position,
                    'media_file_id' => $uploaded?->id,
                ]);
                $this->saveOptions($question, $data);
                $this->audit->log('quiz_question.created', 'academic', $question, null, $this->questionSnapshot($question), $actor->id);

                return $question;
            });
        } catch (Throwable $exception) {
            if ($uploaded instanceof MediaFile) {
                $this->mediaStorage->delete($uploaded, $actor);
            }
            throw $exception;
        }

        return $question->load(['options', 'mediaFile']);
    }

    public function update(QuizQuestion $question, array $data, User $actor): QuizQuestion
    {
        $this->assertEditable($question->quiz);
        $existingOptions = $question->options->map(fn ($option) => [
            'option_text' => $option->option_text,
            'is_correct' => $option->is_correct,
            'position' => $option->position,
        ])->all();
        $targetType = $data['question_type'] ?? $question->question_type;
        $targetOptions = array_key_exists('options', $data)
            ? $data['options']
            : ($targetType === $question->question_type ? $existingOptions : []);
        $merged = array_replace([
            'question_text' => $question->question_text,
            'question_type' => $question->question_type,
            'points' => $question->points,
            'position' => $question->position,
            'options' => $targetOptions,
        ], $data);
        $this->validateQuestionShape($merged);

        $uploaded = isset($data['image']) ? $this->mediaStorage->store($data['image'], 'quiz_asset', $actor) : null;

        try {
            $question = DB::transaction(function () use ($question, $merged, $uploaded, $actor) {
                $question = QuizQuestion::query()->with('quiz')->lockForUpdate()->findOrFail($question->id);
                $this->assertEditable($question->quiz);
                $old = $this->questionSnapshot($question);

                $question->fill(Arr::only($merged, ['question_text', 'question_type', 'points', 'position']));
                if ($uploaded !== null) {
                    $oldMedia = $question->mediaFile;
                    $question->media_file_id = $uploaded->id;
                }
                $question->save();
                $this->saveOptions($question, $merged);
                $this->audit->log('quiz_question.updated', 'academic', $question, $old, $this->questionSnapshot($question->refresh()), $actor->id);

                if (isset($oldMedia) && $oldMedia instanceof MediaFile) {
                    $this->mediaStorage->delete($oldMedia, $actor);
                }

                return $question;
            });
        } catch (Throwable $exception) {
            if ($uploaded instanceof MediaFile) {
                $this->mediaStorage->delete($uploaded, $actor);
            }
            throw $exception;
        }

        return $question->load(['options', 'mediaFile']);
    }

    public function delete(QuizQuestion $question, User $actor): void
    {
        $this->assertEditable($question->quiz);

        DB::transaction(function () use ($question, $actor) {
            $question = QuizQuestion::query()->lockForUpdate()->findOrFail($question->id);
            $this->assertEditable($question->quiz);
            $old = $this->questionSnapshot($question);
            $media = $question->mediaFile;
            $question->options()->delete();
            $question->delete();
            $this->audit->log('quiz_question.deleted', 'academic', $question, $old, null, $actor->id);

            if ($media instanceof MediaFile) {
                $this->mediaStorage->delete($media, $actor);
            }
        });
    }

    public function reorder(Quiz $quiz, array $orderedIds, User $actor): void
    {
        $this->assertEditable($quiz);

        DB::transaction(function () use ($quiz, $orderedIds, $actor) {
            $quiz = Quiz::query()->lockForUpdate()->findOrFail($quiz->id);
            $this->assertEditable($quiz);
            $existing = $quiz->questions()->pluck('id')->map(fn ($id) => (string) $id)->all();
            if (count($orderedIds) !== count($existing) || count(array_diff($orderedIds, $existing)) !== 0) {
                throw ValidationException::withMessages(['ordered_ids' => 'Urutan harus memuat seluruh soal kuis tepat satu kali.']);
            }

            foreach (array_values($orderedIds) as $index => $questionId) {
                $quiz->questions()->whereKey($questionId)->update(['position' => $index + 1]);
            }
            $this->audit->log('quiz.questions_reordered', 'academic', $quiz, null, ['ordered_ids' => $orderedIds], $actor->id);
        });
    }

    private function assertEditable(Quiz $quiz): void
    {
        if ($quiz->attempts()->exists()) {
            throw ValidationException::withMessages(['quiz' => 'Isi soal dan kunci jawaban terkunci setelah kuis memiliki attempt.']);
        }
    }

    private function validateQuestionShape(array $data): void
    {
        $type = $data['question_type'] ?? null;
        $points = (float) ($data['points'] ?? -1);
        if ($points < 0) {
            throw ValidationException::withMessages(['points' => 'Poin soal tidak boleh negatif.']);
        }

        if ($type === 'essay') {
            if (! empty($data['options'])) {
                throw ValidationException::withMessages(['options' => 'Soal esai tidak boleh memiliki opsi.']);
            }

            return;
        }

        $options = $data['options'] ?? [];
        $minimum = $type === 'true_false' ? 2 : 2;
        $maximum = $type === 'true_false' ? 2 : 6;
        if (! is_array($options) || count($options) < $minimum || count($options) > $maximum) {
            throw ValidationException::withMessages(['options' => "Soal {$type} harus memiliki {$minimum}-{$maximum} opsi."]);
        }
        $correctCount = collect($options)->filter(fn ($option) => (bool) ($option['is_correct'] ?? false))->count();
        if ($correctCount !== 1) {
            throw ValidationException::withMessages(['options' => 'Soal objektif harus memiliki tepat satu kunci jawaban benar.']);
        }
    }

    private function saveOptions(QuizQuestion $question, array $data): void
    {
        if ($data['question_type'] === 'essay') {
            $question->options()->delete();

            return;
        }

        $question->options()->delete();
        foreach (array_values($data['options']) as $index => $option) {
            $question->options()->create([
                'option_text' => $option['option_text'],
                'is_correct' => (bool) ($option['is_correct'] ?? false),
                'position' => $option['position'] ?? ($index + 1),
            ]);
        }
    }

    private function questionSnapshot(QuizQuestion $question): array
    {
        $question->loadMissing(['options', 'mediaFile']);

        return [
            'question_text' => $question->question_text,
            'question_type' => $question->question_type,
            'points' => $question->points,
            'position' => $question->position,
            'media_file_id' => $question->media_file_id,
            'options' => $question->options->map(fn ($option) => [
                'id' => $option->id,
                'option_text' => $option->option_text,
                'is_correct' => $option->is_correct,
                'position' => $option->position,
            ])->all(),
        ];
    }
}
