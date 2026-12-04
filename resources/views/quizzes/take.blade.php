@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        <div
            class="space-y-6"
            x-data="quizAttemptRunner({{ \Illuminate\Support\Js::from($attemptData) }}, {{ \Illuminate\Support\Js::from($answersUrl) }}, {{ \Illuminate\Support\Js::from($submitUrl) }})"
            x-init="init()"
        >
            <section class="{{ $card }}">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="text-sm font-medium text-brand-500">{{ $offering->course->code }} · Kelas {{ $offering->class_code }}</p>
                        <h2 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90" x-text="attempt.quiz.title"></h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Percobaan ke-<span x-text="attempt.attempt_number"></span></p>
                    </div>
                    <div class="rounded-xl bg-amber-50 px-4 py-3 text-center text-amber-900 dark:bg-amber-900/20 dark:text-amber-200">
                        <p class="text-xs">Sisa waktu</p>
                        <p class="font-mono text-xl font-semibold" aria-live="polite" x-text="timerText"></p>
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-gray-600 dark:text-gray-400" role="status" x-text="message"></p>
                    <p class="text-sm font-medium text-gray-700 dark:text-gray-300" x-show="attempt.score_status === 'menunggu_penilaian'">Menunggu penilaian esai</p>
                </div>
                <p x-cloak x-show="error" class="mt-3 text-sm text-red-700 dark:text-red-300" role="alert" x-text="error"></p>
            </section>

            <template x-if="attempt.status === 'in_progress' && attempt.quiz.questions.length > 0">
                <section class="{{ $card }}">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h3 class="font-semibold text-gray-800 dark:text-white/90">
                            Soal <span x-text="currentIndex + 1"></span> dari <span x-text="attempt.quiz.questions.length"></span>
                        </h3>
                        <span class="text-sm text-gray-500 dark:text-gray-400">
                            <span x-text="attempt.quiz.questions[currentIndex].points"></span> poin
                        </span>
                    </div>
                    <div class="mt-5">
                        <p class="whitespace-pre-line text-gray-800 dark:text-white/90" x-text="attempt.quiz.questions[currentIndex].question_text"></p>
                        <template x-if="attempt.quiz.questions[currentIndex].image">
                            <img :src="attempt.quiz.questions[currentIndex].image.download_url" alt="Gambar soal" class="mt-4 max-h-80 rounded-xl border border-gray-200 object-contain dark:border-gray-800">
                        </template>
                        <div class="mt-5 grid gap-3" x-show="attempt.quiz.questions[currentIndex].question_type !== 'essay'">
                            <template x-for="option in attempt.quiz.questions[currentIndex].options" :key="option.id">
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-3 text-sm text-gray-700 dark:border-gray-800 dark:text-gray-300">
                                    <input
                                        type="radio"
                                        :name="'answer-' + attempt.quiz.questions[currentIndex].id"
                                        :value="option.id"
                                        x-model="answers[attempt.quiz.questions[currentIndex].id].quiz_option_id"
                                        @change="save(attempt.quiz.questions[currentIndex].id)"
                                        class="mt-0.5 border-gray-300 text-brand-500 focus:ring-brand-500"
                                    >
                                    <span x-text="option.option_text"></span>
                                </label>
                            </template>
                        </div>
                        <template x-if="attempt.quiz.questions[currentIndex].question_type === 'essay'">
                            <textarea
                                rows="7"
                                maxlength="100000"
                                x-model="answers[attempt.quiz.questions[currentIndex].id].answer_text"
                                @input.debounce.500ms="save(attempt.quiz.questions[currentIndex].id)"
                                class="mt-5 w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900"
                                placeholder="Tuliskan jawaban Anda"
                            ></textarea>
                        </template>
                    </div>
                    <div class="mt-6 flex flex-wrap items-center justify-between gap-3">
                        <button type="button" @click="previous()" :disabled="currentIndex === 0" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 disabled:opacity-50 dark:border-gray-700 dark:text-gray-300">Sebelumnya</button>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="(question, index) in attempt.quiz.questions" :key="question.id">
                                <button type="button" @click="goTo(index)" :aria-label="'Buka soal ' + (index + 1)" :class="index === currentIndex ? 'bg-brand-500 text-white' : 'bg-gray-100 text-gray-700 dark:bg-white/10 dark:text-gray-300'" class="h-9 w-9 rounded-lg text-sm font-medium" x-text="index + 1"></button>
                            </template>
                        </div>
                        <button type="button" @click="next()" :disabled="currentIndex === attempt.quiz.questions.length - 1" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 disabled:opacity-50 dark:border-gray-700 dark:text-gray-300">Berikutnya</button>
                    </div>
                    <div class="mt-6 border-t border-gray-200 pt-5 dark:border-gray-800">
                        <button type="button" @click="submit()" :disabled="sending" class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white disabled:opacity-50" x-text="sending ? 'Mengirim...' : 'Kirim kuis'"></button>
                    </div>
                </section>
            </template>

            <section x-cloak x-show="attempt.status !== 'in_progress'" class="{{ $card }}">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90" x-text="attempt.status === 'expired' ? 'Waktu kuis telah habis' : 'Kuis telah dikirim'"></h2>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-400" x-show="attempt.score_status === 'menunggu_penilaian'">Jawaban objektif telah dinilai. Nilai akhir menunggu penilaian esai.</p>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-400" x-show="attempt.score !== null">Skor: <span class="font-semibold" x-text="attempt.score"></span></p>
                <a href="{{ route('my-classes.quizzes.show', [$offering, $attemptData['quiz_id']]) }}" class="mt-5 inline-flex rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Kembali ke informasi kuis</a>
            </section>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('quizAttemptRunner', (attempt, answersUrl, submitUrl) => ({
                attempt,
                answersUrl,
                submitUrl,
                currentIndex: 0,
                remainingSeconds: 0,
                message: 'Jawaban tersimpan otomatis.',
                error: '',
                sending: false,
                saving: {},
                pending: {},
                saveTasks: {},
                answers: {},
                timer: null,

                init() {
                    for (const question of this.attempt.quiz.questions) {
                        this.answers[question.id] = {
                            quiz_option_id: question.answer.quiz_option_id,
                            answer_text: question.answer.answer_text ?? '',
                        };
                    }
                    this.remainingSeconds = Math.max(
                        0,
                        Math.floor((Date.parse(this.attempt.deadline) - Date.parse(this.attempt.server_now)) / 1000),
                    );
                    if (this.attempt.status === 'in_progress') {
                        this.timer = window.setInterval(() => {
                            this.remainingSeconds = Math.max(0, this.remainingSeconds - 1);
                            if (this.remainingSeconds === 0) {
                                window.clearInterval(this.timer);
                                this.submit();
                            }
                        }, 1000);
                    }
                },

                get timerText() {
                    const minutes = Math.floor(this.remainingSeconds / 60);
                    const seconds = this.remainingSeconds % 60;
                    return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
                },

                previous() {
                    this.currentIndex = Math.max(0, this.currentIndex - 1);
                },

                next() {
                    this.currentIndex = Math.min(this.attempt.quiz.questions.length - 1, this.currentIndex + 1);
                },

                goTo(index) {
                    this.currentIndex = index;
                },

                async save(questionId) {
                    if (this.attempt.status !== 'in_progress') {
                        return false;
                    }
                    if (this.remainingSeconds === 0) {
                        return true;
                    }
                    if (this.saving[questionId]) {
                        this.pending[questionId] = true;
                        return this.saveTasks[questionId];
                    }

                    this.saving[questionId] = true;
                    this.saveTasks[questionId] = (async () => {
                        let succeeded = true;
                        let timeExpired = false;
                        do {
                            this.pending[questionId] = false;
                            const answer = this.answers[questionId];
                            const payload = {
                                quiz_question_id: questionId,
                                quiz_option_id: answer.quiz_option_id || null,
                                answer_text: answer.answer_text || null,
                            };
                            try {
                                const response = await fetch(this.answersUrl, {
                                    method: 'PUT',
                                    credentials: 'same-origin',
                                    headers: {
                                        Accept: 'application/json',
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                    },
                                    body: JSON.stringify(payload),
                                });
                                if (!response.ok) {
                                    const result = await response.json();
                                    const expiredMessage = result.errors?.attempt?.[0] || '';
                                    if (response.status === 422 && expiredMessage.includes('Waktu pengerjaan telah habis')) {
                                        this.remainingSeconds = 0;
                                        this.message = 'Waktu habis; kuis sedang dikirim otomatis.';
                                        timeExpired = true;
                                    } else {
                                        this.error = result.message || 'Jawaban gagal disimpan.';
                                        succeeded = false;
                                    }
                                } else {
                                    this.error = '';
                                    this.message = 'Jawaban tersimpan.';
                                }
                            } catch (error) {
                                this.error = 'Koneksi terputus. Jawaban belum tersimpan.';
                                succeeded = false;
                            }
                        } while (this.pending[questionId]);
                        this.saving[questionId] = false;
                        if (timeExpired && !this.sending) {
                            window.setTimeout(() => this.submit(), 0);
                        }
                        return succeeded;
                    })();

                    return this.saveTasks[questionId];
                },

                async submit() {
                    if (this.sending || this.attempt.status !== 'in_progress') {
                        return;
                    }
                    this.sending = true;
                    this.error = '';
                    const saved = await Promise.all(
                        this.attempt.quiz.questions.map((question) => this.save(question.id)),
                    );
                    if (saved.some((result) => result === false)) {
                        this.sending = false;
                        return;
                    }

                    try {
                        const response = await fetch(this.submitUrl, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                        });
                        const result = await response.json();
                        if (!response.ok) {
                            this.error = result.message || 'Kuis gagal dikirim.';
                            this.sending = false;
                            return;
                        }
                        this.attempt = result.data;
                        if (this.timer !== null) {
                            window.clearInterval(this.timer);
                        }
                        this.message = 'Kuis berhasil dikirim.';
                    } catch (error) {
                        this.error = 'Koneksi terputus. Kuis belum dikirim.';
                    }
                    this.sending = false;
                },
            }));
        });
    </script>
@endpush
