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
        $canExport = auth()->user()->hasRole('dosen') && auth()->user()->can('manageGrading', $quiz->section->courseOffering) || auth()->user()->hasRole('admin_prodi') && auth()->user()->can('manageGrading', $quiz->section->courseOffering) || auth()->user()->hasRole('super_admin');
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Rekap Nilai Mahasiswa</h2>

            @php $activeFilters = [
                'status' => request()->filled('status') ? request('status') : null,
                'q' => request()->filled('q') ? request('q') : null,
            ]; @endphp

            @if($quiz->student_attempts_count > 0 || count($rows) > 0)
                <div class="mt-4 grid gap-4">
                    @forelse ($rows as $row)
                        <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-800">
                            <h3 class="font-medium text-gray-800 dark:text-white/90 mb-2">{{ $row['full_name'] }} ({{ $row['nim'] }})</h3>
                            <p class="text-sm text-gray-500 dark:text-gray-400">Enrollment: {{ $row['enrollment_status'] }}</p>
                            <p class="mt-2 text-sm text-gray-700 dark:text-gray-300">Skor Terbaik: {{ $row['best_score'] === null ? 'Menunggu penilaian' : number_format((float) $row['best_score'], 2, ',', '.') }}</p>
                        </div>
                    @empty
                        <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada data mahasiswa.</p>
                    @endforelse
                </div>
                @if($canExport)
                    <div class="mt-4">
                        <a href="{{ route('my-classes.quizzes.grading.report.csv', [$courseOffering, $quiz]) }}" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700">Unduh CSV</a>
                    </div>
                @endif
            @else
                <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">Mahasiswa belum mengerjakan kuis ini.</p>
            @endif

            @if(request()->user()->hasRole('dosen') || request()->user()->hasRole('admin_prodi') || request()->user()->hasRole('super_admin'))
                <form method="GET" class="mt-4 flex flex-wrap items-end gap-3">
                    <label class="grid min-w-48 gap-1 text-sm text-gray-700 dark:text-gray-300">
                        Status
                        <select name="status" class="mt-1 rounded-lg border-gray-300 text-sm dark:border-gray-300 dark:bg-gray-900 dark:text-white">
                            <option value="">Semua</option>
                            <option value="submitted" {{ $activeFilters['status'] === 'submitted' ? 'selected' : '' }}>Menunggu penilaian</option>
                            <option value="graded" {{ $activeFilters['status'] === 'graded' ? 'selected' : '' }}>Sudah dinilai</option>
                        </select>
                    </label>
                    <label class="grid min-w-64 flex-1 gap-1 text-sm text-gray-700 dark:text-gray-300">
                        Cari NIM / Nama
                        <input name="q" value="{{ $activeFilters['q'] }}" class="mt-1 rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                    </label>
                    <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Filter</button>
                </form>
            @endif
        </section>
    </div>
@endsection
