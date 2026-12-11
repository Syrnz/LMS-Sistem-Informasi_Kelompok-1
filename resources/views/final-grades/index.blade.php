@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $fmt = fn ($value) => number_format((float) $value, 2, ',', '.');
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-xl font-semibold text-gray-800 dark:text-white/90">Nilai Akhir Saya</h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Hanya nilai akhir yang sudah dipublikasikan dosen yang ditampilkan.</p>
                </div>
                <div class="rounded-xl bg-brand-50 px-4 py-3 text-right dark:bg-brand-500/10">
                    <p class="text-xs text-brand-600 dark:text-brand-400">IPK Sementara</p>
                    <p class="mt-1 text-2xl font-semibold text-brand-700 dark:text-brand-300">
                        {{ $grades['cumulative']['ipk'] === null ? '-' : $fmt($grades['cumulative']['ipk']) }}
                    </p>
                    <p class="text-xs text-brand-600 dark:text-brand-400">{{ $grades['cumulative']['total_credits'] }} SKS</p>
                </div>
            </div>
        </section>

        @if (! $grades['has_grades'])
            <section class="{{ $card }}">
                <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">Belum ada nilai akhir yang dipublikasikan.</p>
            </section>
        @else
            @foreach ($grades['semesters'] as $semester)
                <section class="{{ $card }}">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-base font-semibold text-gray-800 dark:text-white/90">{{ $semester['semester_name'] }}</h2>
                            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $semester['academic_year_name'] }}</p>
                        </div>
                        <div class="rounded-xl bg-gray-50 px-4 py-3 text-right dark:bg-white/5">
                            <p class="text-xs text-gray-500 dark:text-gray-400">IP Sementara</p>
                            <p class="mt-1 text-lg font-semibold text-gray-800 dark:text-white/90">{{ $semester['ip'] === null ? '-' : $fmt($semester['ip']) }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $semester['total_credits'] }} SKS</p>
                        </div>
                    </div>

                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                                <tr>
                                    <th class="px-3 py-3 font-medium">Kode</th>
                                    <th class="px-3 py-3 font-medium">Mata kuliah</th>
                                    <th class="px-3 py-3 font-medium">SKS</th>
                                    <th class="px-3 py-3 font-medium">Nilai akhir</th>
                                    <th class="px-3 py-3 font-medium">Huruf</th>
                                    <th class="px-3 py-3 font-medium">Bobot angka</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($semester['courses'] as $course)
                                    <tr>
                                        <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $course['course_code'] }}</td>
                                        <td class="px-3 py-3 font-medium text-gray-800 dark:text-white/90">{{ $course['course_name'] }}</td>
                                        <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $course['credits'] }}</td>
                                        <td class="px-3 py-3 font-semibold text-gray-800 dark:text-white/90">{{ $fmt($course['final_score']) }}</td>
                                        <td class="px-3 py-3">
                                            <span class="rounded-full bg-gray-100 px-2 py-1 text-xs font-semibold text-gray-800 dark:bg-white/10 dark:text-white/90">{{ $course['letter'] ?? '-' }}</span>
                                        </td>
                                        <td class="px-3 py-3 text-gray-700 dark:text-gray-300">{{ $course['grade_point'] === null ? '-' : $fmt($course['grade_point']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach

            <p class="text-xs text-gray-500 dark:text-gray-400">IP dan IPK masih sementara karena hanya menghitung nilai akhir yang sudah dipublikasikan.</p>
        @endif
    </div>
@endsection
