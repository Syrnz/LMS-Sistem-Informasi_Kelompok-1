<?php

namespace App\Http\Requests\Learning;

use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class QuizAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $attempt = $this->route('quiz_attempt');
        $user = $this->user();

        return $attempt instanceof QuizAttempt
            && $user instanceof User
            && $user->hasRole('mahasiswa')
            && $user->student !== null
            && $attempt->student_id === $user->student->id;
    }

    public function rules(): array
    {
        return [
            'quiz_question_id' => ['required', 'uuid'],
            'quiz_option_id' => ['sometimes', 'nullable', 'uuid'],
            'answer_text' => ['sometimes', 'nullable', 'string', 'max:100000'],
        ];
    }
}
