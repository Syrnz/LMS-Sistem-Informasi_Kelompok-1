@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <p class="text-sm font-medium text-brand-500">{{ $item->course->code }} · Kelas {{ $item->class_code }}</p>
                    <h2 class="mt-1 text-xl font-semibold text-gray-800 dark:text-white/90">{{ $item->course->name }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $item->semester->name }} {{ $item->semester->academicYear?->name }} · {{ $item->course->credits }} SKS</p>
                </div>
                <span class="rounded-full bg-gray-100 px-3 py-1 text-sm text-gray-700 dark:bg-white/10 dark:text-gray-300">{{ ucfirst($item->status) }}</span>
            </div>
        </section>

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Jadwal Mingguan</h2>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr><th class="px-3 py-3 font-medium">Hari</th><th class="px-3 py-3 font-medium">Waktu</th><th class="px-3 py-3 font-medium">Lokasi</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($item->schedules as $schedule)
                            <tr>
                                <td class="px-3 py-3 font-medium text-gray-800 dark:text-white/90">{{ $schedule->dayLabel() }}</td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ substr((string) $schedule->start_time, 0, 5) }}–{{ substr((string) $schedule->end_time, 0, 5) }}</td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">
                                    @if ($schedule->room)
                                        {{ $schedule->room }}
                                    @endif
                                    @if ($schedule->meeting_link)
                                        <a href="{{ $schedule->meeting_link }}" target="_blank" rel="noopener noreferrer" class="text-brand-500 hover:underline">{{ $schedule->room ? ' · Gabung pertemuan' : 'Gabung pertemuan' }}</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Jadwal belum tersedia.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="{{ $card }}">
            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Dosen Pengampu</h2>
            <div class="mt-4 flex flex-wrap gap-3">
                @forelse ($item->offeringLecturers as $assignment)
                    <div class="rounded-xl border border-gray-200 px-4 py-3 dark:border-gray-800">
                        <p class="font-medium text-gray-800 dark:text-white/90">{{ $assignment->lecturer->full_name }}</p>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ ucfirst($assignment->teaching_role) }} · {{ $assignment->lecturer->nidn }}</p>
                    </div>
                @empty
                    <p class="text-sm text-gray-500 dark:text-gray-400">Informasi dosen belum tersedia.</p>
                @endforelse
            </div>
        </section>

        @if ($isLecturer)
            <section class="{{ $card }}">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">Mahasiswa Terdaftar</h2>
                    <span class="text-sm text-gray-500 dark:text-gray-400">{{ $item->enrollments->count() }} peserta</span>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                            <tr><th class="px-3 py-3 font-medium">NIM</th><th class="px-3 py-3 font-medium">Nama</th><th class="px-3 py-3 font-medium">Status</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @forelse ($item->enrollments as $enrollment)
                                <tr>
                                    <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $enrollment->student->nim }}</td>
                                    <td class="px-3 py-3 font-medium text-gray-800 dark:text-white/90">{{ $enrollment->student->full_name }}</td>
                                    <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ ucfirst($enrollment->status) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Belum ada mahasiswa terdaftar.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <a href="{{ route('my-classes.index') }}" class="inline-flex text-sm text-gray-500 hover:text-gray-700 dark:text-gray-400">← Kembali ke Kelas Saya</a>
    </div>
@endsection
