@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        <section class="{{ $card }}">
            <p class="text-sm font-medium text-brand-500">{{ $offering->course->code }} · {{ $offering->course->name }} · Kelas {{ $offering->class_code }}</p>
            <h2 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">{{ $quiz->title }}</h2>
            @if ($quiz->description)
                <p class="mt-3 whitespace-pre-line text-sm text-gray-600 dark:text-gray-400">{{ $quiz->description }}</p>
            @endif
            <dl class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-800">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Durasi</dt>
                    <dd class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $quiz->duration_minutes }} menit</dd>
                </div>
                <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-800">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Percobaan</dt>
                    <dd class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $attempts_used }} dari {{ $quiz->max_attempts }}</dd>
                </div>
                <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-800">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Dibuka</dt>
                    <dd class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $quiz->open_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' ?? 'Sekarang' }}</dd>
                </div>
                <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-800">
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Ditutup</dt>
                    <dd class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $quiz->close_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' ?? 'Tidak ditentukan' }}</dd>
                </div>
            </dl>
            <p class="mt-4 text-sm text-gray-600 dark:text-gray-400">Jawaban tersimpan otomatis. Batas waktu ditentukan oleh server dan pengerjaan akan dikirim otomatis saat waktu habis.</p>
            <div class="mt-5 flex flex-wrap gap-3">
                @if ($in_progress_attempt)
                    <a href="{{ route('my-classes.quizzes.attempts.show', [$offering, $quiz, $in_progress_attempt]) }}" class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Lanjutkan kuis</a>
                @elseif ($is_open && $attempts_remaining > 0)
                    <form method="POST" action="{{ route('my-classes.quizzes.attempts.start', [$offering, $quiz]) }}">
                        @csrf
                        <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Mulai kuis</button>
                    </form>
                @elseif (! $is_open)
                    <span class="rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-600 dark:bg-white/10 dark:text-gray-300">Kuis belum dibuka atau sudah ditutup.</span>
                @else
                    <span class="rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-600 dark:bg-white/10 dark:text-gray-300">Batas percobaan telah tercapai.</span>
                @endif
                <a href="{{ route('my-classes.quizzes.index', $offering) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Kembali ke daftar kuis</a>
            </div>
        </section>
    </div>
@endsection
