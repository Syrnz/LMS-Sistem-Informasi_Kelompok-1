<?php

namespace App\Http\Requests\Discussions;

use App\Models\DiscussionThread;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateDiscussionThreadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $thread = $this->route('discussion');

        return $thread instanceof DiscussionThread
            && Gate::allows('update', $thread);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:200'],
            'content' => ['sometimes', 'required', 'string', 'min:1', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul topik wajib diisi.',
            'title.min' => 'Judul topik minimal 3 karakter.',
            'title.max' => 'Judul topik maksimal 200 karakter.',
            'content.required' => 'Isi topik wajib diisi.',
            'content.min' => 'Isi topik minimal 1 karakter.',
            'content.max' => 'Isi topik maksimal 5.000 karakter.',
        ];
    }
}
