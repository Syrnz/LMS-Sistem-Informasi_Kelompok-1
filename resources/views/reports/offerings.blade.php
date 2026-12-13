@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $percent = fn (?float $value): string => $value === null ? '-' : number_format($value, 1, ',', '.').'%';
        $reasonLabels = [
            'semester_ended_unpublished' => 'Semester berakhir, nilai belum terbit',
            'pending_over_threshold' => 'Penilaian tertunda melewati ambang',
        ];
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />

        @include('reports._filters')

        <section class="{{ $card }}">
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $rows->total() }} kelas, {{ $rows->perPage() }} per halaman. Baris bertanda kuning memerlukan perhatian.</p>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[1100px] text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-3 py-3 font-medium">Kode</th>
                            <th class="px-3 py-3 font-medium">Mata kuliah</th>
                            <th class="px-3 py-3 font-medium">Kelas</th>
                            <th class="px-3 py-3 font-medium">Dosen koordinator</th>
                            <th class="px-3 py-3 text-right font-medium">Peserta</th>
                            <th class="px-3 py-3 text-right font-medium">Kehadiran</th>
                            <th class="px-3 py-3 text-right font-medium">Tugas dinilai</th>
                            <th class="px-3 py-3 text-right font-medium">Tertunda</th>
                            <th class="px-3 py-3 font-medium">Nilai akhir</th>
                            <th class="px-3 py-3 text-right font-medium">Rata-rata</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($rows as $row)
                            <tr @class(['bg-amber-50/70 dark:bg-amber-900/10' => $row['is_problematic']])>
                                <td class="px-3 py-3 font-medium text-gray-700 dark:text-gray-300">{{ $row['course_code'] }}</td>
                                <td class="px-3 py-3 text-gray-800 dark:text-white/90">
                                    {{ $row['course_name'] }}
                                    @foreach ($row['problem_reasons'] as $reason)
                                        <span class="mt-1 block text-xs text-amber-700 dark:text-amber-300">{{ $reasonLabels[$reason] ?? $reason }}</span>
                                    @endforeach
                                </td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $row['class_code'] }}</td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $row['coordinator_name'] ?? '-' }}</td>
                                <td class="px-3 py-3 text-right text-gray-700 dark:text-gray-300">{{ $row['participants'] }}</td>
                                <td class="px-3 py-3 text-right text-gray-700 dark:text-gray-300">{{ $percent($row['average_attendance']) }}</td>
                                <td class="px-3 py-3 text-right text-gray-700 dark:text-gray-300">{{ $percent($row['assignments_graded_percentage']) }}</td>
                                <td class="px-3 py-3 text-right font-medium text-gray-800 dark:text-white/90">{{ $row['pending_assessments'] }}</td>
                                <td class="px-3 py-3 text-gray-700 dark:text-gray-300">
                                    @if ($row['final_grade_status'] === 'published')
                                        Terbit {{ \Illuminate\Support\Carbon::parse($row['final_grade_published_at'])->timezone('Asia/Jakarta')->format('d/m/Y') }}
                                    @else
                                        Belum terbit
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-right text-gray-700 dark:text-gray-300">{{ $row['average_final_score'] === null ? '-' : number_format($row['average_final_score'], 1, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Tidak ada kelas untuk ditampilkan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $rows->links() }}</div>
        </section>
    </div>
@endsection
