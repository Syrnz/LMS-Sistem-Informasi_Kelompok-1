@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $typeLabels = ['multiple_choice' => 'Pilihan ganda', 'true_false' => 'Benar atau salah', 'essay' => 'Esai'];
        $saveUrlTemplate = route('my-classes.quizzes.answers.update', [$courseOffering, $quiz, $attempt, '__QUESTION__']);
        $deadlineIso = $attempt->deadline()->toIso8601String();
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
                        Percobaan ke-{{ $attempt->attempt_number }} · Batas waktu: {{ $attempt->deadline()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                    </p>
                </div>
                <div class="text-right">
                    <p class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Sisa waktu</p>
                    <p id="countdown" class="font-mono text-2xl font-semibold text-gray-800 dark:text-white/90">--:--:--</p>
                    <p id="save-status" class="mt-1 text-xs text-gray-500 dark:text-gray-400">Belum ada perubahan</p>
                </div>
            </div>

            <nav class="mt-4 flex flex-wrap gap-2 border-t border-gray-200 pt-4 dark:border-gray-800" aria-label="Navigasi soal">
                @foreach ($quiz->questions as $question)
                    <a href="#question-{{ $question->id }}"
                       class="flex h-8 min-w-8 items-center justify-center rounded-lg border border-gray-300 px-2 text-xs font-medium text-gray-700 hover:border-brand-400 hover:text-brand-600 dark:border-gray-700 dark:text-gray-300">
                        {{ $loop->iteration }}
                    </a>
                @endforeach
            </nav>
        </section>

        <form id="quiz-form" method="POST" action="{{ route('my-classes.quizzes.submit', [$courseOffering, $quiz, $attempt]) }}" class="space-y-4">
            @csrf

            @foreach ($quiz->questions as $question)
                @php $answer = $answers->get($question->id); @endphp
                <section id="question-{{ $question->id }}" class="{{ $card }} scroll-mt-24">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-medium uppercase text-gray-500 dark:text-gray-400">
                                Soal {{ $loop->iteration }} · {{ $typeLabels[$question->question_type] ?? $question->question_type }} · {{ number_format((float) $question->points, 2, ',', '.') }} poin
                            </p>
                            <p class="mt-2 whitespace-pre-line text-sm text-gray-800 dark:text-white/90">{{ $question->question_text }}</p>
                            @if ($question->mediaFile)
                                <img src="{{ route('media.download', $question->mediaFile) }}" alt="Gambar soal {{ $loop->iteration }}" class="mt-3 max-h-80 rounded-lg border border-gray-200 dark:border-gray-800">
                            @endif
                        </div>
                        <span data-save-state="{{ $question->id }}" class="text-xs text-gray-400 dark:text-gray-500"></span>
                    </div>

                    <div class="mt-4 grid gap-2">
                        @if ($question->question_type === 'essay')
                            <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                                Jawaban Anda
                                <textarea rows="5" maxlength="100000"
                                          data-answer-input
                                          data-question-id="{{ $question->id }}"
                                          data-type="text"
                                          class="w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">{{ $answer?->answer_text }}</textarea>
                            </label>
                        @else
                            @foreach ($question->options as $option)
                                <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-700 hover:border-brand-300 dark:border-gray-800 dark:text-gray-300">
                                    <input type="radio"
                                           name="question-{{ $question->id }}"
                                           value="{{ $option->id }}"
                                           data-answer-input
                                           data-question-id="{{ $question->id }}"
                                           data-type="option"
                                           @checked($answer?->quiz_option_id === $option->id)
                                           class="mt-0.5 border-gray-300 text-brand-500">
                                    <span>{{ $option->option_text }}</span>
                                </label>
                            @endforeach
                        @endif
                    </div>
                </section>
            @endforeach

            <div class="{{ $card }} flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-gray-500 dark:text-gray-400">Jawaban tersimpan otomatis saat Anda mengubah pilihan atau mengetik jawaban esai.</p>
                <button type="submit" class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">
                    Kumpulkan jawaban
                </button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script>
        window.quizRunnerConfig = {
            saveUrlTemplate: @json($saveUrlTemplate),
            deadline: @json($deadlineIso),
        };

        (function () {
            const config = window.quizRunnerConfig;
            const form = document.getElementById('quiz-form');
            const countdown = document.getElementById('countdown');
            const globalStatus = document.getElementById('save-status');
            const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            const timers = {};
            let autoSubmitted = false;
            let submitted = false;

            function setStatus(questionId, text, className) {
                const target = questionId
                    ? document.querySelector('[data-save-state="' + questionId + '"]')
                    : globalStatus;

                if (!target) return;
                target.textContent = text;
                target.className = 'text-xs ' + (className || 'text-gray-400 dark:text-gray-500');
            }

            function payloadFor(questionId) {
                const inputs = document.querySelectorAll('[data-answer-input][data-question-id="' + questionId + '"]');
                if (!inputs.length) return null;

                if (inputs[0].dataset.type === 'option') {
                    const checked = Array.from(inputs).find((input) => input.checked);

                    return checked ? { quiz_option_id: checked.value } : null;
                }

                return { answer_text: inputs[0].value };
            }

            async function save(questionId) {
                const payload = payloadFor(questionId);
                if (payload === null) return;

                setStatus(questionId, 'Menyimpan...', 'text-gray-400 dark:text-gray-500');

                try {
                    const response = await fetch(config.saveUrlTemplate.replace('__QUESTION__', questionId), {
                        method: 'PUT',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: JSON.stringify(payload),
                    });

                    if (response.status === 422) {
                        setStatus(questionId, 'Waktu habis', 'text-red-600 dark:text-red-400');
                        setStatus(null, 'Waktu pengerjaan habis. Jawaban dikumpulkan otomatis.', 'text-red-600 dark:text-red-400');
                        autoSubmit();

                        return;
                    }

                    if (!response.ok) {
                        setStatus(questionId, 'Gagal menyimpan', 'text-red-600 dark:text-red-400');

                        return;
                    }

                    const time = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
                    setStatus(questionId, 'Tersimpan ' + time, 'text-green-600 dark:text-green-400');
                    setStatus(null, 'Tersimpan otomatis ' + time, 'text-green-600 dark:text-green-400');
                } catch (error) {
                    setStatus(questionId, 'Gagal menyimpan', 'text-red-600 dark:text-red-400');
                }
            }

            function scheduleSave(questionId) {
                clearTimeout(timers[questionId]);
                setStatus(questionId, 'Menunggu tersimpan...', 'text-gray-400 dark:text-gray-500');
                timers[questionId] = setTimeout(() => save(questionId), 600);
            }

            document.querySelectorAll('[data-answer-input]').forEach((input) => {
                const eventName = input.dataset.type === 'option' ? 'change' : 'input';
                input.addEventListener(eventName, () => scheduleSave(input.dataset.questionId));
            });

            function autoSubmit() {
                if (autoSubmitted || submitted) return;
                autoSubmitted = true;
                form.requestSubmit();
            }

            const deadline = new Date(config.deadline).getTime();

            function tick() {
                const remaining = deadline - Date.now();

                if (remaining <= 0) {
                    countdown.textContent = '00:00:00';
                    autoSubmit();

                    return;
                }

                const totalSeconds = Math.floor(remaining / 1000);
                const hours = String(Math.floor(totalSeconds / 3600)).padStart(2, '0');
                const minutes = String(Math.floor((totalSeconds % 3600) / 60)).padStart(2, '0');
                const seconds = String(totalSeconds % 60).padStart(2, '0');
                countdown.textContent = hours + ':' + minutes + ':' + seconds;
                countdown.classList.toggle('text-red-600', totalSeconds <= 300);
                countdown.classList.toggle('dark:text-red-400', totalSeconds <= 300);

                setTimeout(tick, 1000);
            }

            tick();

            form.addEventListener('submit', (event) => {
                if (!autoSubmitted && !window.confirm('Kumpulkan jawaban sekarang? Jawaban tidak dapat diubah setelah dikumpulkan.')) {
                    event.preventDefault();

                    return;
                }

                submitted = true;
                form.querySelectorAll('button[type="submit"]').forEach((button) => {
                    button.disabled = true;
                    button.textContent = 'Mengumpulkan...';
                });
            });

            window.addEventListener('beforeunload', (event) => {
                if (submitted) return;
                event.preventDefault();
                event.returnValue = '';
            });
        })();
    </script>
@endpush
