<?php

namespace App\Http\Requests\Learning;

use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class QuizAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $attempt = $this->route('quiz_attempt') ?? $this->route('attempt');
        $user = $this->user();

        if (! $attempt instanceof QuizAttempt || ! $user instanceof User
            || ! $user->hasRole('mahasiswa') || $user->student === null
            || $attempt->student_id !== $user->student->id) {
            return false;
        }

        $attempt->loadMissing('quiz.section.courseOffering');
        $offering = $attempt->quiz?->section?->courseOffering;

        return $offering !== null && Gate::forUser($user)->allows('attemptQuiz', $offering);
    }

    public function rules(): array
    {
        return [
            'quiz_option_id' => ['sometimes', 'nullable', 'uuid'],
            'answer_text' => ['sometimes', 'nullable', 'string', 'max:100000'],
        ];
    }

    public function messages(): array
    {
        return [
            'quiz_option_id.uuid' => 'Pilihan jawaban tidak valid.',
            'answer_text.string' => 'Jawaban esai harus berupa teks.',
            'answer_text.max' => 'Jawaban esai maksimal 100.000 karakter.',
        ];
    }
}
