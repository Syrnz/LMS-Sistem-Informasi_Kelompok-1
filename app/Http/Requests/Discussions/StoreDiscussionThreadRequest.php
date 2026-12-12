<?php

namespace App\Http\Requests\Discussions;

use App\Models\CourseOffering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreDiscussionThreadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('course_offering');

        return $offering instanceof CourseOffering
            && Gate::allows('postDiscussion', $offering);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'content' => ['required', 'string', 'min:1', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul topik wajib diisi.',
            'title.string' => 'Judul topik harus berupa teks.',
            'title.min' => 'Judul topik minimal 3 karakter.',
            'title.max' => 'Judul topik maksimal 200 karakter.',
            'content.required' => 'Isi topik wajib diisi.',
            'content.string' => 'Isi topik harus berupa teks.',
            'content.min' => 'Isi topik minimal 1 karakter.',
            'content.max' => 'Isi topik maksimal 5.000 karakter.',
        ];
    }
}
