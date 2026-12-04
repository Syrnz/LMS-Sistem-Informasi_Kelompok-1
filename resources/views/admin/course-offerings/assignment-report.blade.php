@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $backRoute = $isMyClassReport ? 'my-classes.show' : 'admin.course-offerings.show';
        $downloadRoute = $isMyClassReport ? 'my-classes.assignment-report.download' : 'admin.course-offerings.assignment-report.download';
        $reportRoute = $isMyClassReport ? 'my-classes.assignment-report.show' : 'admin.course-offerings.assignment-report.show';
        $statusLabels = [
            'not_submitted' => 'Belum dikumpulkan',
            'submitted' => 'Dikumpulkan',
            'late' => 'Terlambat',
            'graded' => 'Dinilai',
        ];
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-brand-500">{{ $item->course->code }} · Kelas {{ $item->class_code }}</p>
                    <h1 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">{{ $item->course->name }}</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $item->semester->name }} {{ $item->semester->academicYear?->name }}</p>
                </div>
                <a href="{{ route($backRoute, $item) }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Kembali ke kelas</a>
            </div>
            <dl class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-900"><dt class="text-xs text-gray-500 dark:text-gray-400">Mahasiswa</dt><dd class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $report['summary']['student_count'] }}</dd></div>
                <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-900"><dt class="text-xs text-gray-500 dark:text-gray-400">Tugas terbit/ditutup</dt><dd class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $report['summary']['assignment_count'] }}</dd></div>
                <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-900"><dt class="text-xs text-gray-500 dark:text-gray-400">Rata-rata nilai</dt><dd class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $report['summary']['average_score'] === null ? '—' : number_format($report['summary']['average_score'], 2, ',', '.') }}</dd></div>
                <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-900"><dt class="text-xs text-gray-500 dark:text-gray-400">Pengumpulan terlambat</dt><dd class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $report['summary']['late_count'] }}</dd></div>
                <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-900"><dt class="text-xs text-gray-500 dark:text-gray-400">Belum mengumpulkan</dt><dd class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $report['summary']['missing_count'] }}</dd></div>
            </dl>
        </section>

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-end justify-between gap-3 border-b border-gray-200 pb-5 dark:border-gray-800">
                <div>
                    <h2 class="font-semibold text-gray-800 dark:text-white/90">Matriks nilai tugas</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $report['rows']->total() }} mahasiswa · halaman {{ $report['rows']->currentPage() }} dari {{ $report['rows']->lastPage() }}</p>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <form method="GET" action="{{ route($reportRoute, $item) }}" class="flex flex-wrap items-end gap-3">
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                            Cari NIM atau nama
                            <input name="q" value="{{ $filters['q'] ?? '' }}" minlength="2" maxlength="150" class="h-10 min-w-56 rounded-lg border border-gray-300 bg-transparent px-3 text-sm dark:border-gray-700 dark:bg-gray-900 dark:text-white">
                        </label>
                        <button class="h-10 rounded-lg bg-gray-800 px-4 text-sm font-medium text-white hover:bg-gray-700 dark:bg-white/10">Cari</button>
                    </form>
                    <a href="{{ route($downloadRoute, $item) }}" class="inline-flex h-10 items-center rounded-lg bg-brand-500 px-4 text-sm font-medium text-white hover:bg-brand-600">Unduh CSV</a>
                </div>
            </div>

            <div class="mt-5 overflow-x-auto">
                <table class="w-full min-w-[1000px] text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="sticky left-0 bg-white px-3 py-3 font-medium dark:bg-gray-900">NIM / Nama</th>
                            @foreach ($report['assignments'] as $assignment)
                                <th class="px-3 py-3 font-medium">
                                    <span>{{ $assignment['section_title'] }} · {{ $assignment['title'] }}</span>
                                    <span class="block font-normal normal-case">Maks. {{ number_format((float) $assignment['max_score'], 2, ',', '.') }}</span>
                                </th>
                            @endforeach
                            <th class="px-3 py-3 text-right font-medium">Rata-rata</th>
                            <th class="px-3 py-3 text-center font-medium">Terlambat</th>
                            <th class="px-3 py-3 text-center font-medium">Belum kumpul</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($report['rows'] as $row)
                            <tr>
                                <td class="sticky left-0 bg-white px-3 py-3 dark:bg-gray-900">
                                    <span class="font-medium text-gray-800 dark:text-white/90">{{ $row['nim'] }}</span>
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $row['full_name'] }}</span>
                                </td>
                                @foreach ($report['assignments'] as $assignment)
                                    @php($cell = $row['cells'][$assignment['id']])
                                    <td class="px-3 py-3">
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $statusLabels[$cell['status']] }}</span>
                                        <span class="font-medium text-gray-800 dark:text-white/90">{{ $cell['score'] === null ? '—' : number_format((float) $cell['score'], 2, ',', '.') }}</span>
                                    </td>
                                @endforeach
                                <td class="px-3 py-3 text-right font-medium text-gray-800 dark:text-white/90">{{ $row['average_score'] === null ? '—' : number_format($row['average_score'], 2, ',', '.') }}</td>
                                <td class="px-3 py-3 text-center">{{ $row['late_count'] }}</td>
                                <td class="px-3 py-3 text-center">{{ $row['missing_count'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($report['assignments']) + 4 }}" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Tidak ada data mahasiswa atau tugas terbit.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $report['rows']->links() }}</div>
        </section>
    </div>
@endsection
