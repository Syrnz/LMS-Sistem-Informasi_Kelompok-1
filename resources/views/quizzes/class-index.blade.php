@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white';
        $labels = ['draft' => 'Draf', 'published' => 'Terbit', 'closed' => 'Ditutup'];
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
                <a href="{{ route('my-classes.show', $courseOffering) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Kembali ke kelas</a>
            </div>
        </section>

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
