@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3';
        $field = 'dark:bg-dark-900 shadow-theme-xs focus:border-brand-300 focus:ring-brand-500/10 h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 focus:ring-3 focus:outline-hidden dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $link = 'text-brand-500 hover:text-brand-600 dark:text-brand-400 text-sm font-medium';
    @endphp
    <div>
        <x-common.page-breadcrumb pageTitle="Semester" />
        @include('admin.academic._flash')

        <div class="{{ $card }}">
            <div class="flex flex-col gap-4 border-b border-gray-200 p-5 md:flex-row md:items-end md:justify-between dark:border-gray-800">
                <form method="GET" action="{{ route('admin.semesters.index') }}" class="flex flex-wrap items-end gap-3">
                    <select name="academic_year_id" class="{{ $field }}">
                        <option value="">Semua tahun akademik</option>
                        @foreach ($years as $year)
                            <option value="{{ $year->id }}" @selected(($filters['academic_year_id'] ?? null) === $year->id)>{{ $year->name }}</option>
                        @endforeach
                    </select>
                    <button class="bg-gray-800 hover:bg-gray-700 h-10 rounded-lg px-4 text-sm font-medium text-white dark:bg-white/10">Terapkan</button>
                </form>
                <a href="{{ route('admin.semesters.create') }}" class="bg-brand-500 shadow-theme-xs hover:bg-brand-600 inline-flex h-10 shrink-0 items-center rounded-lg px-4 text-sm font-medium whitespace-nowrap text-white transition">
                    + Tambah semester
                </a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-5 py-3 font-medium">Semester</th>
                            <th class="px-5 py-3 font-medium">Tahun akademik</th>
                            <th class="px-5 py-3 font-medium">Periode</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($items as $semester)
                            <tr>
                                <td class="px-5 py-3 font-medium text-gray-800 dark:text-white/90">{{ $semester->name }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $semester->academicYear?->name }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $semester->start_date->format('d/m/Y') }} – {{ $semester->end_date->format('d/m/Y') }}</td>
                                <td class="px-5 py-3">
                                    @if ($semester->is_active)
                                        <span class="rounded-full bg-green-50 px-2 py-0.5 text-xs text-green-700 dark:bg-green-500/10 dark:text-green-400">Aktif</span>
                                    @else
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600 dark:bg-white/10 dark:text-gray-400">Nonaktif</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center justify-end gap-4">
                                        @unless ($semester->is_active)
                                            <form method="POST" action="{{ route('admin.semesters.activate', $semester) }}"
                                                onsubmit="return confirm('Aktifkan {{ e($semester->name) }}? Semester aktif lainnya akan dinonaktifkan.')">@csrf
                                                <button class="{{ $link }}">Aktifkan</button>
                                            </form>
                                        @endunless
                                        <a href="{{ route('admin.semesters.edit', $semester) }}" class="{{ $link }}">Ubah</a>
                                        <form method="POST" action="{{ route('admin.semesters.destroy', $semester) }}"
                                            onsubmit="return confirm('Hapus {{ e($semester->name) }}?')">@csrf @method('DELETE')
                                            <button class="text-sm font-medium text-red-600 hover:text-red-700 dark:text-red-400">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-10 text-center text-gray-500 dark:text-gray-400">Belum ada semester.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @include('admin.academic._pager')
        </div>
    </div>
@endsection
