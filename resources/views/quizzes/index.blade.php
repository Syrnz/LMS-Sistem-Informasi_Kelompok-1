@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Kuis dari seluruh kelas saya</h2>
            <div class="mt-4 grid gap-3">
                @forelse ($items as $quiz)
                    @php $offering = $quiz->section->courseOffering; @endphp
                    <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="font-semibold text-gray-800 dark:text-white/90">{{ $quiz->title }}</h3>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $offering->course->code }} · {{ $offering->course->name }} · Kelas {{ $offering->class_code }}
                                </p>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $quiz->duration_minutes }} menit · Maks. {{ $quiz->max_attempts }} percobaan
                                </p>
                            </div>
                            <span class="rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-700 dark:bg-white/10 dark:text-gray-300">
                                {{ $quiz->status === 'draft' ? 'Draf' : ($quiz->status === 'published' ? 'Terbit' : 'Ditutup') }}
                            </span>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-3">
                            @if ($isStudent)
                                <a href="{{ route('my-classes.quizzes.show', [$offering, $quiz]) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Lihat informasi dan kerjakan</a>
                            @else
                                <a href="{{ route('my-classes.quizzes.index', $offering) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Kelola kuis</a>
                            @endif
                            <a href="{{ route('my-classes.show', $offering) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Buka kelas</a>
                        </div>
                    </article>
                @empty
                    <p class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">Tidak ada kuis yang tersedia.</p>
                @endforelse
            </div>
            @if ($items->hasPages())
                <div class="mt-4">{{ $items->links() }}</div>
            @endif
        </section>
    </div>
@endsection
