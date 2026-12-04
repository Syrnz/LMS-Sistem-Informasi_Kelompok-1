<?php

namespace Database\Factories;

use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;
use InvalidArgumentException;
use RuntimeException;

/**
 * @extends Factory<QuizAnswer>
 */
class QuizAnswerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quiz_attempt_id' => fn () => QuizAttempt::query()->value('id')
                ?? throw new RuntimeException('Buat attempt kuis sebelum membuat jawaban melalui factory.'),
            'quiz_question_id' => fn () => QuizQuestion::query()->value('id')
                ?? throw new RuntimeException('Buat soal kuis sebelum membuat jawaban melalui factory.'),
            'quiz_option_id' => null,
            'answer_text' => fake()->sentence(),
            'is_correct' => null,
            'score' => null,
            'graded_by' => null,
            'graded_at' => null,
            'feedback' => null,
        ];
    }

    public function forAttemptAndQuestion(QuizAttempt $attempt, QuizQuestion $question): static
    {
        if ($attempt->quiz_id !== $question->quiz_id) {
            throw new InvalidArgumentException('Attempt dan soal harus berasal dari kuis yang sama.');
        }

        return $this->state([
            'quiz_attempt_id' => $attempt->id,
            'quiz_question_id' => $question->id,
        ]);
    }
}
