@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $countLabels = [
            'present' => 'Hadir',
            'late' => 'Terlambat',
            'excused' => 'Izin/sakit',
            'absent' => 'Alpa',
            'unrecorded' => 'Belum dicatat',
        ];
        $backRoute = $isMyClassReport ? 'my-classes.show' : 'admin.course-offerings.show';
        $downloadRoute = $isMyClassReport ? 'my-classes.attendance-report.download' : 'admin.course-offerings.attendance-report.download';
        $reportRoute = $isMyClassReport ? 'my-classes.attendance-report.show' : 'admin.course-offerings.attendance-report.show';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-brand-500">{{ $item->course->code }} · Kelas {{ $item->class_code }}</p>
                    <h2 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">{{ $item->course->name }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $item->semester->name }} {{ $item->semester->academicYear?->name }}</p>
                </div>
                <a href="{{ route($backRoute, $item) }}" class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 dark:border-gray-700 dark:text-gray-300">Kembali ke kelas</a>
            </div>
            <p class="mt-4 text-sm text-gray-600 dark:text-gray-400">
                Persentase dihitung dari (hadir + terlambat) dibagi {{ $report['completed_sessions'] }} pertemuan selesai.
                Ambang peringatan {{ number_format($report['minimum_percentage'], 1) }}%; tidak ada aktivitas yang diblokir.
            </p>
        </section>

        <section class="{{ $card }}">
            <div class="flex flex-col gap-4 border-b border-gray-200 pb-5 md:flex-row md:items-end md:justify-between dark:border-gray-800">
                <div>
                    <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Rekap peserta</h3>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $report['rows']->total() }} peserta · {{ $report['rows']->perPage() }} per halaman</p>
                </div>
                <div class="flex flex-wrap items-end gap-3">
                    <form method="GET" action="{{ route($reportRoute, $item) }}" class="flex flex-wrap items-end gap-3">
                        <label class="grid gap-1 text-sm text-gray-700 dark:text-gray-300">
                            Cari NIM atau nama
                            <input name="q" value="{{ $filters['q'] ?? '' }}" minlength="2" maxlength="150" class="h-10 min-w-56 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90">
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
                            <th class="px-3 py-3 font-medium">NIM</th>
                            <th class="px-3 py-3 font-medium">Nama</th>
                            <th class="px-3 py-3 font-medium">Status enrollment</th>
                            @foreach ($countLabels as $label)
                                <th class="px-3 py-3 text-center font-medium">{{ $label }}</th>
                            @endforeach
                            <th class="px-3 py-3 text-right font-medium">Persentase</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($report['rows'] as $row)
                            <tr @class(['bg-amber-50/70 dark:bg-amber-900/10' => $row['below_minimum']])>
                                <td class="px-3 py-3 font-medium text-gray-700 dark:text-gray-300">{{ $row['nim'] }}</td>
                                <td class="px-3 py-3 text-gray-800 dark:text-white/90">{{ $row['full_name'] }}</td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $row['enrollment_status'] === 'dropped' ? 'Mengundurkan diri' : 'Aktif' }}</td>
                                @foreach ($countLabels as $key => $label)
                                    <td class="px-3 py-3 text-center text-gray-700 dark:text-gray-300">{{ $row['counts'][$key] }}</td>
                                @endforeach
                                <td class="px-3 py-3 text-right font-medium text-gray-800 dark:text-white/90">
                                    @if ($row['percentage'] === null)
                                        -
                                    @else
                                        {{ number_format($row['percentage'], 1) }}%
                                        @if ($row['below_minimum'])
                                            <span class="ml-1 text-xs text-amber-700 dark:text-amber-300">Di bawah ambang</span>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Tidak ada peserta untuk ditampilkan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $report['rows']->links() }}</div>
        </section>
    </div>
@endsection
