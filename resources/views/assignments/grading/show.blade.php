@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white';
        $latestAttempt = $submission->attempts->first();
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <a href="{{ route($routePrefix.'.index', [$courseOffering, $assignment]) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Kembali ke daftar penilaian</a>
            <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">{{ $assignment->section->title }} · {{ $assignment->title }}</p>
            <h1 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">{{ $submission->student->full_name }}</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">NIM {{ $submission->student->nim }} · Enrollment {{ $submission->enrollment_status ?? 'tidak tersedia' }}</p>
            @if ($submission->status === 'graded')
                <div class="mt-4 rounded-lg bg-green-50 p-4 text-sm text-green-900 dark:bg-green-950/30 dark:text-green-200">
                    Nilai saat ini: <strong>{{ number_format((float) $submission->score, 2, ',', '.') }}</strong> / {{ number_format((float) $assignment->max_score, 2, ',', '.') }}
                    @if ($submission->feedback)
                        <p class="mt-2 whitespace-pre-line">{{ $submission->feedback }}</p>
                    @endif
                </div>
            @elseif ($submission->graded_at)
                <p class="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950/30 dark:text-amber-300">Mahasiswa mengumpulkan ulang. Nilai sebelumnya tidak ditampilkan kepada mahasiswa sampai penilaian diperbarui.</p>
            @endif
        </section>

        <section class="{{ $card }}">
            <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">Riwayat percobaan</h2>
            <div class="mt-4 grid gap-4">
                @forelse ($submission->attempts as $attempt)
                    <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                        <div class="flex flex-wrap justify-between gap-2">
                            <h3 class="font-medium text-gray-800 dark:text-white/90">Percobaan ke-{{ $attempt->attempt_number }}{{ $attempt->id === $latestAttempt?->id ? ' · Terbaru' : '' }}</h3>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $attempt->submitted_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                                @if ($attempt->is_late)<span class="font-medium text-amber-700 dark:text-amber-300">· Terlambat</span>@endif
                            </p>
                        </div>
                        @if ($attempt->submission_text)
                            <p class="mt-3 whitespace-pre-wrap break-words rounded-lg bg-gray-50 p-3 text-sm text-gray-700 dark:bg-gray-900 dark:text-gray-300">{{ $attempt->submission_text }}</p>
                        @endif
                        @if ($attempt->attachments->isNotEmpty())
                            <ul class="mt-3 grid gap-2">
                                @foreach ($attempt->attachments as $attachment)
                                    @if ($attachment->mediaFile)
                                        <li><a href="{{ route('media.download', $attachment->mediaFile) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">{{ $attachment->mediaFile->original_name }}</a></li>
                                    @endif
                                @endforeach
                            </ul>
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada percobaan untuk pengumpulan ini.</p>
                @endforelse
            </div>
        </section>

        @if ($canGrade && $latestAttempt)
            <section class="{{ $card }}">
                <h2 class="text-lg font-semibold text-gray-800 dark:text-white/90">{{ $submission->status === 'graded' ? 'Perbarui penilaian' : 'Beri penilaian' }}</h2>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Nilai maksimum {{ number_format((float) $assignment->max_score, 2, ',', '.') }}. Penilaian berlaku untuk percobaan terbaru.</p>
                <form method="POST" action="{{ route($routePrefix.'.grade', [$courseOffering, $assignment, $submission]) }}" class="mt-4 grid max-w-2xl gap-4">
                    @csrf
                    @method('PUT')
                    <label class="grid gap-1 text-sm font-medium text-gray-700 dark:text-gray-300">
                        Nilai
                        <input type="number" name="score" min="0" max="{{ $assignment->max_score }}" step="0.01" value="{{ $submission->status === 'graded' ? $submission->score : '' }}" class="{{ $input }}" required>
                    </label>
                    <label class="grid gap-1 text-sm font-medium text-gray-700 dark:text-gray-300">
                        Umpan balik
                        <textarea name="feedback" rows="5" maxlength="10000" class="{{ $input }}">{{ $submission->status === 'graded' ? $submission->feedback : '' }}</textarea>
                    </label>
                    <button class="w-fit rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white hover:bg-brand-600">Simpan penilaian</button>
                </form>
            </section>
        @endif
    </div>
@endsection
