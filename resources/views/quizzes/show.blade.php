@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white';
        $hasAttempts = (int) ($quiz->attempts_count ?? 0) > 0;
        $statusLabels = ['draft' => 'Draf', 'published' => 'Terbit', 'closed' => 'Ditutup'];
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-brand-500">{{ $courseOffering->course->code }} · {{ $quiz->section->title }}</p>
                    <h2 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">{{ $quiz->title }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Durasi {{ $quiz->duration_minutes }} menit · Waktu mulai: {{ $quiz->open_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Tidak ditentukan' }} WIB · Tenggat: {{ $quiz->close_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Tidak ditentukan' }} WIB
                    </p>
                </div>
                @if ($canManage)
                    <span class="rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ $statusLabels[$quiz->status] ?? $quiz->status }}</span>
                @else
                    <span class="rounded-full bg-green-100 px-3 py-1 text-xs text-green-800 dark:bg-green-900/30 dark:text-green-200">Tersedia</span>
                @endif
            </div>
            @if ($quiz->description)
                <p class="mt-4 whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">{{ $quiz->description }}</p>
            @endif
            @if ($canManage)
                <div class="mt-4 flex flex-wrap gap-3 border-t border-gray-200 pt-4 dark:border-gray-800">
                    <a href="{{ route('my-classes.quizzes.index', $courseOffering) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Kembali ke daftar kuis</a>
                    <span class="text-sm text-gray-500 dark:text-gray-400">{{ $quiz->attempts_count }} percobaan tersimpan</span>
                </div>
            @else
                <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">Jumlah percobaan maksimum: {{ $quiz->max_attempts }}.</p>
            @endif
        </section>

        @if ($canManage)
            <section class="{{ $card }}">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Pengaturan kuis</h2>
                @if ($hasAttempts)
                    <p class="mt-2 text-sm text-amber-700 dark:text-amber-300">Pengaturan waktu, durasi, jumlah percobaan, dan bagian kelas terkunci karena kuis sudah memiliki percobaan.</p>
                @endif
                <form method="POST" action="{{ route('my-classes.quizzes.update', [$courseOffering, $quiz]) }}" class="mt-4 grid gap-4 md:grid-cols-2">
                    @csrf @method('PUT')
                    @unless ($hasAttempts)
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Bagian kelas
                            <select name="course_section_id" required class="{{ $input }}">
                                @foreach ($sections as $section)
                                    <option value="{{ $section->id }}" @selected($quiz->course_section_id === $section->id)>{{ $section->title }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endunless
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Judul
                        <input name="title" value="{{ $quiz->title }}" required maxlength="200" class="{{ $input }}">
                    </label>
                    @unless ($hasAttempts)
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Durasi (menit)
                            <input name="duration_minutes" type="number" min="1" max="32767" value="{{ $quiz->duration_minutes }}" required class="{{ $input }}">
                        </label>
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Jumlah percobaan
                            <input name="max_attempts" type="number" min="1" max="10" value="{{ $quiz->max_attempts }}" required class="{{ $input }}">
                        </label>
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Waktu mulai (WIB)
                            <input name="open_at" type="datetime-local" value="{{ $quiz->open_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i') }}" class="{{ $input }}">
                        </label>
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Waktu akhir (WIB)
                            <input name="close_at" type="datetime-local" value="{{ $quiz->close_at?->setTimezone('Asia/Jakarta')->format('Y-m-d\TH:i') }}" class="{{ $input }}">
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">
                            <input type="hidden" name="shuffle_questions" value="0">
                            <input type="checkbox" name="shuffle_questions" value="1" @checked($quiz->shuffle_questions) class="rounded border-gray-300">
                            Acak urutan soal
                        </label>
                        <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">
                            <input type="hidden" name="shuffle_options" value="0">
                            <input type="checkbox" name="shuffle_options" value="1" @checked($quiz->shuffle_options) class="rounded border-gray-300">
                            Acak urutan pilihan jawaban
                        </label>
                    @endunless
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Tampilan hasil
                        <select name="result_visibility" class="{{ $input }}">
                            <option value="never" @selected($quiz->result_visibility === 'never')>Tidak ditampilkan</option>
                            <option value="after_submit" @selected($quiz->result_visibility === 'after_submit')>Setelah dikumpulkan</option>
                            <option value="after_close" @selected($quiz->result_visibility === 'after_close')>Setelah kuis ditutup</option>
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">Deskripsi
                        <textarea name="description" rows="3" maxlength="20000" class="{{ $input }}">{{ $quiz->description }}</textarea>
                    </label>
                    <button class="w-fit rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Simpan perubahan</button>
                </form>

                @if ($quiz->status === 'draft')
                    <form method="POST" action="{{ route('my-classes.quizzes.publish', [$courseOffering, $quiz]) }}" class="mt-4">
                        @csrf
                        <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Terbitkan kuis</button>
                    </form>
                @elseif ($quiz->status === 'published')
                    <form method="POST" action="{{ route('my-classes.quizzes.close', [$courseOffering, $quiz]) }}" class="mt-4">
                        @csrf
                        <button class="rounded-lg border border-amber-300 px-4 py-2 text-sm font-medium text-amber-700 dark:border-amber-700 dark:text-amber-300">Tutup kuis</button>
                    </form>
                @endif
            </section>

            <section class="{{ $card }}">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Soal dan pratinjau</h2>
                @if ($hasAttempts)
                    <p class="mt-2 text-sm text-amber-700 dark:text-amber-300">Soal dan pilihan jawaban dikunci setelah percobaan pertama.</p>
                @else
                    <div class="mt-4">
                        @include('quizzes._question-form', ['question' => null, 'courseOffering' => $courseOffering, 'quiz' => $quiz])
                    </div>
                @endif
                <div class="mt-5 grid gap-4">
                    @forelse ($quiz->questions as $question)
                        <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-medium uppercase text-gray-500 dark:text-gray-400">Soal {{ $loop->iteration }} · {{ ['multiple_choice' => 'Pilihan ganda', 'true_false' => 'Benar atau salah', 'essay' => 'Esai'][$question->question_type] ?? $question->question_type }} · {{ number_format((float) $question->points, 2, ',', '.') }} poin</p>
                                    <p class="mt-2 whitespace-pre-line text-sm text-gray-800 dark:text-white/90">{{ $question->question_text }}</p>
                                    @if ($question->mediaFile)
                                        <a href="{{ route('media.download', $question->mediaFile) }}" class="mt-2 inline-flex text-sm text-brand-600 hover:underline dark:text-brand-400">{{ $question->mediaFile->original_name }}</a>
                                    @endif
                                </div>
                                @unless ($hasAttempts)
                                    <form method="POST" action="{{ route('my-classes.quizzes.questions.destroy', [$courseOffering, $quiz, $question]) }}" onsubmit="return confirm('Hapus soal ini?')">
                                        @csrf @method('DELETE')
                                        <button class="text-sm font-medium text-red-600 hover:underline dark:text-red-400">Hapus soal</button>
                                    </form>
                                @endunless
                            </div>
                            @if ($question->options->isNotEmpty())
                                <ul class="mt-3 grid gap-2 text-sm text-gray-700 dark:text-gray-300">
                                    @foreach ($question->options as $option)
                                        <li class="rounded-lg bg-gray-50 px-3 py-2 dark:bg-white/5">
                                            {{ $option->option_text }}
                                            @if ($option->is_correct)
                                                <span class="ml-2 text-xs font-medium text-green-700 dark:text-green-300">Jawaban benar</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            @unless ($hasAttempts)
                                <details class="mt-4">
                                    <summary class="cursor-pointer text-sm font-medium text-brand-600 dark:text-brand-400">Ubah soal</summary>
                                    <div class="mt-3">
                                        @include('quizzes._question-form', ['question' => $question, 'courseOffering' => $courseOffering, 'quiz' => $quiz])
                                    </div>
                                </details>
                            @endunless
                        </article>
                    @empty
                        <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada soal. Tambahkan soal sebelum menerbitkan kuis.</p>
                    @endforelse
                </div>
            </section>
        @endif
    </div>
@endsection
