@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $statusLabels = ['draft' => 'Draf', 'published' => 'Terbit', 'closed' => 'Ditutup'];
        $attemptLabels = [
            'in_progress' => 'Sedang dikerjakan',
            'submitted' => 'Sudah dikumpulkan',
            'graded' => 'Sudah dinilai',
            'expired' => 'Kedaluwarsa',
        ];
        $visibilityLabels = [
            'never' => 'Tidak ditampilkan',
            'after_submit' => 'Setelah dikumpulkan',
            'after_close' => 'Setelah kuis ditutup',
        ];
        $jakarta = fn ($date) => $date?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i');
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
                        Durasi {{ $quiz->duration_minutes }} menit · {{ $quiz->questions()->count() }} soal
                    </p>
                </div>
                <span class="rounded-full bg-green-100 px-3 py-1 text-xs text-green-800 dark:bg-green-900/30 dark:text-green-200">
                    {{ $statusLabels[$quiz->status] ?? $quiz->status }}
                </span>
            </div>
            @if ($quiz->description)
                <p class="mt-4 whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">{{ $quiz->description }}</p>
            @endif
            <dl class="mt-4 grid gap-3 text-sm text-gray-700 sm:grid-cols-2 dark:text-gray-300">
                <div><dt class="text-gray-500 dark:text-gray-400">Waktu mulai</dt><dd>{{ $jakarta($quiz->open_at) ?? 'Tidak ditentukan' }} WIB</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">Waktu akhir</dt><dd>{{ $jakarta($quiz->close_at) ?? 'Tidak ditentukan' }} WIB</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">Jumlah percobaan</dt><dd>{{ $attempts_used }} dari {{ $quiz->max_attempts }} (sisa {{ $attempts_remaining }})</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">Tampilan hasil</dt><dd>{{ $visibilityLabels[$quiz->result_visibility] ?? $quiz->result_visibility }}</dd></div>
                <div><dt class="text-gray-500 dark:text-gray-400">Acak soal / jawaban</dt><dd>{{ $quiz->shuffle_questions ? 'Soal diacak' : 'Soal berurutan' }} · {{ $quiz->shuffle_options ? 'Jawaban diacak' : 'Jawaban berurutan' }}</dd></div>
            </dl>

            <div class="mt-5 border-t border-gray-200 pt-4 dark:border-gray-800">
                @if ($in_progress_attempt)
                    <a href="{{ route('my-classes.quizzes.take', [$courseOffering, $quiz, $in_progress_attempt]) }}"
                       class="inline-flex rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">
                        Lanjutkan pengerjaan
                    </a>
                @elseif ($can_start)
                    <form method="POST" action="{{ route('my-classes.quizzes.start', [$courseOffering, $quiz]) }}">
                        @csrf
                        <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">
                            Mulai percobaan
                        </button>
                    </form>
                @else
                    @php
                        $reason = match (true) {
                            ! $enrolled => 'Anda tidak terdaftar aktif pada kelas ini.',
                            $offering->status !== 'active' => 'Kelas ini tidak sedang berlangsung.',
                            $quiz->status !== 'published' => 'Kuis ini tidak sedang menerima percobaan.',
                            ! $is_open && $quiz->open_at !== null && $now->lessThan($quiz->open_at->utc()) => 'Kuis belum dibuka.',
                            ! $is_open => 'Waktu pengerjaan kuis telah berakhir.',
                            $attempts_used >= $quiz->max_attempts => 'Batas jumlah percobaan kuis telah tercapai.',
                            default => 'Kuis belum dapat dimulai.',
                        };
                    @endphp
                    <p class="text-sm text-amber-700 dark:text-amber-300">{{ $reason }}</p>
                @endif
            </div>
        </section>

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Riwayat percobaan</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-700 dark:text-gray-300">
                    <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="py-2 pr-4">Ke</th>
                            <th class="py-2 pr-4">Mulai</th>
                            <th class="py-2 pr-4">Dikumpulkan</th>
                            <th class="py-2 pr-4">Status</th>
                            <th class="py-2 pr-4">Skor</th>
                            <th class="py-2">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($attempts as $attempt)
                            <tr class="border-b border-gray-100 last:border-0 dark:border-gray-800">
                                <td class="py-2 pr-4">{{ $attempt->attempt_number }}</td>
                                <td class="py-2 pr-4">{{ $jakarta($attempt->started_at) ?? '-' }}</td>
                                <td class="py-2 pr-4">{{ $jakarta($attempt->submitted_at) ?? '-' }}</td>
                                <td class="py-2 pr-4">{{ $attemptLabels[$attempt->status] ?? $attempt->status }}</td>
                                <td class="py-2 pr-4">
                                    {{ $attempt->scoreVisible($now) ? number_format((float) $attempt->score, 2, ',', '.') : '-' }}
                                </td>
                                <td class="py-2">
                                    @if ($attempt->status === 'in_progress')
                                        <a href="{{ route('my-classes.quizzes.take', [$courseOffering, $quiz, $attempt]) }}" class="font-medium text-brand-600 hover:underline dark:text-brand-400">Lanjutkan</a>
                                    @else
                                        <a href="{{ route('my-classes.quizzes.result', [$courseOffering, $quiz, $attempt]) }}" class="font-medium text-brand-600 hover:underline dark:text-brand-400">Lihat hasil</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-6 text-center text-gray-500 dark:text-gray-400">Belum ada percobaan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
