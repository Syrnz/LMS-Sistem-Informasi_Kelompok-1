@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white';
        $labels = ['draft' => 'Draf', 'published' => 'Terbit', 'closed' => 'Ditutup'];
        $attemptLabels = [
            'in_progress' => 'Sedang dikerjakan',
            'submitted' => 'Sudah dikumpulkan',
            'graded' => 'Sudah dinilai',
            'expired' => 'Kedaluwarsa',
        ];
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-brand-500">{{ $courseOffering->course->code }}  Kelas {{ $courseOffering->class_code }}</p>
                    <h2 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">{{ $courseOffering->course->name }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $courseOffering->semester->name }}</p>
                </div>
                <a href="{{ route($classRoute, $courseOffering) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Kembali ke kelas</a>
            </div>
        </section>

        @if ($canManage)
            <section class="{{ $card }}">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Tambah kuis</h2>
                @if ($sections->isEmpty())
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Tambahkan bagian kelas sebelum membuat kuis.</p>
                @else
                    <form method="POST" action="{{ route('my-classes.quizzes.store', $courseOffering) }}" class="mt-4 grid gap-4 md:grid-cols-2">
                        @csrf
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Bagian kelas
                            <select name="course_section_id" required class="{{ $input }}">
                                <option value="">Pilih bagian</option>
                                @foreach ($sections as $section)
                                    <option value="{{ $section->id }}" @selected(old('course_section_id') === $section->id)>{{ $section->title }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Judul
                            <input name="title" value="{{ old('title') }}" required maxlength="200" class="{{ $input }}">
                        </label>
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Durasi (menit)
                            <input name="duration_minutes" type="number" min="1" max="32767" value="{{ old('duration_minutes', 30) }}" required class="{{ $input }}">
                        </label>
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Jumlah percobaan
                            <input name="max_attempts" type="number" min="1" max="10" value="{{ old('max_attempts', 1) }}" required class="{{ $input }}">
                        </label>
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Waktu mulai (WIB)
                            <input name="open_at" type="datetime-local" value="{{ old('open_at') }}" class="{{ $input }}">
                        </label>
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Waktu akhir (WIB)
                            <input name="close_at" type="datetime-local" value="{{ old('close_at') }}" class="{{ $input }}">
                        </label>
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">Deskripsi
                            <textarea name="description" rows="3" maxlength="20000" class="{{ $input }}">{{ old('description') }}</textarea>
                        </label>
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">Tampilan hasil
                            <select name="result_visibility" class="{{ $input }}">
                                <option value="never" @selected(old('result_visibility', 'after_close') === 'never')>Tidak ditampilkan</option>
                                <option value="after_submit" @selected(old('result_visibility', 'after_close') === 'after_submit')>Setelah dikumpulkan</option>
                                <option value="after_close" @selected(old('result_visibility', 'after_close') === 'after_close')>Setelah kuis ditutup</option>
                            </select>
                        </label>
                        <div class="grid gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <label class="flex items-center gap-2">
                                <input type="hidden" name="shuffle_questions" value="0">
                                <input type="checkbox" name="shuffle_questions" value="1" @checked(old('shuffle_questions')) class="rounded border-gray-300">
                                Acak urutan soal
                            </label>
                            <label class="flex items-center gap-2">
                                <input type="hidden" name="shuffle_options" value="0">
                                <input type="checkbox" name="shuffle_options" value="1" @checked(old('shuffle_options')) class="rounded border-gray-300">
                                Acak urutan pilihan jawaban
                            </label>
                        </div>
                        <button class="w-fit rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Tambah kuis</button>
                    </form>
                @endif
            </section>
        @endif

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Daftar kuis</h2>
            <div class="mt-4 grid gap-3">
                @forelse ($items as $quiz)
                    <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="font-semibold text-gray-800 dark:text-white/90">{{ $quiz->title }}</h3>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $quiz->section->title }}  Tenggat: {{ $quiz->close_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Tidak ditentukan' }} WIB
                                </p>
                                @if (! $canManage && isset($quiz->student_attempts_count))
                                    @if ($quiz->latest_attempt_status)
                                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                            {{ $attemptLabels[$quiz->latest_attempt_status] ?? $quiz->latest_attempt_status }}
                                        </p>
                                    @endif
                                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                        Sisa percobaan: {{ max(0, $quiz->max_attempts - $quiz->student_attempts_count) }} dari {{ $quiz->max_attempts }}
                                    </p>
                                @endif
                            </div>
                            <span class="rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ $labels[$quiz->status] ?? $quiz->status }}</span>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <a href="{{ route('my-classes.quizzes.show', [$courseOffering, $quiz]) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Kelola kuis</a>
                            <a href="{{ route('my-classes.quizzes.grading.index', [$courseOffering, $quiz]) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Hasil & Penilaian</a>
                        </div>
                    </article>
                @empty
                    <p class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada kuis yang tersedia.</p>
                @endforelse
            </div>
        </section>
    </div>
@endsection
