<?php

namespace App\Http\Requests\Learning;

<<<<<<< HEAD
use App\Models\CourseOffering;
=======
>>>>>>> develop
use App\Models\Quiz;
use App\Models\QuizQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
<<<<<<< HEAD
use Illuminate\Validation\Validator;
=======
>>>>>>> develop

class QuizQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $quiz = $this->route('quiz');
<<<<<<< HEAD
        $question = $this->route('question');
=======
        $question = $this->route('quiz_question');
>>>>>>> develop

        if (! $quiz instanceof Quiz && $question instanceof QuizQuestion) {
            $quiz = $question->quiz;
        }

<<<<<<< HEAD
        $offering = $this->route('course_offering');
        if (! $offering instanceof CourseOffering && $quiz instanceof Quiz) {
            $offering = $quiz->section?->courseOffering;
        }

        return $quiz instanceof Quiz
            && $offering instanceof CourseOffering
            && $quiz->section?->course_offering_id === $offering->id
            && Gate::allows('manageQuizzes', $offering)
            && (! $question instanceof QuizQuestion || $question->quiz_id === $quiz->id);
=======
        return $quiz instanceof Quiz
            && $quiz->section !== null
            && Gate::allows('manageContent', $quiz->section->courseOffering);
>>>>>>> develop
    }

    public function rules(): array
    {
<<<<<<< HEAD
        $updating = $this->route('question') instanceof QuizQuestion;
        $asset = config('lms.purposes.quiz_asset');

        return [
            'question_text' => [$updating ? 'sometimes' : 'required', 'required', 'string', 'max:20000'],
            'question_type' => [$updating ? 'sometimes' : 'required', 'required', Rule::in(QuizQuestion::TYPES)],
            'points' => [$updating ? 'sometimes' : 'required', 'required', 'numeric', 'gt:0', 'max:9999.99', 'decimal:0,2'],
            'position' => ['sometimes', 'integer', 'min:0'],
            'options' => ['sometimes', 'array', 'max:10'],
            'options.*.text' => ['nullable', 'string', 'max:2000'],
            'options.*.is_correct' => ['sometimes', 'boolean'],
            'image' => [
                'sometimes',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:'.(int) $asset['max_size_kb'],
            ],
            'remove_image' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'question_text.required' => 'Teks soal wajib diisi.',
            'question_text.string' => 'Teks soal harus berupa teks.',
            'question_text.max' => 'Teks soal maksimal 20.000 karakter.',
            'question_type.required' => 'Tipe soal wajib dipilih.',
            'question_type.in' => 'Tipe soal tidak valid.',
            'points.required' => 'Poin soal wajib diisi.',
            'points.numeric' => 'Poin soal harus berupa angka.',
            'points.gt' => 'Poin soal harus lebih besar dari 0.',
            'points.max' => 'Poin soal tidak boleh lebih dari 9.999,99.',
            'points.decimal' => 'Poin soal hanya boleh memiliki dua angka di belakang koma.',
            'options.array' => 'Pilihan jawaban harus berupa daftar.',
            'options.max' => 'Maksimal 10 pilihan jawaban.',
            'options.*.text.max' => 'Teks pilihan jawaban maksimal 2.000 karakter.',
            'options.*.is_correct.boolean' => 'Penanda jawaban benar tidak valid.',
            'image.image' => 'Gambar soal harus berupa gambar yang valid.',
            'image.mimes' => 'Gambar soal harus berformat JPG, PNG, atau WebP.',
            'image.max' => 'Ukuran gambar soal maksimal 5 MB.',
            'remove_image.boolean' => 'Pilihan penghapusan gambar tidak valid.',
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $question = $this->route('question');
            $type = $this->input(
                'question_type',
                $question instanceof QuizQuestion ? $question->question_type : null,
            );
            $options = $this->exists('options')
                ? $this->input('options', [])
                : ($type === 'essay'
                    ? []
                    : ($question instanceof QuizQuestion
                    ? $question->options->map(fn ($option) => [
                        'text' => $option->option_text,
                        'is_correct' => $option->is_correct,
                    ])->all()
                    : []));
            $options = array_values(array_filter(
                $options,
                fn ($option) => is_array($option) && filled($option['text'] ?? null),
            ));
            $optionCount = count($options);
            $correctCount = collect($options)->filter(fn ($option) => filter_var(
                $option['is_correct'] ?? false,
                FILTER_VALIDATE_BOOLEAN,
            ))->count();

            if ($type === 'multiple_choice' && ($optionCount < 2 || $correctCount !== 1)) {
                $validator->errors()->add('options', 'Pilihan ganda harus memiliki sedikitnya dua pilihan dan tepat satu jawaban benar.');
            } elseif ($type === 'true_false' && ($optionCount !== 2 || $correctCount !== 1)) {
                $validator->errors()->add('options', 'Soal benar atau salah harus memiliki dua pilihan dan tepat satu jawaban benar.');
            } elseif ($type === 'essay' && $optionCount > 0) {
                $validator->errors()->add('options', 'Soal esai tidak menggunakan pilihan jawaban.');
            }
        }];
    }
=======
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
>>>>>>> develop
}
