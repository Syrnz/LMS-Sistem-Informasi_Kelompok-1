<?php

namespace App\Http\Requests\Learning;

use App\Models\Quiz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ReorderQuizQuestionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quiz = $this->route('quiz');

        return $quiz instanceof Quiz
            && $quiz->section !== null
            && Gate::allows('manageContent', $quiz->section->courseOffering);
    }

    public function rules(): array
    {
        return [
            'ordered_ids' => ['required', 'array', 'min:1'],
            'ordered_ids.*' => ['required', 'uuid', 'distinct'],
        ];
    }
}
