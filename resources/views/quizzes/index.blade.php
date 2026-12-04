@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $input = 'mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white';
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

        @if (isset($pendingGrading) && $pendingGrading->isNotEmpty())
            <section class="{{ $card }}">
                <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Antrean Penilaian Esai</h2>
                <div class="mt-4 grid gap-3">
                    @foreach ($pendingGrading as $q)
                        <div class="flex items-center justify-between rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-900/30 dark:bg-amber-900/10">
                            <div>
                                <h3 class="font-medium text-amber-900 dark:text-amber-200">{{ $q->title }}</h3>
                                <p class="text-sm text-amber-700 dark:text-amber-400">{{ $q->pending_count }} jawaban esai menunggu penilaian.</p>
                            </div>
                            <a href="{{ route('my-classes.quizzes.grading.index', [$q->section->courseOffering, $q]) }}" class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-amber-700">Nilai Sekarang</a>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Pilih kelas</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        Pilih kelas aktif untuk melihat kuis atau membuka pengelolaan kuis kelas.
                    </p>
                </div>
            </div>
            <form method="GET" action="{{ route('quizzes.index') }}" class="mt-4 flex flex-wrap items-end gap-3">
                <label class="grid min-w-64 flex-1 gap-1 text-sm text-gray-700 dark:text-gray-300">
                    Kelas perkuliahan
                    <select name="course_offering_id" required class="{{ $input }}">
                        <option value="">Pilih kelas</option>
                        @foreach ($offerings as $offering)
                            <option value="{{ $offering->id }}" @selected($selectedOffering?->id === $offering->id)>
                                {{ $offering->course->code }}  {{ $offering->course->name }}  Kelas {{ $offering->class_code }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Tampilkan kuis</button>
                @if ($selectedOffering && $canManageSelected)
                    <a href="{{ route('my-classes.quizzes.index', $selectedOffering) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">
                        Tambah atau kelola kuis
                    </a>
                @endif
            </form>
            @if ($offerings->isEmpty())
                <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">Belum ada kelas yang dapat diakses.</p>
            @endif
        </section>

        @if ($selectedOffering)
            <section class="{{ $card }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ $selectedOffering->course->name }}  Kelas {{ $selectedOffering->class_code }}</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $selectedOffering->semester->name }}  {{ $selectedOffering->course->code }}</p>
                    </div>
                    <a href="{{ route('my-classes.quizzes.index', $selectedOffering) }}" class="text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Buka halaman kuis kelas</a>
                </div>
                <div class="mt-4 grid gap-3">
                    @forelse ($items as $quiz)
                        <article class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h3 class="font-semibold text-gray-800 dark:text-white/90">{{ $quiz->title }}</h3>
                                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $quiz->section->title }}  Tenggat: {{ $quiz->close_at?->setTimezone('Asia/Jakarta')->format('d/m/Y H:i') ?? 'Tidak ditentukan' }} WIB</p>
                                </div>
                                @if ($canManageSelected)
                                    <span class="rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ $quiz->status === 'published' ? 'Terbit' : ($quiz->status === 'closed' ? 'Ditutup' : 'Draf') }}</span>
                                @else
                                    <span class="rounded-full bg-green-100 px-3 py-1 text-xs text-green-800 dark:bg-green-900/30 dark:text-green-200">{{ $attemptLabels[$quiz->latest_attempt_status ?? ''] ?? 'Belum dikerjakan' }}</span>
                                @endif
                            </div>
                            @unless ($canManageSelected)
                                <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Sisa percobaan: {{ max(0, $quiz->max_attempts - (int) ($quiz->student_attempts_count ?? 0)) }}</p>
                            @endunless
                            <a href="{{ route('my-classes.quizzes.show', [$selectedOffering, $quiz]) }}" class="mt-3 inline-flex text-sm font-medium text-brand-600 hover:underline dark:text-brand-400">Lihat detail kuis</a>
                        </article>
                    @empty
                        <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada kuis yang tersedia di kelas ini.</p>
                    @endforelse
                </div>
            </section>
        @endif
    </div>
@endsection
