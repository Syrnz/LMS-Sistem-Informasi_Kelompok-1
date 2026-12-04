@php
    $currentOptions = $question?->options ?? collect();
    $currentType = $question?->question_type ?? 'multiple_choice';
    $formAction = $question
        ? route('my-classes.quizzes.questions.update', [$courseOffering, $quiz, $question])
        : route('my-classes.quizzes.questions.store', [$courseOffering, $quiz]);
@endphp
<form method="POST" action="{{ $formAction }}" enctype="multipart/form-data" class="grid gap-4 rounded-xl border border-gray-200 p-4 dark:border-gray-800" x-data="{ type: '{{ $currentType }}' }">
    @csrf
    @if ($question)
        @method('PUT')
    @endif
    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Teks soal
        <textarea name="question_text" rows="3" required maxlength="20000" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">{{ old('question_text', $question?->question_text) }}</textarea>
    </label>
    <div class="grid gap-4 md:grid-cols-2">
        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Tipe soal
            <select name="question_type" x-model="type" required class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                <option value="multiple_choice">Pilihan ganda</option>
                <option value="true_false">Benar atau salah</option>
                <option value="essay">Esai</option>
            </select>
        </label>
        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Poin (lebih dari 0)
            <input name="points" type="number" min="0.01" max="9999.99" step="0.01" required value="{{ old('points', $question?->points ?? '1.00') }}" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
        </label>
        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Urutan (opsional)
            <input name="position" type="number" min="0" value="{{ old('position', $question?->position) }}" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
        </label>
    </div>
    <div class="grid gap-3 md:grid-cols-2">
        @foreach (range(0, 3) as $position)
            @php($option = $currentOptions->get($position))
            <label x-show="type !== 'essay' && (type !== 'true_false' || {{ $position }} < 2)" class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                Pilihan {{ $position + 1 }}
                <input name="options[{{ $position }}][text]" value="{{ old('options.'.$position.'.text', $option?->option_text) }}" maxlength="2000" x-bind:disabled="type === 'essay' || (type === 'true_false' && {{ $position }} > 1)" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                <span class="flex items-center gap-2 text-xs">
                    <input type="hidden" name="options[{{ $position }}][is_correct]" value="0" x-bind:disabled="type === 'essay' || (type === 'true_false' && {{ $position }} > 1)">
                    <input type="checkbox" name="options[{{ $position }}][is_correct]" value="1" @checked(old('options.'.$position.'.is_correct', $option?->is_correct)) x-bind:disabled="type === 'essay' || (type === 'true_false' && {{ $position }} > 1)" class="rounded border-gray-300">
                    Jawaban benar
                </span>
            </label>
        @endforeach
    </div>
    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Gambar soal (opsional, JPG/PNG/WebP, maks. 5 MB)
        <input name="image" type="file" accept="image/jpeg,image/png,image/webp" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
    </label>
    @if ($question?->mediaFile)
        <div class="flex flex-wrap items-center gap-3 text-sm text-gray-600 dark:text-gray-400">
            <a href="{{ route('media.download', $question->mediaFile) }}" class="text-brand-600 hover:underline dark:text-brand-400">{{ $question->mediaFile->original_name }}</a>
            <label class="flex items-center gap-2">
                <input type="checkbox" name="remove_image" value="1" class="rounded border-gray-300">
                Hapus gambar saat menyimpan
            </label>
        </div>
    @endif
    <button class="w-fit rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">
        {{ $question ? 'Simpan perubahan soal' : 'Tambah soal' }}
    </button>
</form>
