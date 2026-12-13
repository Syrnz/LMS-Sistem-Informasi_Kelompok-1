@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $percent = fn (?float $value): string => $value === null ? '-' : number_format($value, 1, ',', '.').'%';
        $cards = [
            ['label' => 'Kelas Aktif', 'value' => $summary['active_offerings']],
            ['label' => 'Mahasiswa Terdaftar', 'value' => $summary['unique_students']],
            ['label' => 'Dosen Pengampu', 'value' => $summary['lecturers']],
            ['label' => 'Rata-rata Kehadiran', 'value' => $percent($summary['average_attendance'])],
            ['label' => 'Kelas Nilai Terbit', 'value' => $percent($summary['published_offering_percentage'])],
            ['label' => 'Rata-rata Nilai Akhir', 'value' => $summary['average_final_score'] === null ? '-' : number_format($summary['average_final_score'], 1, ',', '.')],
        ];
        $maxLetter = max(1, max($summary['letter_distribution']));
        $totalLetters = array_sum($summary['letter_distribution']);
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />

        @include('reports._filters')

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 md:gap-6">
            @foreach ($cards as $item)
                <div class="{{ $card }}">
                    <span class="text-sm text-gray-500 dark:text-gray-400">{{ $item['label'] }}</span>
                    <h4 class="mt-2 text-title-sm font-bold text-gray-800 dark:text-white/90">{{ $item['value'] }}</h4>
                </div>
            @endforeach
        </div>

        <section class="{{ $card }}">
            <h3 class="text-base font-semibold text-gray-800 dark:text-white/90">Distribusi nilai huruf</h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Hanya nilai akhir yang sudah diterbitkan. {{ $totalLetters }} nilai dihitung.</p>

            <div class="mt-6 flex h-56 items-end gap-3 sm:gap-5" role="img" aria-label="Grafik batang distribusi nilai huruf">
                @foreach ($summary['letter_distribution'] as $letter => $count)
                    <div class="flex h-full flex-1 flex-col items-center justify-end gap-2">
                        <span class="text-xs font-medium text-gray-700 dark:text-gray-300">{{ $count }}</span>
                        <div class="w-full rounded-t-md bg-brand-500" style="height: {{ $count === 0 ? 2 : max(4, round($count / $maxLetter * 100)) }}%"></div>
                        <span class="text-sm font-semibold text-gray-800 dark:text-white/90">{{ $letter }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    </div>
@endsection
