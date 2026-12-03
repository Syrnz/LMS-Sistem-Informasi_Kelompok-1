<?php

namespace App\Http\Requests\Learning;

use App\Models\Quiz;
use App\Models\QuizQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class QuizQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quiz = $this->route('quiz');
        $question = $this->route('quiz_question');

        if (! $quiz instanceof Quiz && $question instanceof QuizQuestion) {
            $quiz = $question->quiz;
        }

        return $quiz instanceof Quiz
            && $quiz->section !== null
            && Gate::allows('manageContent', $quiz->section->courseOffering);
    }

    public function rules(): array
    {
        $updating = $this->isMethod('PUT') || $this->isMethod('PATCH');
        $purpose = config('lms.purposes.quiz_asset');
        $type = $this->input('question_type');

        return [
            'question_text' => [$updating ? 'sometimes' : 'required', 'required', 'string', 'max:20000'],
            'question_type' => [$updating ? 'sometimes' : 'required', 'required', Rule::in(['multiple_choice', 'true_false', 'essay'])],
            'points' => [$updating ? 'sometimes' : 'required', 'required', 'numeric', 'min:0', 'decimal:0,2'],
            'position' => ['sometimes', 'integer', 'min:1'],
            'options' => [
                $updating ? 'sometimes' : Rule::requiredIf(in_array($type, ['multiple_choice', 'true_false'], true)),
                'array',
                Rule::when($type === 'true_false', ['size:2']),
                Rule::when($type === 'multiple_choice', ['between:2,6']),
                Rule::prohibitedIf($type === 'essay'),
            ],
            'options.*.option_text' => ['required', 'string', 'max:5000'],
            'options.*.is_correct' => ['required', 'boolean'],
            'options.*.position' => ['sometimes', 'integer', 'min:1'],
            'image' => [
                'sometimes',
                'nullable',
                'image',
                'mimetypes:'.implode(',', $purpose['allowed_mimes']),
                'max:'.(int) $purpose['max_size_kb'],
            ],
        ];
    }
}
