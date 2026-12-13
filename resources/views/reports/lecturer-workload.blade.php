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
                {{ $rows->total() }} dosen. Penilaian tertunda hanya dihitung untuk koordinator dan dosen pengampu; asisten tidak menilai.
            </p>

            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-3 py-3 font-medium">NIDN</th>
                            <th class="px-3 py-3 font-medium">Dosen</th>
                            <th class="px-3 py-3 text-right font-medium">Kelas</th>
                            <th class="px-3 py-3 text-right font-medium">Mahasiswa</th>
                            <th class="px-3 py-3 text-right font-medium">Penilaian tertunda</th>
                            <th class="px-3 py-3 text-right font-medium">Nilai belum terbit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($rows as $row)
                            <tr>
                                <td class="px-3 py-3 font-medium text-gray-700 dark:text-gray-300">{{ $row['nidn'] }}</td>
                                <td class="px-3 py-3 text-gray-800 dark:text-white/90">{{ $row['full_name'] }}</td>
                                <td class="px-3 py-3 text-right text-gray-700 dark:text-gray-300">{{ $row['offerings'] }}</td>
                                <td class="px-3 py-3 text-right text-gray-700 dark:text-gray-300">{{ $row['students'] }}</td>
                                <td class="px-3 py-3 text-right font-medium text-gray-800 dark:text-white/90">{{ $row['pending_assessments'] }}</td>
                                <td class="px-3 py-3 text-right text-gray-700 dark:text-gray-300">{{ $row['unpublished_offerings'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-3 py-8 text-center text-gray-500 dark:text-gray-400">Tidak ada dosen pengampu pada semester ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $rows->links() }}</div>
        </section>
    </div>
@endsection
