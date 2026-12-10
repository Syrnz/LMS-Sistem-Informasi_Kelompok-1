@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3 md:p-6';
        $input = 'h-11 w-full rounded-lg border border-gray-300 bg-transparent px-4 py-2.5 text-sm text-gray-800 focus:border-brand-300 focus:ring-3 focus:ring-brand-500/10 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <form method="POST" action="{{ route('admin.grade-scale.update') }}" class="space-y-6">
            @csrf
            @method('PUT')

            <section class="{{ $card }}">
                <h1 class="text-lg font-semibold text-gray-800 dark:text-white/90">Skala nilai huruf</h1>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Nilai akhir (0–100) yang sama dengan atau di atas batas bawah suatu huruf mendapat huruf tersebut.
                    Skala ini berlaku untuk semua kelas dan masih bersifat sementara sampai skala resmi program studi ditetapkan.
                </p>

                <div class="mt-5 overflow-x-auto">
                    <table class="w-full min-w-[480px] text-left text-sm">
                        <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                            <tr>
                                <th class="px-3 py-3 font-medium">Huruf</th>
                                <th class="px-3 py-3 font-medium">Batas bawah nilai (0–100)</th>
                                <th class="px-3 py-3 font-medium">Bobot angka (0–4)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($entries as $index => $entry)
                                <tr>
                                    <td class="px-3 py-3 font-semibold text-gray-800 dark:text-white/90">
                                        {{ $entry->letter }}
                                        <input type="hidden" name="entries[{{ $index }}][letter]" value="{{ $entry->letter }}">
                                    </td>
                                    <td class="px-3 py-3">
                                        <input type="number" step="0.01" min="0" max="100" required
                                            name="entries[{{ $index }}][min_score]"
                                            value="{{ old("entries.$index.min_score", $entry->min_score) }}"
                                            @readonly($entry->letter === 'E') class="{{ $input }}">
                                    </td>
                                    <td class="px-3 py-3">
                                        <input type="number" step="0.01" min="0" max="4" required
                                            name="entries[{{ $index }}][grade_point]"
                                            value="{{ old("entries.$index.grade_point", $entry->grade_point) }}"
                                            class="{{ $input }}">
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">
                    Batas bawah harus menurun dari A ke E, bobot angka tidak boleh naik, dan batas bawah huruf E harus 0.
                </p>
            </section>

            <div class="flex items-center gap-3">
                <button class="bg-brand-500 hover:bg-brand-600 shadow-theme-xs h-11 rounded-lg px-5 text-sm font-medium text-white transition">Simpan skala nilai</button>
            </div>
        </form>
    </div>
@endsection
