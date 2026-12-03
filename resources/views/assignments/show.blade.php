@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white';
        $nowUtc = now('UTC');
        $isLate = $assignment->due_at !== null && $nowUtc->greaterThan($assignment->due_at);
        $submissionLabels = [
            'not_submitted' => 'Belum dikumpulkan',
            'submitted' => 'Sudah dikumpulkan',
            'graded' => 'Sudah dinilai',
        ];
        $submissionTypes = [
            'file' => 'Berkas saja',
            'text' => 'Teks saja',
            'both' => 'Berkas dan teks',
        ];
    @endphp

    <div class="grid gap-5">
        <x-common.page-breadcrumb pageTitle="Detail Tugas" />

        @if (session('status'))
            <div class="rounded-xl border border-green-200 bg-green-50 p-4 text-sm text-green-800 dark:border-green-900 dark:bg-green-950/30 dark:text-green-300">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/30 dark:text-red-300">
                <p class="font-semibold">Pengumpulan belum berhasil:</p>
                <ul class="mt-2 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <a href="{{ route('my-classes.show', $course_offering ?? $assignment->section->courseOffering) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">← Kembali ke kelas</a>
                    <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">{{ $assignment->section->courseOffering->course->name }} · {{ $assignment->section->title }}</p>
                    <h1 class="mt-1 text-2xl font-semibold text-gray-800 dark:text-white/90">{{ $assignment->title }}</h1>
                </div>
                <span class="rounded-full bg-gray-100 px-3 py-1 text-sm text-gray-700 dark:bg-white/10 dark:text-gray-300">
                    {{ $submissionLabels[$submission?->status ?? 'not_submitted'] ?? 'Belum dikumpulkan' }}
                </span>
            </div>

            <dl class="mt-6 grid gap-4 border-t border-gray-200 pt-5 sm:grid-cols-2 lg:grid-cols-4 dark:border-gray-800">
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Bentuk jawaban</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-800 dark:text-white/90">{{ $submissionTypes[$assignment->submission_type] ?? $assignment->submission_type }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Tenggat (WIB)</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-800 dark:text-white/90">{{ $assignment->due_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Tidak ditentukan' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Batas akhir mutlak (WIB)</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-800 dark:text-white/90">{{ $assignment->close_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Tidak ditentukan' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-gray-500 dark:text-gray-400">Percobaan tersisa</dt>
                    <dd class="mt-1 text-sm font-medium text-gray-800 dark:text-white/90">{{ $attempts_remaining }} dari {{ $assignment->max_attempts }}</dd>
                </div>
            </dl>

            @if ($assignment->description)
                <div class="mt-6 border-t border-gray-200 pt-5 dark:border-gray-800">
                    <h2 class="text-sm font-semibold text-gray-800 dark:text-white/90">Instruksi</h2>
                    <p class="mt-2 whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">{{ $assignment->description }}</p>
                </div>
            @endif

            @if ($assignment->attachments->isNotEmpty())
                <div class="mt-6 border-t border-gray-200 pt-5 dark:border-gray-800">
                    <h2 class="text-sm font-semibold text-gray-800 dark:text-white/90">Lampiran tugas</h2>
                    <ul class="mt-2 grid gap-2">
                        @foreach ($assignment->attachments as $attachment)
                            @if ($attachment->mediaFile)
                                <li>
                                    <a href="{{ route('media.download', $attachment->mediaFile) }}" class="text-sm text-brand-600 hover:underline dark:text-brand-400">
                                        {{ $attachment->mediaFile->original_name }}
                                    </a>
                                </li>
                            @endif
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>

        @if ($submission?->status === 'graded')
            <section class="{{ $card }}">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">Hasil penilaian</h2>
                <p class="mt-2 text-2xl font-semibold text-gray-800 dark:text-white/90">
                    {{ number_format((float) $submission->score, 2, ',', '.') }}
                    <span class="text-sm font-normal text-gray-500 dark:text-gray-400">/ {{ number_format((float) $assignment->max_score, 2, ',', '.') }}</span>
                </p>
                @if ($submission->feedback)
                    <div class="mt-4 border-t border-gray-200 pt-4 dark:border-gray-800">
                        <h3 class="text-sm font-semibold text-gray-800 dark:text-white/90">Umpan balik dosen</h3>
                        <p class="mt-2 whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">{{ $submission->feedback }}</p>
                    </div>
                @endif
            </section>
        @elseif ($submission?->graded_at)
            <p class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-300">
                Pengumpulan terbaru menunggu penilaian ulang. Nilai sebelumnya disembunyikan sampai penilaian diperbarui.
            </p>
        @endif

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">Riwayat pengumpulan</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Jawaban teks ditampilkan sebagai teks biasa.</p>
                </div>
                @if ($submission)
                    <span class="text-sm text-gray-500 dark:text-gray-400">Status: {{ $submissionLabels[$submission->status] ?? $submission->status }}</span>
                @endif
            </div>

            @if ($submission?->attempts->isNotEmpty())
                <ol class="mt-5 grid gap-4">
                    @foreach ($submission->attempts as $attempt)
                        <li class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="font-medium text-gray-800 dark:text-white/90">Percobaan ke-{{ $attempt->attempt_number }}</h3>
                                <p class="text-sm text-gray-500 dark:text-gray-400">
                                    {{ $attempt->submitted_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                                    @if ($attempt->is_late)
                                        <span class="font-medium text-amber-700 dark:text-amber-400">· Terlambat</span>
                                    @endif
                                </p>
                            </div>
                            @if ($attempt->submission_text)
                                <p class="mt-3 whitespace-pre-wrap break-words text-sm text-gray-700 dark:text-gray-300">{{ $attempt->submission_text }}</p>
                            @endif
                            @if ($attempt->attachments->isNotEmpty())
                                <ul class="mt-3 grid gap-2">
                                    @foreach ($attempt->attachments as $attachment)
                                        @if ($attachment->mediaFile)
                                            <li class="flex flex-wrap items-center justify-between gap-2 text-sm">
                                                <a href="{{ route('media.download', $attachment->mediaFile) }}" class="text-brand-600 hover:underline dark:text-brand-400">
                                                    {{ $attachment->mediaFile->original_name }}
                                                </a>
                                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ number_format($attachment->mediaFile->size_bytes / 1024, 0, ',', '.') }} KB</span>
                                            </li>
                                        @endif
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @else
                <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">Belum ada pengumpulan.</p>
            @endif
        </section>

        @if ($can_submit)
            <section class="{{ $card }}">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">Kumpulkan tugas</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Nilai maksimum {{ number_format((float) $assignment->max_score, 2, ',', '.') }}.
                    Maksimal {{ config('lms.purposes.submission.max_attachments', 5) }} berkas, masing-masing {{ number_format(config('lms.purposes.submission.max_size_kb', 25600) / 1024, 0) }} MB.
                </p>
                @if ($isLate)
                    <p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950/30 dark:text-amber-300">Pengumpulan ini akan ditandai terlambat.</p>
                @endif

                <form method="POST" action="{{ route('my-classes.assignments.submit', [$assignment->section->courseOffering, $assignment]) }}"
                    @if ($isLate) x-data @submit.prevent="if (window.confirm('Pengumpulan ini akan ditandai terlambat. Lanjutkan?')) $el.submit()" @endif
                    enctype="multipart/form-data" class="mt-5 grid gap-4">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">

                    @if (in_array($assignment->submission_type, ['text', 'both'], true))
                        <label class="grid gap-1 text-sm font-medium text-gray-700 dark:text-gray-300">
                            Jawaban teks
                            <textarea name="text" rows="8" maxlength="100000" class="{{ $input }}" @required($assignment->submission_type === 'text')>{{ old('text') }}</textarea>
                            @if ($assignment->submission_type === 'both')
                                <span class="text-xs font-normal text-gray-500 dark:text-gray-400">Isi jawaban teks atau lampirkan berkas.</span>
                            @endif
                        </label>
                    @endif

                    @if (in_array($assignment->submission_type, ['file', 'both'], true))
                        <label class="grid gap-1 text-sm font-medium text-gray-700 dark:text-gray-300">
                            Lampiran jawaban
                            <input type="file" name="files[]" multiple
                                accept="{{ implode(',', config('lms.purposes.submission.allowed_mimes', [])) }}"
                                @required($assignment->submission_type === 'file') class="{{ $input }}">
                            <span class="text-xs font-normal text-gray-500 dark:text-gray-400">Maksimal {{ config('lms.purposes.submission.max_attachments', 5) }} berkas; format yang diizinkan termasuk PDF, Office, ZIP, dan gambar.</span>
                        </label>
                    @endif

                    <button type="submit" class="w-fit rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">
                        {{ $attempts_used > 0 ? 'Kirim percobaan berikutnya' : 'Kumpulkan tugas' }}
                    </button>
                </form>
            </section>
        @else
            <section class="{{ $card }}">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">Pengumpulan tidak tersedia</h2>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">
                    @if ($assignment->status !== 'published')
                        Tugas ini tidak sedang dibuka untuk pengumpulan.
                    @elseif ($assignment->open_at && now('UTC')->lessThan($assignment->open_at))
                        Pengumpulan dibuka pada {{ $assignment->open_at->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB.
                    @elseif ($assignment->close_at && now('UTC')->greaterThan($assignment->close_at))
                        Batas akhir pengumpulan telah lewat.
                    @elseif (! $assignment->allow_late_submission && $assignment->due_at && now('UTC')->greaterThan($assignment->due_at))
                        Tenggat pengumpulan telah lewat.
                    @elseif ($attempts_remaining === 0)
                        Batas jumlah percobaan sudah tercapai.
                    @else
                        Pengumpulan hanya tersedia selama kelas dan enrollment Anda aktif.
                    @endif
                </p>
            </section>
        @endif
    </div>
@endsection
