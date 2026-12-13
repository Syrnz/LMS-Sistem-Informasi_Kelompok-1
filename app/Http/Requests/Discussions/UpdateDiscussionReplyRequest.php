<?php

namespace App\Http\Requests\Discussions;

use App\Models\DiscussionReply;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateDiscussionReplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $reply = $this->route('reply') ?? $this->route('discussion_reply');

        return $reply instanceof DiscussionReply
            && Gate::allows('update', $reply);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'min:1', 'max:3000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'content.required' => 'Isi balasan wajib diisi.',
            'content.min' => 'Isi balasan minimal 1 karakter.',
            'content.max' => 'Isi balasan maksimal 3.000 karakter.',
        ];
    }
}
