@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')
        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-sm font-medium text-brand-500">{{ $item->course->code }} · Kelas {{ $item->class_code }}</p>
                    <h2 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">Kuis {{ $item->course->name }}</h2>
                </div>
                <a href="{{ route('my-classes.show', $item) }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Kembali ke kelas</a>
            </div>
            @if ($isContentManager)
                <form method="POST" action="{{ route('my-classes.quizzes.store', $item) }}" class="mt-5 grid gap-4 rounded-xl bg-gray-50 p-4 md:grid-cols-2 dark:bg-white/5">
                    @csrf
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                        Bagian kelas
                        <select name="course_section_id" required class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                            @foreach ($item->sections as $section)
                                <option value="{{ $section->id }}">{{ $section->title }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                        Judul kuis
                        <input name="title" required maxlength="200" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300 md:col-span-2">
                        Instruksi
                        <textarea name="description" rows="2" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900"></textarea>
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                        Durasi (menit)
                        <input name="duration_minutes" type="number" min="1" required value="30" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                        Maksimal percobaan
                        <input name="max_attempts" type="number" min="1" required value="1" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="shuffle_questions" value="1" class="rounded border-gray-300"> Acak urutan soal
                    </label>
                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" name="shuffle_options" value="1" class="rounded border-gray-300"> Acak urutan opsi
                    </label>
                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                        Tampilan hasil
                        <select name="result_visibility" class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900">
                            <option value="after_close">Setelah kuis ditutup</option>
                            <option value="after_submit">Setelah dikirim</option>
                            <option value="never">Tidak pernah</option>
                        </select>
                    </label>
                    <button class="h-fit w-fit self-end rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Buat kuis</button>
                </form>
            @endif
            <div class="mt-4 grid gap-3">
                @forelse ($items as $quiz)
                    <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="font-semibold text-gray-800 dark:text-white/90">{{ $quiz->title }}</h3>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $quiz->questions_count ?? $quiz->questions->count() }} soal · {{ $quiz->duration_minutes }} menit · {{ $quiz->status }}
                                </p>
                            </div>
                            @if ($isContentManager)
                                <div class="flex flex-wrap gap-2">
                                    @if ($quiz->status === 'draft')
                                        <form method="POST" action="{{ route('my-classes.quizzes.publish', [$item, $quiz]) }}">
                                            @csrf
                                            <button class="rounded-lg border border-green-300 px-3 py-2 text-xs text-green-700 dark:border-green-800 dark:text-green-300">Terbitkan</button>
                                        </form>
                                    @elseif ($quiz->status === 'published')
                                        <form method="POST" action="{{ route('my-classes.quizzes.close', [$item, $quiz]) }}">
                                            @csrf
                                            <button class="rounded-lg border border-amber-300 px-3 py-2 text-xs text-amber-700 dark:border-amber-800 dark:text-amber-300">Tutup</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('my-classes.quizzes.destroy', [$item, $quiz]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="rounded-lg border border-red-300 px-3 py-2 text-xs text-red-700 dark:border-red-800 dark:text-red-300">Hapus</button>
                                    </form>
                                </div>
                            @else
                                <a href="{{ route('my-classes.quizzes.show', [$item, $quiz]) }}" class="rounded-lg border border-brand-300 px-3 py-2 text-xs font-medium text-brand-700 dark:border-brand-800 dark:text-brand-300">Lihat kuis</a>
                            @endif
                        </div>
                    </article>
                @empty
                    <p class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada kuis pada kelas ini.</p>
                @endforelse
            </div>
        </section>
    </div>
@endsection
