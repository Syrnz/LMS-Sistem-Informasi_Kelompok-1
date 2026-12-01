@extends('layouts.app')

@section('content')
    @php
        $card = 'rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-white/3';
        $field = 'h-10 rounded-lg border border-gray-300 bg-transparent px-3 text-sm text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-white/90';
        $link = 'text-brand-500 hover:text-brand-600 dark:text-brand-400 text-sm font-medium';
    @endphp
    <div>
        <x-common.page-breadcrumb pageTitle="Mata Kuliah" />
        @include('admin.academic._flash')

        <div class="{{ $card }}">
            <div class="flex flex-col gap-4 border-b border-gray-200 p-5 md:flex-row md:items-end md:justify-between dark:border-gray-800">
                <form method="GET" action="{{ route('admin.courses.index') }}" class="flex flex-wrap items-end gap-3">
                    <x-form.input label="Cari kode/nama" name="q" :value="$filters['q'] ?? ''" />
                    @if ($programs->count() > 1)
                        <x-form.select label="Program studi" name="study_program_id">
                            <option value="">Semua prodi</option>
                            @foreach ($programs as $program)
                                <option value="{{ $program->id }}" @selected(($filters['study_program_id'] ?? null) === $program->id)>{{ $program->code }} — {{ $program->name }}</option>
                            @endforeach
                        </x-form.select>
                    @endif
                    <button class="h-10 rounded-lg bg-gray-800 px-4 text-sm font-medium text-white hover:bg-gray-700 dark:bg-white/10">Terapkan</button>
                </form>
                <a href="{{ route('admin.courses.create') }}" class="inline-flex h-10 shrink-0 items-center rounded-lg bg-brand-500 px-4 text-sm font-medium whitespace-nowrap text-white transition hover:bg-brand-600">+ Tambah mata kuliah</a>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs text-gray-500 uppercase dark:border-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-5 py-3 font-medium">Kode</th>
                            <th class="px-5 py-3 font-medium">Mata kuliah</th>
                            <th class="px-5 py-3 font-medium">Program studi</th>
                            <th class="px-5 py-3 font-medium">SKS</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 font-medium">Kelas</th>
                            <th class="px-5 py-3 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @forelse ($items as $course)
                            <tr>
                                <td class="px-5 py-3 font-medium text-gray-800 dark:text-white/90">{{ $course->code }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $course->name }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $course->studyProgram?->code }} — {{ $course->studyProgram?->name }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $course->credits }}</td>
                                <td class="px-5 py-3">{{ $course->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $course->offerings_count }}</td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center justify-end gap-4">
                                        <a href="{{ route('admin.courses.edit', $course) }}" class="{{ $link }}">Ubah</a>
                                        <form method="POST" action="{{ route('admin.courses.destroy', $course) }}" onsubmit="return confirm('Hapus mata kuliah {{ e($course->code) }}?')">
                                            @csrf @method('DELETE')
                                            <button class="text-sm font-medium text-red-600 hover:text-red-700 dark:text-red-400">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-5 py-10 text-center text-gray-500 dark:text-gray-400">Belum ada mata kuliah.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @include('admin.academic._pager')
        </div>
    </div>
@endsection
