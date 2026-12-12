<?php

namespace App\Http\Requests\Discussions;

use App\Models\DiscussionThread;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreDiscussionReplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $thread = $this->route('discussion');

        return $thread instanceof DiscussionThread
            && $thread->courseOffering !== null
            && Gate::allows('postDiscussion', $thread->courseOffering);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'min:1', 'max:3000'],
            'parent_reply_id' => ['nullable', 'uuid'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'content.required' => 'Isi balasan wajib diisi.',
            'content.string' => 'Isi balasan harus berupa teks.',
            'content.min' => 'Isi balasan minimal 1 karakter.',
            'content.max' => 'Isi balasan maksimal 3.000 karakter.',
            'parent_reply_id.uuid' => 'Balasan induk tidak valid.',
        ];
    }
}
