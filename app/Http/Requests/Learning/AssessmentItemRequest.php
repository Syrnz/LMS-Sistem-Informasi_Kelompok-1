<?php

namespace App\Http\Requests\Learning;

use App\Models\AssessmentItem;
use App\Models\CourseOffering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AssessmentItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('course_offering');

        return $offering instanceof CourseOffering
            && Gate::allows('manageGrading', $offering);
    }

    /** Form web mengirim satu pilihan "source" (assignment:{id} / quiz:{id}); dipecah menjadi dua kolom. */
    protected function prepareForValidation(): void
    {
        $source = $this->input('source');

        if (is_string($source) && str_contains($source, ':')) {
            [$type, $id] = explode(':', $source, 2);

            if ($type === 'assignment') {
                $this->merge(['assignment_id' => $id]);
            } elseif ($type === 'quiz') {
                $this->merge(['quiz_id' => $id]);
            }
        }
    }

    public function rules(): array
    {
        $updating = $this->isMethod('PUT') || $this->isMethod('PATCH');

        return [
            'name' => [$updating ? 'sometimes' : 'required', 'required', 'string', 'max:150'],
            'category' => ['sometimes', 'nullable', Rule::in(AssessmentItem::CATEGORIES)],
            'weight' => [$updating ? 'sometimes' : 'required', 'required', 'numeric', 'gt:0', 'max:100', 'decimal:0,2'],
            'max_score' => ['sometimes', 'nullable', 'numeric', 'gt:0', 'max:9999.99', 'decimal:0,2'],
            'assignment_id' => [$updating ? 'prohibited' : 'sometimes', 'nullable', 'uuid'],
            'quiz_id' => [$updating ? 'prohibited' : 'sometimes', 'nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama komponen wajib diisi.',
            'name.max' => 'Nama komponen maksimal 150 karakter.',
            'category.in' => 'Kategori tidak valid.',
            'weight.required' => 'Bobot wajib diisi.',
            'weight.numeric' => 'Bobot harus berupa angka.',
            'weight.gt' => 'Bobot harus lebih besar dari 0.',
            'weight.max' => 'Bobot maksimal 100%.',
            'weight.decimal' => 'Bobot maksimal 2 angka di belakang koma.',
            'max_score.numeric' => 'Nilai maksimum harus berupa angka.',
            'max_score.gt' => 'Nilai maksimum harus lebih besar dari 0.',
            'max_score.max' => 'Nilai maksimum terlalu besar.',
            'max_score.decimal' => 'Nilai maksimum maksimal 2 angka di belakang koma.',
            'assignment_id.uuid' => 'Tugas tidak valid.',
            'assignment_id.prohibited' => 'Sumber nilai tidak dapat diubah. Hapus komponen lalu buat ulang.',
            'quiz_id.uuid' => 'Kuis tidak valid.',
            'quiz_id.prohibited' => 'Sumber nilai tidak dapat diubah. Hapus komponen lalu buat ulang.',
        ];
    }
}
