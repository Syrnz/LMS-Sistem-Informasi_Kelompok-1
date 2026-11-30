<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use App\Services\Users\UserImportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImportUsersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(UserImportService::TYPES)],
            // extensions: periksa ekstensi saja; Excel di Windows kerap melaporkan MIME CSV yang tidak konsisten.
            'file' => ['required', 'file', 'extensions:csv,txt', 'max:'.(int) config('lms.import.max_kb', 512)],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Pilih jenis akun yang diimpor.',
            'type.in' => 'Jenis akun harus mahasiswa atau dosen.',
            'file.required' => 'Pilih file CSV terlebih dahulu.',
            'file.file' => 'Unggahan harus berupa file.',
            'file.extensions' => 'File harus berformat .csv (simpan dari Excel sebagai "CSV UTF-8").',
            'file.max' => 'Ukuran file maksimal :max KB.',
        ];
    }
}
