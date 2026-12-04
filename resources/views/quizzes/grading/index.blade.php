@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $statusLabels = [
            'submitted' => 'Menunggu penilaian',
            'graded' => 'Sudah dinilai',
        ];
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">{{ $quiz->title }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Daftar percobaan mahasiswa untuk dinilai.</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="{{ route('my-classes.quizzes.grading.report', [$courseOffering, $quiz]) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Rekap & Statistik</a>
                </div>
            </div>

            <form method="GET" class="mt-4 flex flex-wrap items-end gap-3">
                <label class="grid min-w-48 gap-1 text-sm text-gray-700 dark:text-gray-300">
                    Status
                    <select name="status" class="mt-1 rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                        <option value="">Semua</option>
                        <option value="needs_grading" @selected(request('status') === 'needs_grading')>Menunggu penilaian</option>
                        <option value="graded" @selected(request('status') === 'graded')>Sudah dinilai</option>
                    </select>
                </label>
                <label class="grid min-w-64 flex-1 gap-1 text-sm text-gray-700 dark:text-gray-300">
                    Cari NIM / Nama
                    <input name="q" value="{{ request('q') }}" class="mt-1 rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                </label>
                <button class="rounded-lg bg-brand-500 px-4 py-2 text-sm font-medium text-white">Filter</button>
            </form>

            <div class="mt-6 overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-600 dark:text-gray-300">
                    <thead class="border-b border-gray-200 text-xs uppercase text-gray-700 dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="py-3 px-4">NIM</th>
                            <th class="py-3 px-4">Nama Mahasiswa</th>
                            <th class="py-3 px-4">Percobaan ke</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4">Skor</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                        @forelse ($attempts as $attempt)
                            <tr>
                                <td class="py-3 px-4 font-medium text-gray-900 dark:text-white">{{ $attempt->student->nim }}</td>
                                <td class="py-3 px-4">{{ $attempt->student->full_name }}</td>
                                <td class="py-3 px-4">{{ $attempt->attempt_number }}</td>
                                <td class="py-3 px-4">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $attempt->status === 'submitted' ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-200' : 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-200' }}">
                                        {{ $statusLabels[$attempt->status] ?? $attempt->status }}
                                    </span>
                                </td>
                                <td class="py-3 px-4">{{ $attempt->score !== null ? number_format((float) $attempt->score, 2, ',', '.') : '-' }}</td>
                                <td class="py-3 px-4 text-right">
                                    <a href="{{ route('my-classes.quizzes.grading.show', [$courseOffering, $quiz, $attempt]) }}" class="font-medium text-brand-600 hover:underline dark:text-brand-400">Nilai / Periksa</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-6 text-center text-gray-500 dark:text-gray-400">Belum ada percobaan kuis yang dikumpulkan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $attempts->links() }}
            </div>
        </section>
    </div>
@endsection
