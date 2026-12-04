@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $statusLabels = [
            'in_progress' => 'Sedang dikerjakan',
            'submitted' => 'Sudah dikumpulkan',
            'graded' => 'Sudah dinilai',
            'expired' => 'Kedaluwarsa',
        ];
        $typeLabels = ['multiple_choice' => 'Pilihan ganda', 'true_false' => 'Benar atau salah', 'essay' => 'Esai'];
        $now = \Carbon\CarbonImmutable::now('UTC');
        $canReview = $attempt->canReview($now);
        $scoreVisible = $attempt->scoreVisible($now);
        $visibilityLabels = [
            'never' => 'Hasil kuis ini tidak ditampilkan kepada mahasiswa.',
            'after_submit' => 'Hasil akan tersedia setelah jawaban dikumpulkan.',
            'after_close' => 'Hasil akan tersedia setelah kuis ditutup atau waktu akhir tercapai.',
        ];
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
                        Percobaan ke-{{ $attempt->attempt_number }} · Dikumpulkan:
                        {{ $attempt->submitted_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Belum dikumpulkan' }} WIB
                    </p>
                </div>
                <span class="rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-700 dark:bg-white/10 dark:text-gray-300">
                    {{ $statusLabels[$attempt->status] ?? $attempt->status }}
                </span>
            </div>

            <div class="mt-5 grid gap-4 border-t border-gray-200 pt-4 sm:grid-cols-3 dark:border-gray-800">
                <div>
                    <p class="text-xs uppercase text-gray-500 dark:text-gray-400">Skor</p>
                    <p class="mt-1 text-2xl font-semibold text-gray-800 dark:text-white/90">
                        {{ $scoreVisible ? number_format((float) $attempt->score, 2, ',', '.') : '—' }}
                    </p>
                </div>
                <div>
                    <p class="text-xs uppercase text-gray-500 dark:text-gray-400">Status hasil</p>
                    <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">{{ $canReview ? 'Dapat ditinjau' : 'Belum dapat ditinjau' }}</p>
                </div>
                <div class="flex items-end">
                    <a href="{{ route('my-classes.quizzes.show', [$courseOffering, $quiz]) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Kembali ke informasi kuis</a>
                </div>
            </div>

            @if (! $canReview)
                <div class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
                    {{ $visibilityLabels[$quiz->result_visibility] ?? 'Hasil belum dapat ditinjau.' }}
                    @if ($attempt->status === 'submitted')
                        Nilai esai akan diisi oleh dosen setelah penilaian.
                    @endif
                </div>
            @endif
        </section>

        @if ($attempt->status === 'in_progress')
            <section class="{{ $card }}">
                <p class="text-sm text-gray-700 dark:text-gray-300">Percobaan ini masih berlangsung.</p>
                <a href="{{ route('my-classes.quizzes.take', [$courseOffering, $quiz, $attempt]) }}" class="mt-3 inline-flex rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Lanjutkan pengerjaan</a>
            </section>
        @elseif ($canReview)
            <section class="{{ $card }}">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Tinjauan jawaban</h2>
                <div class="mt-4 grid gap-4">
                    @foreach ($quiz->questions as $question)
                        @php $answer = $answers->get($question->id); @endphp
                        <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                            <p class="text-xs font-medium uppercase text-gray-500 dark:text-gray-400">
                                Soal {{ $loop->iteration }} · {{ $typeLabels[$question->question_type] ?? $question->question_type }} · {{ number_format((float) $question->points, 2, ',', '.') }} poin
                            </p>
                            <p class="mt-2 whitespace-pre-line text-sm text-gray-800 dark:text-white/90">{{ $question->question_text }}</p>
                            @if ($question->mediaFile)
                                <img src="{{ route('media.download', $question->mediaFile) }}" alt="Gambar soal {{ $loop->iteration }}" class="mt-3 max-h-80 rounded-lg border border-gray-200 dark:border-gray-800">
                            @endif

                            @if ($question->question_type === 'essay')
                                <div class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700 dark:bg-white/5 dark:text-gray-300">
                                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Jawaban Anda</p>
                                    <p class="mt-1 whitespace-pre-line">{{ $answer?->answer_text ?: 'Tidak dijawab' }}</p>
                                </div>
                                <p class="mt-2 text-sm text-gray-700 dark:text-gray-300">
                                    Skor:
                                    <span class="font-medium">{{ $answer?->score !== null ? number_format((float) $answer->score, 2, ',', '.') : 'Menunggu penilaian dosen' }}</span>
                                </p>
                                @if ($answer?->feedback)
                                    <p class="mt-1 whitespace-pre-line text-sm text-gray-600 dark:text-gray-400">Umpan balik: {{ $answer->feedback }}</p>
                                @endif
                            @else
                                <ul class="mt-3 grid gap-2 text-sm">
                                    @foreach ($question->options as $option)
                                        @php
                                            $selected = $answer?->quiz_option_id === $option->id;
                                            $classes = $option->is_correct
                                                ? 'border-green-300 bg-green-50 text-green-900 dark:border-green-800 dark:bg-green-900/20 dark:text-green-100'
                                                : ($selected ? 'border-red-300 bg-red-50 text-red-900 dark:border-red-800 dark:bg-red-900/20 dark:text-red-100' : 'border-gray-200 text-gray-700 dark:border-gray-800 dark:text-gray-300');
                                        @endphp
                                        <li class="flex flex-wrap items-start justify-between gap-2 rounded-lg border px-3 py-2 {{ $classes }}">
                                            <span>{{ $option->option_text }}</span>
                                            <span class="text-xs font-medium">
                                                @if ($option->is_correct)
                                                    Jawaban benar
                                                @elseif ($selected)
                                                    Jawaban Anda
                                                @endif
                                            </span>
                                        </li>
                                    @endforeach
                                </ul>
                                <p class="mt-2 text-sm text-gray-700 dark:text-gray-300">
                                    Skor:
                                    <span class="font-medium">{{ $answer?->score !== null ? number_format((float) $answer->score, 2, ',', '.') : '—' }}</span>
                                    @if ($answer?->is_correct === true)
                                        <span class="ml-2 text-xs font-medium text-green-700 dark:text-green-300">Benar</span>
                                    @elseif ($answer?->is_correct === false)
                                        <span class="ml-2 text-xs font-medium text-red-700 dark:text-red-300">Salah</span>
                                    @endif
                                </p>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
