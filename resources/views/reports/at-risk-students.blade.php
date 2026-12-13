@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />

        @include('reports._filters')

        <section class="{{ $card }}">
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Kehadiran di bawah {{ number_format($threshold, 0, ',', '.') }}% pada kelas aktif dengan minimal {{ $minimumSessions }} pertemuan selesai.
                {{ $rows->total() }} mahasiswa, urut dari kehadiran terendah. Daftar ini tidak memuat nilai.
            </p>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[800px] text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-3 py-3 font-medium">NIM</th>
                            <th class="px-3 py-3 font-medium">Nama</th>
                            <th class="px-3 py-3 font-medium">Kelas</th>
                            <th class="px-3 py-3 text-right font-medium">Hadir</th>
                            <th class="px-3 py-3 text-right font-medium">Kehadiran</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($rows as $row)
                            <tr>
                                <td class="px-3 py-3 font-medium text-gray-700 dark:text-gray-300">{{ $row['nim'] }}</td>
                                <td class="px-3 py-3 text-gray-800 dark:text-white/90">{{ $row['full_name'] }}</td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $row['course_code'] }} - {{ $row['course_name'] }} (Kelas {{ $row['class_code'] }})</td>
                                <td class="px-3 py-3 text-right text-gray-700 dark:text-gray-300">{{ $row['attended_sessions'] }} / {{ $row['total_sessions'] }}</td>
                                <td class="px-3 py-3 text-right font-medium text-amber-700 dark:text-amber-300">{{ number_format($row['attendance_percentage'], 1, ',', '.') }}%</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Tidak ada mahasiswa berisiko.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $rows->links() }}</div>
        </section>
    </div>
@endsection
