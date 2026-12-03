<?php

namespace App\Http\Requests\Learning;

use App\Models\CourseOffering;
use App\Models\Quiz;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class QuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('course_offering');
        $quiz = $this->route('quiz');

        if (! $offering instanceof CourseOffering && $quiz instanceof Quiz) {
            $offering = $quiz->section?->courseOffering;
        }

        return $offering instanceof CourseOffering && Gate::allows('manageContent', $offering);
    }

    public function rules(): array
    {
        $updating = $this->isMethod('PUT') || $this->isMethod('PATCH');

        return [
            'course_section_id' => [$updating ? 'sometimes' : 'required', 'required', 'uuid', 'exists:course_sections,id'],
            'title' => [$updating ? 'sometimes' : 'required', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'open_at' => ['sometimes', 'nullable', 'date'],
            'close_at' => ['sometimes', 'nullable', 'date'],
            'duration_minutes' => [$updating ? 'sometimes' : 'required', 'required', 'integer', 'min:1'],
            'max_attempts' => [$updating ? 'sometimes' : 'required', 'required', 'integer', 'min:1'],
            'shuffle_questions' => ['sometimes', 'boolean'],
            'shuffle_options' => ['sometimes', 'boolean'],
            'result_visibility' => ['sometimes', Rule::in(['never', 'after_submit', 'after_close'])],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $quiz = $this->route('quiz');
            $offering = $this->route('course_offering');

            if (! $offering instanceof CourseOffering && $quiz instanceof Quiz) {
                $offering = $quiz->section?->courseOffering;
            }

            if (! $offering instanceof CourseOffering) {
                return;
            }

            $sectionId = $this->input('course_section_id', $quiz instanceof Quiz ? $quiz->course_section_id : null);
            if (! $offering->sections()->whereKey($sectionId)->exists()) {
                $validator->errors()->add('course_section_id', 'Bagian harus berasal dari kelas ini.');
            }

            $openValue = $this->exists('open_at')
                ? $this->input('open_at')
                : ($quiz instanceof Quiz ? $quiz->open_at?->toIso8601String() : null);
            $closeValue = $this->exists('close_at')
                ? $this->input('close_at')
                : ($quiz instanceof Quiz ? $quiz->close_at?->toIso8601String() : null);

            if ($openValue !== null && $openValue !== '' && $closeValue !== null && $closeValue !== '') {
                $openAt = CarbonImmutable::parse((string) $openValue, 'Asia/Jakarta')->utc();
                $closeAt = CarbonImmutable::parse((string) $closeValue, 'Asia/Jakarta')->utc();
                if ($closeAt->lessThanOrEqualTo($openAt)) {
                    $validator->errors()->add('close_at', 'Waktu tutup kuis harus setelah waktu buka.');
                }
            }
        }];
    }
}
