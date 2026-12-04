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

<<<<<<< HEAD
        return $offering instanceof CourseOffering
            && (! $quiz instanceof Quiz || $quiz->section?->course_offering_id === $offering->id)
            && Gate::allows('manageQuizzes', $offering);
=======
        return $offering instanceof CourseOffering && Gate::allows('manageContent', $offering);
>>>>>>> develop
    }

    public function rules(): array
    {
        $updating = $this->isMethod('PUT') || $this->isMethod('PATCH');

        return [
            'course_section_id' => [$updating ? 'sometimes' : 'required', 'required', 'uuid', 'exists:course_sections,id'],
            'title' => [$updating ? 'sometimes' : 'required', 'required', 'string', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
<<<<<<< HEAD
            'duration_minutes' => [$updating ? 'sometimes' : 'required', 'required', 'integer', 'between:1,32767'],
            'open_at' => ['sometimes', 'nullable', 'date'],
            'close_at' => ['sometimes', 'nullable', 'date'],
            'max_attempts' => [
                $updating ? 'sometimes' : 'required',
                'required',
                'integer',
                'between:1,10',
            ],
            'shuffle_questions' => ['sometimes', 'boolean'],
            'shuffle_options' => ['sometimes', 'boolean'],
            'result_visibility' => ['sometimes', Rule::in(Quiz::RESULT_VISIBILITIES)],
        ];
    }

    public function messages(): array
    {
        return [
            'course_section_id.required' => 'Bagian kelas wajib dipilih.',
            'course_section_id.uuid' => 'Bagian kelas tidak valid.',
            'course_section_id.exists' => 'Bagian kelas tidak ditemukan.',
            'title.required' => 'Judul kuis wajib diisi.',
            'title.string' => 'Judul kuis harus berupa teks.',
            'title.max' => 'Judul kuis maksimal 200 karakter.',
            'description.string' => 'Deskripsi harus berupa teks.',
            'description.max' => 'Deskripsi maksimal 20.000 karakter.',
            'duration_minutes.required' => 'Durasi kuis wajib diisi.',
            'duration_minutes.integer' => 'Durasi kuis harus berupa bilangan bulat.',
            'duration_minutes.between' => 'Durasi kuis harus antara 1 sampai 32.767 menit.',
            'open_at.date' => 'Waktu mulai tidak valid.',
            'close_at.date' => 'Waktu akhir tidak valid.',
            'max_attempts.required' => 'Jumlah percobaan wajib diisi.',
            'max_attempts.integer' => 'Jumlah percobaan harus berupa bilangan bulat.',
            'max_attempts.between' => 'Jumlah percobaan harus antara 1 sampai 10.',
            'shuffle_questions.boolean' => 'Pilihan acak urutan soal tidak valid.',
            'shuffle_options.boolean' => 'Pilihan acak urutan jawaban tidak valid.',
            'result_visibility.in' => 'Tampilan hasil kuis tidak valid.',
        ];
    }

    /** @return array<int, callable> */
=======
            'open_at' => ['sometimes', 'nullable', 'date'],
            'close_at' => ['sometimes', 'nullable', 'date'],
            'duration_minutes' => [$updating ? 'sometimes' : 'required', 'required', 'integer', 'min:1'],
            'max_attempts' => [$updating ? 'sometimes' : 'required', 'required', 'integer', 'min:1'],
            'shuffle_questions' => ['sometimes', 'boolean'],
            'shuffle_options' => ['sometimes', 'boolean'],
            'result_visibility' => ['sometimes', Rule::in(['never', 'after_submit', 'after_close'])],
        ];
    }

>>>>>>> develop
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $quiz = $this->route('quiz');
<<<<<<< HEAD
            $sectionId = $this->input(
                'course_section_id',
                $quiz instanceof Quiz ? $quiz->course_section_id : null,
            );
            $offering = $this->route('course_offering');

            if ($offering instanceof CourseOffering
                && ! $offering->sections()->whereKey($sectionId)->exists()) {
                $validator->errors()->add('course_section_id', 'Bagian harus berasal dari kelas ini.');

                return;
            }

            $openValue = $this->exists('open_at')
                ? $this->input('open_at')
                : ($quiz instanceof Quiz ? $quiz->open_at : null);
            $closeValue = $this->exists('close_at')
                ? $this->input('close_at')
                : ($quiz instanceof Quiz ? $quiz->close_at : null);

            if ($openValue !== null && $closeValue !== null) {
                $openAt = CarbonImmutable::parse((string) $openValue);
                $closeAt = CarbonImmutable::parse((string) $closeValue);

                if ($closeAt->lessThanOrEqualTo($openAt)) {
                    $validator->errors()->add('close_at', 'Waktu akhir harus setelah waktu mulai.');
=======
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
>>>>>>> develop
                }
            }
        }];
    }
}
