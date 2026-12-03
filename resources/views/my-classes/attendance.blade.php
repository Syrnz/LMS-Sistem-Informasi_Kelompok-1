@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $labels = [
            'present' => 'Hadir',
            'late' => 'Terlambat',
            'excused' => 'Izin/sakit',
            'absent' => 'Alpa',
            'unrecorded' => 'Belum dicatat',
        ];
        $statusLabels = ['present' => 'Hadir', 'late' => 'Terlambat', 'excused' => 'Izin/sakit', 'absent' => 'Alpa'];
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />

        <section class="{{ $card }}">
            <p class="text-sm font-medium text-brand-500">{{ $item->course->code }} · Kelas {{ $item->class_code }}</p>
            <h2 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">{{ $item->course->name }}</h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $item->semester->name }} {{ $item->semester->academicYear?->name }}</p>
            <p class="mt-4 text-2xl font-semibold text-gray-800 dark:text-white/90">
                @if ($report['percentage'] === null)
                    -
                @else
                    {{ number_format($report['percentage'], 1) }}%
                @endif
                <span class="text-sm font-normal text-gray-500 dark:text-gray-400">dari {{ $report['completed_sessions'] }} pertemuan selesai</span>
            </p>
            @if ($report['below_minimum'])
                <p class="mt-2 text-sm font-medium text-amber-700 dark:text-amber-300">
                    Kehadiran Anda di bawah ambang {{ number_format($report['minimum_percentage'], 1) }}%. Informasi ini tidak memblokir aktivitas kelas.
                </p>
            @endif
            <dl class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                @foreach ($labels as $key => $label)
                    <div class="rounded-xl border border-gray-200 p-3 dark:border-gray-800">
                        <dt class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $report['counts'][$key] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section class="{{ $card }}">
            <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Riwayat pertemuan selesai</h3>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[600px] text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-3 py-3 font-medium">Pertemuan</th>
                            <th class="px-3 py-3 font-medium">Tanggal</th>
                            <th class="px-3 py-3 font-medium">Presensi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($report['sessions'] as $session)
                            <tr>
                                <td class="px-3 py-3 font-medium text-gray-800 dark:text-white/90">
                                    Pertemuan {{ $session['meeting_number'] }}{{ $session['title'] ? ' — '.$session['title'] : '' }}
                                </td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">
                                    {{ \Carbon\Carbon::parse($session['start_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB
                                </td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">
                                    {{ $session['attendance_status'] ? $statusLabels[$session['attendance_status']] : 'Belum dicatat' }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Belum ada pertemuan yang selesai.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <a href="{{ route('my-classes.index') }}" class="mt-5 inline-flex text-sm text-brand-500 hover:text-brand-600">Kembali ke Kelas Saya</a>
        </section>
    </div>
@endsection
