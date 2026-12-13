@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $isLecturer = $mode === 'lecturer';
        $formatTime = fn (?string $iso): string => $iso === null
            ? '-'
            : \Illuminate\Support\Carbon::parse($iso)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y H:i').' WIB';
        $percent = fn (?float $value): string => $value === null ? '-' : number_format($value, 1, ',', '.').'%';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ $isLecturer ? 'Presensi kelas yang Anda ampu' : 'Presensi kelas yang Anda ikuti' }}</h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ $isLecturer
                    ? 'Ringkasan pertemuan hari ini dan presensi yang belum diisi. Tindakan buka/tutup presensi ada di halaman pertemuan.'
                    : 'Persentase dihitung dari (hadir + terlambat) dibagi pertemuan selesai. Tindakan check-in ada di halaman kelas.' }}
            </p>
        </section>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($classes as $row)
                <article class="{{ $card }}">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <span class="rounded-full bg-brand-50 px-2.5 py-1 text-xs font-medium text-brand-600 dark:bg-brand-500/10 dark:text-brand-400">{{ $row['course_code'] }}</span>
                            <h3 class="mt-2 font-semibold text-gray-800 dark:text-white/90">{{ $row['course_name'] }}</h3>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Kelas {{ $row['class_code'] }}</p>
                        </div>
                        @if ($isLecturer)
                            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs text-gray-600 dark:bg-white/10 dark:text-gray-300">{{ ucfirst($row['teaching_role']) }}</span>
                        @endif
                    </div>

                    @if ($isLecturer)
                        <dl class="mt-4 space-y-2 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-gray-500 dark:text-gray-400">Pertemuan hari ini</dt>
                                <dd class="font-medium text-gray-800 dark:text-white/90">{{ count($row['today_sessions']) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-gray-500 dark:text-gray-400">Presensi lampau belum diisi</dt>
                                <dd class="font-medium {{ $row['unfilled_sessions'] > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-gray-800 dark:text-white/90' }}">{{ $row['unfilled_sessions'] }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-gray-500 dark:text-gray-400">Rata-rata kehadiran</dt>
                                <dd class="font-medium text-gray-800 dark:text-white/90">{{ $percent($row['average_attendance']) }}</dd>
                            </div>
                        </dl>

                        <ul class="mt-3 space-y-2 text-sm">
                            @foreach ($row['today_sessions'] as $session)
                                <li class="rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-800">
                                    <span class="block font-medium text-gray-800 dark:text-white/90">Pertemuan {{ $session['meeting_number'] }}</span>
                                    <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $formatTime($session['start_at']) }}</span>
                                    @if ($row['can_manage'])
                                        <a href="{{ route('my-classes.sessions.attendance.show', [$row['offering'], $session['id']]) }}" class="mt-1 inline-flex text-xs font-medium text-brand-500 hover:text-brand-600">Buka presensi pertemuan</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>

                        @if ($row['can_manage'])
                            <a href="{{ route('my-classes.attendance-report.show', $row['offering']) }}" class="mt-4 inline-flex text-sm font-medium text-brand-500 hover:text-brand-600">Rekap presensi</a>
                        @endif
                    @else
                        <div class="mt-4 flex items-baseline gap-2">
                            <span class="text-2xl font-semibold text-gray-800 dark:text-white/90">{{ $percent($row['percentage']) }}</span>
                            <span class="text-xs text-gray-500 dark:text-gray-400">dari {{ $row['completed_sessions'] }} pertemuan selesai</span>
                        </div>

                        <dl class="mt-3 grid grid-cols-4 gap-2 text-center text-xs">
                            @foreach (['present' => 'Hadir', 'late' => 'Terlambat', 'excused' => 'Izin', 'absent' => 'Alfa'] as $key => $label)
                                <div class="rounded-lg border border-gray-200 py-2 dark:border-gray-800">
                                    <dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                                    <dd class="mt-1 font-semibold text-gray-800 dark:text-white/90">{{ $row['counts'][$key] }}</dd>
                                </div>
                            @endforeach
                        </dl>

                        @if ($row['open_session'])
                            <div class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm dark:border-amber-700 dark:bg-amber-900/20">
                                <p class="font-semibold text-amber-800 dark:text-amber-300">Presensi dibuka</p>
                                <p class="mt-1 text-amber-700 dark:text-amber-300">
                                    Pertemuan {{ $row['open_session']['meeting_number'] }} &middot; {{ $formatTime($row['open_session']['start_at']) }}
                                </p>
                                <a href="{{ route('my-classes.show', $row['offering']) }}#class-sessions" class="mt-2 inline-flex font-medium text-amber-800 underline dark:text-amber-300">Buka halaman kelas untuk check-in</a>
                            </div>
                        @elseif ($row['next_session'])
                            <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">
                                Pertemuan berikutnya: {{ $formatTime($row['next_session']['start_at']) }}
                            </p>
                        @else
                            <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">Belum ada pertemuan terjadwal.</p>
                        @endif

                        <a href="{{ route('my-classes.my-attendance.show', $row['offering']) }}" class="mt-4 inline-flex text-sm font-medium text-brand-500 hover:text-brand-600">Riwayat presensi</a>
                    @endif
                </article>
            @empty
                <p class="py-8 text-sm text-gray-500 dark:text-gray-400 md:col-span-2 xl:col-span-3">
                    {{ $isLecturer ? 'Belum ada kelas aktif yang Anda ampu.' : 'Belum ada kelas aktif yang Anda ikuti.' }}
                </p>
            @endforelse
        </div>
    </div>
@endsection
