@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white';
        $answersByQuestion = $attempt->answers->keyBy('quiz_question_id');
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">{{ $attempt->student->full_name }} ({{ $attempt->student->nim }})</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Kuis: {{ $quiz->title }} &middot; Percobaan ke-{{ $attempt->attempt_number }}
                    </p>
                </div>
                <a href="{{ route('my-classes.quizzes.grading.index', [$courseOffering, $quiz]) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Kembali ke daftar penilaian</a>
            </div>
            <div class="mt-4 border-t border-gray-200 pt-4 dark:border-gray-800">
                <p class="text-sm text-gray-700 dark:text-gray-300">
                    Skor Saat Ini: <span class="font-semibold">{{ $attempt->score !== null ? number_format((float) $attempt->score, 2, ',', '.') : 'Menunggu penilaian esai' }}</span>
                </p>
            </div>
        </section>

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Jawaban Mahasiswa</h2>
            <form method="POST" action="{{ route('my-classes.quizzes.grading.grade-many', [$courseOffering, $quiz, $attempt]) }}" class="mt-4 space-y-6">
                @csrf @method('PUT')
                @php $essayIndex = 0; @endphp

                @foreach ($quiz->questions as $question)
                    @php $answer = $answersByQuestion->get($question->id); @endphp
                    <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                        <p class="text-xs font-medium uppercase text-gray-500 dark:text-gray-400">
                            Soal {{ $loop->iteration }} &middot; {{ $question->question_type === 'essay' ? 'Esai' : 'Objektif' }} &middot; Maks {{ number_format((float) $question->points, 2, ',', '.') }} poin
                        </p>
                        <p class="mt-2 whitespace-pre-line text-sm text-gray-800 dark:text-white/90">{{ $question->question_text }}</p>

                        @if ($question->question_type === 'essay')
                            <div class="mt-3 rounded-lg bg-gray-50 p-3 text-sm text-gray-700 dark:bg-white/5 dark:text-gray-300">
                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">Jawaban Mahasiswa:</p>
                                <p class="mt-1 whitespace-pre-line">{{ $answer?->answer_text ?: 'Tidak dijawab' }}</p>
                            </div>

                            @if ($answer)
                                <input type="hidden" name="grades[{{ $essayIndex }}][quiz_answer_id]" value="{{ $answer->id }}">
                                <div class="mt-4 grid gap-4 md:grid-cols-2">
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                                        Nilai (0 - {{ number_format((float) $question->points, 2, ',', '.') }})
                                        <input type="number" step="0.01" min="0" max="{{ $question->points }}" name="grades[{{ $essayIndex }}][score]" value="{{ old("grades.{$essayIndex}.score", $answer->score) }}" class="{{ $input }}">
                                    </label>
                                    <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                                        Umpan Balik
                                        <input type="text" maxlength="2000" name="grades[{{ $essayIndex }}][feedback]" value="{{ old("grades.{$essayIndex}.feedback", $answer->feedback) }}" class="{{ $input }}">
                                    </label>
                                </div>
                                @php $essayIndex++; @endphp
                            @endif
                        @else
                            <div class="mt-3 text-sm text-gray-600 dark:text-gray-400">
                                Skor otomatis: <span class="font-medium">{{ $answer?->score !== null ? number_format((float) $answer->score, 2, ',', '.') : '0,00' }}</span>
                                ({{ $answer?->is_correct ? 'Benar' : 'Salah / Tidak Dijawab' }})
                            </div>
                        @endif
                    </article>
                @endforeach

                @if ($essayIndex > 0)
                    <div class="flex justify-end">
                        <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Simpan Semua Nilai Esai</button>
                    </div>
                @endif
            </form>
        </section>
    </div>
@endsection
