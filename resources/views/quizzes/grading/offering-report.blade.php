@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white p-5 dark:border-gray-800 dark:bg-white/3';
        $canExport = auth()->user()->hasRole('dosen') && auth()->user()->can('manageGrading', $courseOffering) || auth()->user()->hasRole('admin_prodi') && auth()->user()->can('manageGrading', $courseOffering) || auth()->user()->hasRole('super_admin');
    @endphp
    <div class="space-y-6">
        <x-common.page-breadcrumb :pageTitle="$title" />
        @include('admin.academic._flash')

        <section class="{{ $card }}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-xl font-semibold text-gray-800 dark:text-white/90">Rekap Kuis Kelas {{ $courseOffering->class_code }}</h2>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $courseOffering->course->name }} &middot; {{ $courseOffering->semester->name }}</p>
                </div>
                @if($canExport)
                    <a href="{{ route('my-classes.quizzes-report.download', $courseOffering) }}" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700">Ekspor CSV Rekap Kelas</a>
                @endif
            </div>

            <div class="mt-6 overflow-x-auto">
                <table class="w-full text-left text-sm text-gray-600 dark:text-gray-300">
                    <thead class="border-b border-gray-200 text-xs uppercase text-gray-700 dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="py-3 px-4">NIM</th>
                            <th class="py-3 px-4">Nama Mahasiswa</th>
                            <th class="py-3 px-4">Status</th>
                            @foreach ($quizzes as $q)
                                <th class="py-3 px-4">{{ $q['title'] }}</th>
                            @endforeach
                            <th class="py-3 px-4">Rata-Rata</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-800">
                        @forelse ($rows as $row)
                            <tr>
                                <td class="py-3 px-4 font-medium text-gray-900 dark:text-white">{{ $row['nim'] }}</td>
                                <td class="py-3 px-4">{{ $row['full_name'] }}</td>
                                <td class="py-3 px-4">{{ $row['enrollment_status'] }}</td>
                                @foreach ($quizzes as $q)
                                    @php $cell = $row['cells'][$q['id']]; @endphp
                                    <td class="py-3 px-4">
                                        {{ $cell['status'] === 'dinilai' ? number_format((float) $cell['score'], 2, ',', '.') : ($cell['status'] === 'menunggu penilaian' ? 'Menunggu' : '-') }}
                                    </td>
                                @endforeach
                                <td class="py-3 px-4 font-semibold">{{ $row['average_score'] !== null ? number_format((float) $row['average_score'], 2, ',', '.') : '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($quizzes) + 4 }}" class="py-6 text-center text-gray-500 dark:text-gray-400">Belum ada data peserta.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
