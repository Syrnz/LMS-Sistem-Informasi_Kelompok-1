@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $typeLabels = ['multiple_choice' => 'Pilihan ganda', 'true_false' => 'Benar atau salah', 'essay' => 'Esai'];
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
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Kuis dari kelas yang saya ikuti</h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Dikelompokkan berdasarkan tenggat penutupan kuis.</p>
            <div class="mt-4 grid gap-3">
                @forelse ($quizzes as $quiz)
                    <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <h3 class="font-semibold text-gray-800 dark:text-white/90">{{ $quiz->title }}</h3>
                                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $quiz->section->title }} �� Tenggat: {{ $quiz->close_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Tidak ditentukan' }} WIB</p>
                            </div>
                            <span class="rounded-full bg-green-100 px-3 py-1 text-xs text-green-800 dark:bg-green-900/30 dark:text-green-200">{{ $attemptLabels[$quiz->latest_attempt_status ?? ''] ?? 'Belum dikerjakan' }}</span>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <a href="{{ route('my-classes.quizzes.show', [$quiz->section->courseOffering, $quiz]) }}" class="mt-3 inline-flex text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Lihat detail kuis</a>
                        </div>
                    </article>
                @empty
                    <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada kuis yang tersedia.</p>
                @endforelse
            </div>
        </section>
    </div>
@endsection
